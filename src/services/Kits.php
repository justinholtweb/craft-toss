<?php

namespace justinholtweb\toss\services;

use Craft;
use craft\base\Component;
use craft\events\RegisterComponentTypesEvent;
use justinholtweb\toss\kits\AgreementKit;
use justinholtweb\toss\kits\CookieConsentKit;
use justinholtweb\toss\kits\CookieNoticeKit;
use justinholtweb\toss\kits\EndorsementKit;
use justinholtweb\toss\kits\FooterLinksKit;
use justinholtweb\toss\kits\Kit;
use justinholtweb\toss\kits\UpdateNoticeKit;
use justinholtweb\toss\Plugin;

/**
 * The kit registry and the injector.
 *
 * Injection happens against the finished response rather than through Craft's `head()` and
 * `endBody()` hooks, because a front-end template is not obliged to call either and a consent
 * banner that silently fails to appear on the one template that forgot is worse than no consent
 * banner. The trade is a string operation on the response body, which is why it is guarded down
 * to HTML site requests that are not AJAX.
 */
class Kits extends Component
{
    /** Third-party kits register here. */
    public const EVENT_REGISTER_KITS = 'registerKits';

    private ?array $_kits = null;

    /** @return string[] */
    public function types(): array
    {
        $event = new RegisterComponentTypesEvent([
            'types' => [
                FooterLinksKit::class,
                UpdateNoticeKit::class,
                CookieNoticeKit::class,
                CookieConsentKit::class,
                EndorsementKit::class,
                AgreementKit::class,
            ],
        ]);

        $this->trigger(self::EVENT_REGISTER_KITS, $event);

        return $event->types;
    }

    /** @return array<string, Kit> every kit, configured, enabled or not */
    public function all(): array
    {
        if ($this->_kits !== null) {
            return $this->_kits;
        }

        $settings = Plugin::getInstance()->getSettings();
        $kits = [];

        foreach ($this->types() as $class) {
            /** @var class-string<Kit> $class */
            $handle = $class::handle();

            $kits[$handle] = new $class([
                'settings' => $settings->kitSettings($handle, $class::defaults()),
            ]);
        }

        return $this->_kits = $kits;
    }

    public function get(string $handle): ?Kit
    {
        return $this->all()[$handle] ?? null;
    }

    /** @return Kit[] */
    public function enabled(): array
    {
        return array_values(array_filter($this->all(), static fn(Kit $kit) => $kit->isEnabled()));
    }

    /** Markup for one placement, from every kit that wants it. */
    public function render(string $placement): string
    {
        $html = '';

        foreach ($this->enabled() as $kit) {
            if (!in_array($placement, $kit::placements(), true) || !$kit->appliesToRequest()) {
                continue;
            }

            try {
                $html .= $kit->render($placement);
            } catch (\Throwable $e) {
                // A kit that throws must not take the page with it. A site missing its footer
                // links is a bug; a site returning a 500 because of them is an outage.
                Craft::error('Toss kit ' . $kit::handle() . ' failed to render: ' . $e->getMessage(), Plugin::LOG_CATEGORY);
            }
        }

        return $html;
    }

    /**
     * Inject every kit's markup, plus the gated tags, into a rendered page.
     *
     * Anchors on the closing tags rather than the opening ones so that markup lands after
     * everything the template put there — a consent panel above the site's own header would be
     * the first thing on the page in source order and the first thing a screen reader reads.
     */
    public function inject(string $html): string
    {
        if (!$this->looksLikeHtml($html)) {
            return $html;
        }

        $plugin = Plugin::getInstance();
        $consentOn = $plugin->getSettings()->isKitEnabled(CookieConsentKit::handle()) && $plugin->isPro();

        $head = $this->render(Kit::PLACEMENT_HEAD) . $plugin->consent->renderTags('head');
        $bodyStart = $this->render(Kit::PLACEMENT_BODY_START);
        $bodyEnd = $this->render(Kit::PLACEMENT_BODY_END) . $plugin->consent->renderTags('body');

        if ($head !== '' || $bodyStart !== '' || $bodyEnd !== '') {
            $bodyEnd .= $plugin->renderer->runtimeMarkup($consentOn);
        }

        if ($head !== '') {
            $html = $this->insertBefore($html, '</head>', $head);
        }

        if ($bodyStart !== '') {
            $html = $this->insertAfterBodyOpen($html, $bodyStart);
        }

        if ($bodyEnd !== '') {
            $html = $this->insertBefore($html, '</body>', $bodyEnd);
        }

        $endorsements = $this->get(EndorsementKit::handle());

        if ($endorsements instanceof EndorsementKit && $endorsements->isEnabled() && $endorsements->appliesToRequest()) {
            $html = $endorsements->insert($html);
        }

        return $html;
    }

    private function looksLikeHtml(string $html): bool
    {
        return stripos($html, '</body>') !== false || stripos($html, '</head>') !== false;
    }

    private function insertBefore(string $html, string $needle, string $insert): string
    {
        $at = strripos($html, $needle);

        return $at === false ? $html . $insert : substr($html, 0, $at) . $insert . substr($html, $at);
    }

    private function insertAfterBodyOpen(string $html, string $insert): string
    {
        if (!preg_match('/<body\b[^>]*>/i', $html, $match, PREG_OFFSET_CAPTURE)) {
            return $this->insertBefore($html, '</body>', $insert);
        }

        $at = $match[0][1] + strlen($match[0][0]);

        return substr($html, 0, $at) . $insert . substr($html, $at);
    }
}
