<?php

namespace justinholtweb\toss\kits;

use Craft;
use justinholtweb\toss\Plugin;
use yii\base\BaseObject;

/**
 * A front-end integration.
 *
 * The kits are the reason people install the plugin this one is modelled on: not the prose, but
 * the footer links, the update bar, the consent panel and the agreement checkbox. So a kit is a
 * class with settings, a placement and a `render()` — not a cluster of settings fields — and
 * adding one is a class plus a line in {@see \justinholtweb\toss\services\Kits::types()}.
 *
 * Extends Yii's `BaseObject` rather than Craft's `Component`: `craft\base\Component` already
 * declares a concrete `displayName()`, and re-declaring it abstract here is a fatal compile error
 * — the kind that takes the whole console down before anything can report it.
 *
 * `render()` returns markup or an empty string. It is called at most once per placement per
 * request, and it must not assume it is being called at all: every kit is also reachable from
 * Twig, for sites that would rather place it themselves.
 */
abstract class Kit extends BaseObject
{
    public const PLACEMENT_HEAD = 'head';
    public const PLACEMENT_BODY_START = 'bodyStart';
    public const PLACEMENT_BODY_END = 'bodyEnd';

    /** @var array<string, mixed> */
    public array $settings = [];

    abstract public static function handle(): string;

    abstract public static function displayName(): string;

    abstract public static function description(): string;

    /** Placements this kit renders into. */
    public static function placements(): array
    {
        return [self::PLACEMENT_BODY_END];
    }

    /** Whether the kit needs a Pro licence. */
    public static function isPro(): bool
    {
        return true;
    }

    /** Default settings, merged under whatever is stored. */
    public static function defaults(): array
    {
        return ['enabled' => false];
    }

    /** The CP template that edits this kit's settings. */
    public static function settingsTemplate(): string
    {
        return 'toss/kits/_' . static::handle();
    }

    abstract public function render(string $placement): string;

    public function isEnabled(): bool
    {
        if (!(bool)($this->settings['enabled'] ?? false)) {
            return false;
        }

        return !static::isPro() || Plugin::getInstance()->isPro();
    }

    /** Whether this kit should render on the current request. */
    public function appliesToRequest(): bool
    {
        $request = Craft::$app->getRequest();

        if ($request->getIsConsoleRequest() || $request->getIsCpRequest() || $request->getIsAjax()) {
            return false;
        }

        return Plugin::getInstance()->getSettings()->injectsInto($request->getFullPath());
    }

    protected function setting(string $key, mixed $default = null): mixed
    {
        return $this->settings[$key] ?? static::defaults()[$key] ?? $default;
    }

    protected function siteId(): int
    {
        return Craft::$app->getSites()->getCurrentSite()->id;
    }
}
