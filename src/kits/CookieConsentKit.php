<?php

namespace justinholtweb\toss\kits;

use Craft;
use craft\helpers\Html;
use craft\helpers\Json;
use justinholtweb\toss\Plugin;

/**
 * Consent, with the script gating that makes it mean something.
 *
 * The panel is rendered server-side, hidden, and shown by the runtime once it knows whether a
 * decision exists — rather than being built in JavaScript. Two reasons: the categories and their
 * descriptions are the same data the cookie policy is generated from, so they cannot disagree;
 * and a panel that exists in the HTML is a panel a screen reader and a no-JavaScript visitor can
 * both find.
 *
 * "Decline" is a real button, given the same weight as "Accept". A consent UI where refusing
 * takes three clicks and accepting takes one is the pattern regulators have been fining people
 * over, and it is not a default worth shipping.
 */
class CookieConsentKit extends Kit
{
    public static function handle(): string
    {
        return 'cookie-consent';
    }

    public static function displayName(): string
    {
        return 'Cookie consent';
    }

    public static function description(): string
    {
        return 'Holds every non-essential tag back until the visitor agrees, category by category.';
    }

    public static function placements(): array
    {
        return [self::PLACEMENT_BODY_END];
    }

    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'title' => 'Cookies on this site',
            'message' => 'We use cookies to run this site. We would also like to set optional cookies to understand how it is used, and we will not until you say so.',
            'acceptText' => 'Accept all',
            'declineText' => 'Reject optional',
            'manageText' => 'Choose',
            'saveText' => 'Save choices',
            'position' => 'bottom',
            'blocking' => false,
        ];
    }

    public function render(string $placement): string
    {
        $plugin = Plugin::getInstance();
        $categories = $this->categories();

        $rows = '';

        foreach ($categories as $key => $category) {
            $checkbox = Html::tag('input', '', array_filter([
                'type' => 'checkbox',
                'name' => 'categories[]',
                'value' => $key,
                // Nobody's answer is rendered: the page may be served from a static cache to
                // somebody else. The runtime ticks the boxes from the visitor's own state.
                'checked' => $key === 'necessary',
                'disabled' => $key === 'necessary',
                'id' => 'toss-cat-' . $key,
            ], static fn($v) => $v !== false));

            $rows .= Html::tag('div',
                Html::tag('label', $checkbox . Html::tag('span', Html::encode($category['label'])), ['for' => 'toss-cat-' . $key])
                . Html::tag('p', Html::encode($category['description']), ['class' => 'toss-consent__hint'])
                . ($category['vendors'] !== '' ? Html::tag('p', Html::encode($category['vendors']), ['class' => 'toss-consent__vendors']) : ''),
                ['class' => 'toss-consent__category']
            );
        }

        $buttons = Html::button(Html::encode((string)$this->setting('acceptText')), [
                'type' => 'button', 'class' => 'toss-consent__btn toss-consent__btn--accept', 'data' => ['toss-consent' => 'accept'],
            ])
            . Html::button(Html::encode((string)$this->setting('declineText')), [
                'type' => 'button', 'class' => 'toss-consent__btn toss-consent__btn--decline', 'data' => ['toss-consent' => 'decline'],
            ])
            . Html::button(Html::encode((string)$this->setting('manageText')), [
                'type' => 'button', 'class' => 'toss-consent__btn toss-consent__btn--manage', 'data' => ['toss-consent' => 'manage'],
            ]);

        $save = Html::button(Html::encode((string)$this->setting('saveText')), [
            'type' => 'button', 'class' => 'toss-consent__btn toss-consent__btn--save', 'data' => ['toss-consent' => 'save'],
        ]);

        $actionTrigger = Craft::$app->getConfig()->getGeneral()->actionTrigger;
        $policy = $plugin->policies->findByType('cookies', $this->siteId());
        $link = $policy && $policy->publishedVersionId && $policy->getUrl()
            ? Html::a('Cookie policy', $policy->getUrl(), ['class' => 'toss-consent__link'])
            : '';

        $panel = Html::tag('div',
            Html::tag('h2', Html::encode((string)$this->setting('title')), ['class' => 'toss-consent__title'])
            . Html::tag('p', Html::encode((string)$this->setting('message')), ['class' => 'toss-consent__message'])
            . $link
            . Html::tag('div', $rows, ['class' => 'toss-consent__categories', 'hidden' => true])
            . Html::tag('div', $buttons . $save, ['class' => 'toss-consent__buttons']),
            ['class' => 'toss-consent__panel', 'role' => 'dialog', 'aria-modal' => $this->setting('blocking') ? 'true' : 'false', 'aria-label' => (string)$this->setting('title')]
        );

        return Html::tag('div', $panel, [
            'class' => array_filter([
                'toss-consent',
                'toss-consent--' . $this->setting('position', 'bottom'),
                $this->setting('blocking') ? 'toss-consent--blocking' : null,
            ]),
            'data' => [
                'toss-consent-root' => true,
                // Only what is the same for every visitor. Whether to show the panel, and what is
                // granted, comes from the visitor's cookie at runtime, so a statically cached copy
                // of this page is still right for whoever it is served to.
                'toss-config' => Json::encode([
                    'endpoint' => $actionTrigger . '/toss/consent/save',
                    'stateEndpoint' => $actionTrigger . '/toss/consent/state',
                    'cookie' => $plugin->getSettings()->consentCookieName,
                ]),
            ],
            'hidden' => true,
        ]);
    }

    /**
     * The categories to offer, with the vendors in each named.
     *
     * Naming them is the difference between a panel a visitor can make a decision with and a
     * panel that asks them to consent to the word "marketing".
     */
    public function categories(?int $siteId = null): array
    {
        $plugin = Plugin::getInstance();
        $siteId ??= $this->siteId();

        $labels = [
            'necessary' => ['Strictly necessary', 'Needed for the site to work. Always on.'],
            'preferences' => ['Preferences', 'Remembers choices you have made, like language.'],
            'analytics' => ['Analytics', 'Tells us which pages get read, in aggregate.'],
            'marketing' => ['Marketing', 'Used to target advertising, here and elsewhere.'],
        ];

        $byCategory = $plugin->consent->scriptsByCategory($siteId);
        $out = [];

        foreach ($plugin->getSettings()->consentCategories as $key) {
            $scripts = $byCategory[$key] ?? [];

            // A category with nothing in it is a question with no consequence. Necessary stays
            // regardless, because the visitor is entitled to know it exists.
            if ($scripts === [] && $key !== 'necessary') {
                continue;
            }

            $names = array_map(static fn($s) => $s->name, $scripts);

            $out[$key] = [
                'label' => $labels[$key][0] ?? ucfirst($key),
                'description' => $labels[$key][1] ?? '',
                'vendors' => $names === [] ? '' : implode(', ', $names),
            ];
        }

        return $out;
    }
}
