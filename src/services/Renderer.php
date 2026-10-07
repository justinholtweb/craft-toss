<?php

namespace justinholtweb\toss\services;

use Craft;
use craft\base\Component;
use craft\helpers\Html;
use craft\helpers\Template;
use justinholtweb\toss\elements\Policy;
use justinholtweb\toss\Plugin;
use justinholtweb\toss\records\VersionRecord;
use Twig\Markup;

/**
 * Putting stored text on a page.
 *
 * **The renderer never recompiles.** It reads what was compiled and, where a version exists, what
 * was *published* — which is not the same thing. A policy whose questionnaire has been edited but
 * not republished must keep serving the published text: the page people have linked to and agreed
 * to does not change because somebody opened a form in the control panel.
 *
 * The runtime CSS and JavaScript are inlined rather than registered as an asset bundle. Kit
 * markup is injected into the finished response, after the view has rendered and after any asset
 * bundle would have been resolved, so there is no bundle left to register into.
 */
class Renderer extends Component
{
    private bool $_runtimeRendered = false;

    /** The text to show for a policy: the published version, falling back to the compilation. */
    public function html(Policy $policy): Markup
    {
        $version = $policy->publishedVersionId ? VersionRecord::findOne($policy->publishedVersionId) : null;

        return Template::raw($version->html ?? $policy->html ?? '');
    }

    public function plainText(Policy $policy): string
    {
        $version = $policy->publishedVersionId ? VersionRecord::findOne($policy->publishedVersionId) : null;

        return (string)($version->plainText ?? $policy->plainText ?? '');
    }

    /** A table of contents built from the stored HTML, so it matches what is on the page. */
    public function tableOfContents(Policy $policy): array
    {
        $html = (string)$this->html($policy);
        $out = [];

        if (preg_match_all('/<section id="([^"]+)">\s*<h2>(.*?)<\/h2>/is', $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $out[] = [
                    'anchor' => $match[1],
                    'heading' => trim(html_entity_decode(strip_tags($match[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                ];
            }
        }

        return $out;
    }

    public function effectiveDate(Policy $policy): ?\DateTime
    {
        $version = $policy->publishedVersionId ? VersionRecord::findOne($policy->publishedVersionId) : null;

        if (!$version) {
            return null;
        }

        // The column is stored in UTC and read back as a bare string. Reading it in the site's
        // time zone shifts a date by a day for anybody west of Greenwich, on the one field in the
        // plugin where the date is the legally interesting part.
        return \DateTime::createFromFormat('Y-m-d H:i:s', (string)($version->effectiveDate ?? $version->dateCreated), new \DateTimeZone('UTC')) ?: null;
    }

    /**
     * The inline runtime, once per response.
     *
     * Guarded because a page that included it twice would attach every click handler twice, and
     * the consent runtime would then record two decisions for one click.
     */
    public function runtimeMarkup(bool $withConsent = true): string
    {
        if ($this->_runtimeRendered) {
            return '';
        }

        $this->_runtimeRendered = true;

        // Inlined, so a closing tag anywhere in the file — a comment counts — would end the element
        // early and leave the rest of the runtime as a syntax error. `<\/` means the same to JS.
        $css = str_ireplace('</style', '<\\/style', $this->asset('toss.css'));
        $js = str_ireplace('</script', '<\\/script', $this->asset('toss.js'));

        if ($css === '' && $js === '') {
            return '';
        }

        // `getCspNonce()` arrived partway through the Craft 5 line, and this plugin supports
        // 5.3 upwards. Asking for it unconditionally would fatal on the older installs it is
        // meant to help.
        $view = Craft::$app->getView();
        $nonce = method_exists($view, 'getCspNonce') ? $view->getCspNonce() : null;
        $attributes = $nonce ? ['nonce' => $nonce] : [];

        return ($css !== '' ? Html::style($css, $attributes) : '')
            . ($js !== '' ? Html::script($js, $attributes) : '');
    }

    /** Reset between requests in a long-running process, and between tests. */
    public function reset(): void
    {
        $this->_runtimeRendered = false;
    }

    private function asset(string $file): string
    {
        $path = Craft::getAlias('@justinholtweb/toss/web/assets/runtime/dist/' . $file);

        return is_string($path) && is_file($path) ? (string)file_get_contents($path) : '';
    }
}
