<?php

namespace justinholtweb\toss\kits;

use craft\helpers\Html;
use justinholtweb\toss\Plugin;

/**
 * A plain informational cookie bar. Tells people; does not ask them.
 *
 * Deliberately separate from {@see CookieConsentKit}, and mutually exclusive with it, because the
 * two make different promises. This one says "we use cookies"; the other says "nothing runs until
 * you say so". Showing both would be a site telling a visitor two different things in the same
 * corner of the same page.
 */
class CookieNoticeKit extends Kit
{
    public static function handle(): string
    {
        return 'cookie-notice';
    }

    public static function displayName(): string
    {
        return 'Cookie notice';
    }

    public static function description(): string
    {
        return 'A simple bar telling people the site uses cookies. Nothing is blocked.';
    }

    public static function placements(): array
    {
        return [self::PLACEMENT_BODY_END];
    }

    public static function isPro(): bool
    {
        return false;
    }

    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'message' => 'We use cookies to run this site and to understand how it is used.',
            'buttonText' => 'Got it',
            'linkText' => 'Cookie policy',
            'position' => 'bottom',
        ];
    }

    public function isEnabled(): bool
    {
        // The consent kit wins. Two bars is not a configuration, it is a mistake.
        if (Plugin::getInstance()->getSettings()->isKitEnabled(CookieConsentKit::handle())) {
            return false;
        }

        return parent::isEnabled();
    }

    public function render(string $placement): string
    {
        $inner = Html::tag('span', Html::encode((string)$this->setting('message')), ['class' => 'toss-bar__text']);

        $policy = Plugin::getInstance()->policies->findByType('cookies', $this->siteId());

        if ($policy && $policy->publishedVersionId && $policy->getUrl()) {
            $inner .= Html::a(Html::encode((string)$this->setting('linkText')), $policy->getUrl(), ['class' => 'toss-bar__link']);
        }

        $inner .= Html::button(Html::encode((string)$this->setting('buttonText')), [
            'type' => 'button',
            'class' => 'toss-bar__button',
            'data' => ['toss-dismiss' => 'cookie-notice'],
        ]);

        return Html::tag('div', $inner, [
            'class' => ['toss-bar', 'toss-bar--' . $this->setting('position', 'bottom')],
            'role' => 'status',
            'data' => ['toss-notice' => 'cookie-notice'],
            'hidden' => true,
        ]);
    }
}
