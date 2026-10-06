<?php

namespace justinholtweb\toss\helpers;

use Craft;
use craft\helpers\FileHelper;
use craft\helpers\HtmlPurifier as CraftPurifier;
use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * Cleans the HTML people write into a policy — clause overrides and custom sections.
 *
 * Policy text is published verbatim and shown unescaped in the editor's preview, so until 5.0.1 a
 * user with "Create and edit policies" could put a `<script>` in an override and have it run for
 * every admin who opened the policy and every visitor who read it. The library's own clauses and
 * the generated tables are the plugin's, and are left alone.
 *
 * Run after interpolation, not on save: overrides are often adapted from the library's text, which
 * can carry `{{ … }}` placeholders inside attributes such as `href`, and the purifier would throw
 * those away before they had been filled in.
 */
final class PolicyHtml
{
    private static ?HTMLPurifier $purifier = null;

    public static function clean(string $html): string
    {
        if (trim($html) === '') {
            return $html;
        }

        return self::purifier()->purify($html);
    }

    private static function purifier(): HTMLPurifier
    {
        if (self::$purifier !== null) {
            return self::$purifier;
        }

        $config = HTMLPurifier_Config::createDefault();
        $config->autoFinalize = false;

        // HTML Purifier throws rather than creating its cache directory, which would make the first
        // compile on a fresh install a 500.
        $cachePath = Craft::$app->getPath()->getRuntimePath() . DIRECTORY_SEPARATOR . 'htmlpurifier';
        FileHelper::createDirectory($cachePath);
        $config->set('Cache.SerializerPath', $cachePath);

        // Ordinary document markup: paragraphs, lists, links, emphasis, headings, tables. Never
        // script, style, forms or frames, and no inline styles.
        $config->set('HTML.ForbiddenElements', ['script', 'style', 'form', 'input', 'button', 'textarea', 'select', 'iframe', 'object', 'embed']);
        $config->set('CSS.AllowedProperties', []);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);

        // Craft's HTML5 additions. No DefinitionID: Craft's configure() edits the raw definition,
        // which HTML Purifier refuses to do for a named, cacheable one.
        CraftPurifier::configure($config);
        $config->autoFinalize = true;

        return self::$purifier = new HTMLPurifier($config);
    }
}
