<?php

namespace justinholtweb\toss\kits;

use Craft;
use craft\elements\Entry;
use craft\helpers\Html;
use justinholtweb\toss\Plugin;

/**
 * Affiliate and sponsorship disclosure, on the post rather than only on a linked page.
 *
 * The FTC's position is that a material connection must be disclosed *clearly and near the
 * claim*. A disclosure that lives only on a linked policy page has, in their words, been placed
 * where consumers will not see it — so this kit puts the line in the article itself, and the
 * affiliate disclosure page becomes the detail rather than the disclosure.
 *
 * ## About the insertion point
 *
 * There is no reliable way for a plugin to find "the start of the post content" in somebody
 * else's template, so this kit is honest about it: it inserts after the first `<h1>` or before
 * the last `</article>`, and if neither is present it renders nothing and says so in the audit
 * rather than guessing at a `<div>`. Sites that want it somewhere exact call
 * `craft.toss.disclosure()` in the template and turn the automatic placement off.
 */
class EndorsementKit extends Kit
{
    public static function handle(): string
    {
        return 'endorsements';
    }

    public static function displayName(): string
    {
        return 'Endorsement disclosures';
    }

    public static function description(): string
    {
        return 'Puts an affiliate or sponsorship disclosure on the post itself, where the FTC expects it.';
    }

    public static function placements(): array
    {
        // Not a placement at all — this kit rewrites the body rather than appending to it, so it
        // is driven from `Kits::applyContentInsertions()` instead.
        return [];
    }

    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'position' => 'start',
            'sections' => [],
            'message' => 'This post contains affiliate links. If you buy through one we may earn a commission, at no cost to you.',
            'linkText' => 'Our affiliate disclosure',
            'automatic' => true,
        ];
    }

    public function render(string $placement): string
    {
        return $this->disclosure();
    }

    /** The disclosure markup, for a template that would rather place it itself. */
    public function disclosure(): string
    {
        $message = trim((string)$this->setting('message'));

        if ($message === '') {
            return '';
        }

        $inner = Html::tag('span', Html::encode($message));

        $policy = Plugin::getInstance()->policies->findByType('affiliate', $this->siteId());

        if ($policy && $policy->publishedVersionId && $policy->getUrl()) {
            $inner .= ' ' . Html::a(Html::encode((string)$this->setting('linkText')), $policy->getUrl());
        }

        return Html::tag('aside', $inner, ['class' => 'toss-disclosure']);
    }

    /** Whether the current request is a page this kit should mark up. */
    public function appliesToRequest(): bool
    {
        if (!parent::appliesToRequest() || !$this->setting('automatic', true)) {
            return false;
        }

        $element = Craft::$app->getUrlManager()->getMatchedElement();

        if (!$element instanceof Entry) {
            return false;
        }

        $sections = array_filter((array)$this->setting('sections', []));

        // An empty selection means every entry. Choosing nothing and getting nothing is the more
        // surprising of the two behaviours when the kit has just been switched on.
        if ($sections === []) {
            return true;
        }

        return in_array($element->getSection()?->handle, $sections, true);
    }

    /** Insert the disclosure into a rendered page. Returns the page unchanged if it cannot. */
    public function insert(string $html): string
    {
        $disclosure = $this->disclosure();

        if ($disclosure === '' || str_contains($html, 'toss-disclosure')) {
            return $html;
        }

        if ($this->setting('position', 'start') === 'start') {
            if (preg_match('/<\/h1\s*>/i', $html, $match, PREG_OFFSET_CAPTURE)) {
                $at = $match[0][1] + strlen($match[0][0]);

                return substr($html, 0, $at) . $disclosure . substr($html, $at);
            }

            return $html;
        }

        $at = strripos($html, '</article>');

        return $at === false ? $html : substr($html, 0, $at) . $disclosure . substr($html, $at);
    }
}
