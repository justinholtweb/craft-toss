<?php

namespace justinholtweb\toss\twig;

use craft\helpers\Html;
use craft\helpers\Template;
use justinholtweb\toss\Plugin;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Twig filters for gating content that is already written.
 *
 * A consent kit that only gates the tags in its own inventory leaves the biggest tracker on most
 * sites untouched: a YouTube embed pasted into a rich text field, which sets marketing cookies
 * the moment the page loads. `|tossGate` catches those without anybody editing the content.
 */
class Extension extends AbstractExtension
{
    public function getName(): string
    {
        return 'toss';
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('tossGate', [$this, 'gate'], ['is_safe' => ['html']]),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('tossAllows', [$this, 'allows']),
        ];
    }

    public function allows(string $category): bool
    {
        return Plugin::getInstance()->consent->allows($category);
    }

    /**
     * Hold every iframe in a block of HTML until a category is granted.
     *
     * Replaces the iframe with a placeholder carrying the original markup as an attribute value,
     * which the runtime swaps back once consent arrives. Attribute-encoding the markup is what
     * makes this safe: an embed containing `</script>` or a quote cannot break out, the way it
     * would if the markup were written into a script block.
     */
    public function gate(mixed $html, string $category = 'marketing', ?string $message = null): \Twig\Markup
    {
        $html = (string)$html;

        // Held back even when this visitor has granted the category: the page may be served from
        // a static cache to somebody who has not, and the runtime swaps it straight back in for
        // anybody who has.
        if ($html === '') {
            return Template::raw($html);
        }

        $message ??= 'This embed is blocked until you accept ' . $category . ' cookies.';

        $gated = preg_replace_callback(
            '/<iframe\b[^>]*>.*?<\/iframe\s*>|<iframe\b[^>]*\/?>/is',
            static function(array $match) use ($category, $message) {
                return Html::tag('div',
                    Html::tag('p', Html::encode($message))
                    . Html::button('Accept and show', [
                        'type' => 'button',
                        'class' => 'toss-embed__button',
                        'data' => ['toss-consent' => 'open'],
                    ]),
                    [
                        'class' => 'toss-embed',
                        'data' => [
                            'toss-embed' => $category,
                            // Base64 rather than raw markup: an attribute holding arbitrary HTML
                            // survives Html::encode, but survives it more obviously this way, and
                            // nothing downstream is tempted to "helpfully" re-escape it.
                            'toss-embed-html' => base64_encode($match[0]),
                        ],
                    ]
                );
            },
            $html
        );

        return Template::raw($gated ?? $html);
    }
}
