<?php

namespace justinholtweb\toss\kits;

use craft\helpers\Html;
use justinholtweb\toss\Plugin;

/**
 * Links to the legal pages, in the footer.
 *
 * The dullest kit and the most used one: a site with a privacy policy nobody can find is, for
 * every practical purpose, a site without one. CalOPPA is explicit that the policy has to be
 * conspicuously posted.
 *
 * Only *published* policies are linked. A footer link to a draft is a 404 in the one place a
 * regulator looks first.
 */
class FooterLinksKit extends Kit
{
    public static function handle(): string
    {
        return 'footer-links';
    }

    public static function displayName(): string
    {
        return 'Footer links';
    }

    public static function description(): string
    {
        return 'Puts links to your published legal pages at the bottom of every page.';
    }

    public static function isPro(): bool
    {
        return false;
    }

    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'policies' => [],
            'separator' => '·',
            'newTab' => false,
            'align' => 'center',
            'heading' => '',
        ];
    }

    public function render(string $placement): string
    {
        $links = $this->links();

        if ($links === []) {
            return '';
        }

        $separator = trim((string)$this->setting('separator', '·'));
        $items = [];

        foreach ($links as $link) {
            $items[] = Html::a(Html::encode($link['label']), $link['url'], array_filter([
                'target' => $this->setting('newTab') ? '_blank' : null,
                'rel' => $this->setting('newTab') ? 'noopener' : null,
            ]));
        }

        $heading = trim((string)$this->setting('heading', ''));

        return Html::tag('nav',
            ($heading !== '' ? Html::tag('span', Html::encode($heading), ['class' => 'toss-links__heading']) : '')
            . implode($separator === '' ? ' ' : ' ' . Html::encode($separator) . ' ', $items),
            [
                'class' => ['toss-links', 'toss-links--' . $this->setting('align', 'center')],
                'aria-label' => 'Legal',
            ]
        );
    }

    /**
     * @return array<int, array{handle: string, label: string, url: string}>
     */
    public function links(?int $siteId = null): array
    {
        $plugin = Plugin::getInstance();
        $siteId ??= $this->siteId();
        $chosen = (array)$this->setting('policies', []);
        $links = [];

        foreach ($plugin->policies->all($siteId) as $policy) {
            if (!$policy->publishedVersionId || !$policy->getUrl()) {
                continue;
            }

            // An empty selection means all of them. Configuring the kit and choosing nothing is
            // how somebody ends up with an empty footer and no idea why.
            if ($chosen !== [] && !in_array($policy->handle, $chosen, true)) {
                continue;
            }

            $links[] = [
                'handle' => $policy->handle,
                'label' => (string)$policy->title,
                'url' => (string)$policy->getUrl(),
            ];
        }

        if ($chosen !== []) {
            usort($links, static fn(array $a, array $b) => array_search($a['handle'], $chosen, true) <=> array_search($b['handle'], $chosen, true));
        }

        return $links;
    }
}
