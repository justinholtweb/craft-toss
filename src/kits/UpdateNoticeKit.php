<?php

namespace justinholtweb\toss\kits;

use Craft;
use craft\helpers\Html;
use justinholtweb\toss\Plugin;
use justinholtweb\toss\records\VersionRecord;

/**
 * An announcement bar for a limited time after a policy is republished.
 *
 * "We updated our terms" is only useful while it is news, so the bar expires on its own rather
 * than waiting for somebody to remember to take it down — the failure mode of every hand-placed
 * notice bar ever written.
 *
 * The dismissal is keyed to the version, not to the bar, so dismissing April's notice does not
 * suppress May's.
 */
class UpdateNoticeKit extends Kit
{
    public static function handle(): string
    {
        return 'update-notice';
    }

    public static function displayName(): string
    {
        return 'Update notices';
    }

    public static function description(): string
    {
        return 'Shows a bar for a few days after you republish a policy, then takes itself down.';
    }

    public static function placements(): array
    {
        return [self::PLACEMENT_BODY_START];
    }

    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'days' => 14,
            'message' => 'We have updated our {policy}.',
            'linkText' => 'Read what changed',
            'dismissible' => true,
            'position' => 'top',
        ];
    }

    public function render(string $placement): string
    {
        $notice = $this->currentNotice();

        if (!$notice) {
            return '';
        }

        $message = str_replace('{policy}', $notice['label'], (string)$this->setting('message'));

        $inner = Html::tag('span', Html::encode($message), ['class' => 'toss-bar__text']);

        if ($notice['url']) {
            $inner .= Html::a(Html::encode((string)$this->setting('linkText')), $notice['url'], ['class' => 'toss-bar__link']);
        }

        if ($this->setting('dismissible')) {
            $inner .= Html::button('×', [
                'type' => 'button',
                'class' => 'toss-bar__close',
                'aria-label' => 'Dismiss',
                'data' => ['toss-dismiss' => $notice['key']],
            ]);
        }

        return Html::tag('div', $inner, [
            'class' => ['toss-bar', 'toss-bar--' . $this->setting('position', 'top')],
            'role' => 'status',
            'data' => ['toss-notice' => $notice['key']],
            'hidden' => true,
        ]);
    }

    /**
     * The most recently published version still inside the notice window.
     *
     * @return array{key: string, label: string, url: ?string}|null
     */
    public function currentNotice(?int $siteId = null): ?array
    {
        $siteId ??= $this->siteId();
        $days = (int)$this->setting('days', 14);

        // Zero means off. Clamping it to one day would keep announcing updates to somebody who
        // had explicitly set the window to nothing.
        if ($days <= 0) {
            return null;
        }

        $cutoff = (new \DateTime('now', new \DateTimeZone('UTC')))->modify("-{$days} days");

        $plugin = Plugin::getInstance();
        $newest = null;

        foreach ($plugin->policies->all($siteId) as $policy) {
            if (!$policy->publishedVersionId) {
                continue;
            }

            $version = VersionRecord::findOne($policy->publishedVersionId);

            if (!$version) {
                continue;
            }

            $publishedAt = \DateTime::createFromFormat('Y-m-d H:i:s', (string)$version->dateCreated, new \DateTimeZone('UTC'));

            // The column is written in UTC and read back as a bare string. Reading it in the
            // site's time zone puts a notice up hours early or late, which on a one-day window
            // means not at all.
            if (!$publishedAt || $publishedAt < $cutoff) {
                continue;
            }

            // The first published version of a policy is not an update, it is a publication.
            if ((int)$version->num <= 1) {
                continue;
            }

            if ($newest === null || $publishedAt > $newest['at']) {
                $newest = [
                    'at' => $publishedAt,
                    'key' => $policy->handle . ':' . $version->num,
                    'label' => (string)$policy->title,
                    'url' => $policy->getUrl(),
                ];
            }
        }

        if ($newest === null) {
            return null;
        }

        unset($newest['at']);

        return $newest;
    }
}
