<?php

namespace justinholtweb\toss\models;

use craft\base\Model;
use craft\helpers\StringHelper;

/**
 * Plugin settings.
 *
 * Nothing here is `required`. A required plugin setting means a fresh install cannot save *any*
 * setting until that one is filled in, because `savePluginSettings()` validates the lot — so the
 * first thing a new user meets is a form that refuses to save. Validate for correctness when a
 * value is present instead.
 *
 * `$kits` and `$consentCategories` are deliberately untyped. A CP form posts an editable table as
 * `[['x' => 'y']]` and a text input as `'a, b'`; a typed `array` property fatals on the second at
 * `setAttributes()`, before any of our validation runs. They are normalised in
 * {@see beforeValidate()}, which also copes with a hand-written `config/toss.php`.
 */
class Settings extends Model
{
    /**
     * Where published policies live. `{slug}` is the policy type's slug.
     *
     * Changing this does not move policies that already have a URI: a legal page people have
     * linked to, and possibly agreed to, is not something to relocate as a side effect of editing
     * a settings field.
     */
    public string $uriFormat = 'legal/{slug}';

    /** Recompile automatically when the questionnaire changes. Publishing stays deliberate. */
    public bool $autoCompile = true;

    /** Warn in the CP when a published policy no longer matches what it would compile to. */
    public bool $detectDrift = true;

    /** Per-kit settings, keyed by kit handle. @var mixed */
    public $kits = [];

    /** Name of the first-party cookie the consent token lives in. */
    public string $consentCookieName = 'toss_consent';

    /** How long a consent decision stands before we ask again. */
    public int $consentCookieDays = 180;

    /**
     * Bumped by hand, or automatically when the script inventory changes, to re-ask everybody.
     * A consent given to a vendor list that no longer exists is not consent to the new one.
     */
    public int $consentRevision = 1;

    /** Treat a Global Privacy Control header as an opt-out of the marketing category. */
    public bool $honorGpc = true;

    /** Consent categories offered, in display order. @var mixed */
    public $consentCategories = ['necessary', 'preferences', 'analytics', 'marketing'];

    /** Record consent decisions in the database as well as the cookie. */
    public bool $logConsent = true;

    /** Days to keep consent rows. 0 keeps them forever. */
    public int $consentRetentionDays = 0;

    /**
     * Days to keep acceptance rows. 0 keeps them forever, and forever is the default: an
     * acceptance record exists to be produced years later, and a retention policy that quietly
     * deletes the evidence defeats the point of collecting it.
     */
    public int $acceptanceRetentionDays = 0;

    /** Store a hash of the visitor's IP alongside an acceptance. */
    public bool $recordIp = true;

    /** Inject kit markup automatically into rendered pages. Off means you place it yourself. */
    public bool $autoInject = true;

    /** Front-end paths kit injection skips, one per line or as an array. @var mixed */
    public $excludedUris = [];

    public function beforeValidate(): bool
    {
        $this->kits = $this->normalizeMap($this->kits);
        $this->consentCategories = $this->normalizeList($this->consentCategories);
        $this->excludedUris = $this->normalizeList($this->excludedUris);

        // Necessary is not a choice, so it cannot be removed from the list and cannot be reordered
        // out of first position. A consent UI that offers to switch off the session cookie is
        // offering something it will not honour.
        $this->consentCategories = array_values(array_unique(
            array_merge(['necessary'], array_diff($this->consentCategories, ['necessary']))
        ));

        return parent::beforeValidate();
    }

    protected function defineRules(): array
    {
        return [
            [['uriFormat', 'consentCookieName'], 'string'],
            [['consentCookieDays', 'consentRevision', 'consentRetentionDays', 'acceptanceRetentionDays'], 'integer', 'min' => 0],
            [['autoCompile', 'detectDrift', 'honorGpc', 'logConsent', 'recordIp', 'autoInject'], 'boolean'],
            ['uriFormat', 'validateUriFormat'],
            ['consentCookieName', 'match', 'pattern' => '/^[A-Za-z0-9_\-]+$/', 'message' => 'A cookie name may only contain letters, numbers, underscores and hyphens.'],
        ];
    }

    public function validateUriFormat(string $attribute): void
    {
        $value = trim((string)$this->$attribute);

        if ($value === '') {
            return;
        }

        if (!str_contains($value, '{slug}')) {
            $this->addError($attribute, 'The URI format has to contain {slug}, or every policy would want the same URL.');
        }

        if (str_starts_with($value, '/')) {
            $this->addError($attribute, 'Leave off the leading slash — Craft adds it.');
        }
    }

    /** Settings for one kit, merged over its defaults. */
    public function kitSettings(string $handle, array $defaults = []): array
    {
        $stored = $this->kits[$handle] ?? [];

        return is_array($stored) ? array_merge($defaults, $stored) : $defaults;
    }

    public function isKitEnabled(string $handle): bool
    {
        return (bool)($this->kits[$handle]['enabled'] ?? false);
    }

    /**
     * Whether kit markup should be injected into a URI.
     *
     * Matching is prefix-and-wildcard rather than regular expressions, because the people editing
     * this list are not writing regular expressions and a mis-anchored pattern here silently
     * removes a consent banner from the whole site.
     */
    public function injectsInto(?string $uri): bool
    {
        if (!$this->autoInject) {
            return false;
        }

        $uri = trim((string)$uri, '/');

        foreach ($this->normalizeList($this->excludedUris) as $pattern) {
            $pattern = trim($pattern, '/');

            if ($pattern === '') {
                continue;
            }

            if (StringHelper::contains($pattern, '*')) {
                if (fnmatch($pattern, $uri)) {
                    return false;
                }

                continue;
            }

            if ($uri === $pattern) {
                return false;
            }
        }

        return true;
    }

    /** @param mixed $value */
    private function normalizeList($value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\r\n,]+/', $value) ?: [];
        }

        if (!is_array($value)) {
            return [];
        }

        $out = [];

        foreach ($value as $item) {
            // An editable table posts rows; a checkbox group posts scalars. Both arrive here.
            if (is_array($item)) {
                $item = reset($item);
            }

            $item = trim((string)$item);

            if ($item !== '') {
                $out[] = $item;
            }
        }

        return array_values(array_unique($out));
    }

    /** @param mixed $value */
    private function normalizeMap($value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }

        return is_array($value) ? $value : [];
    }
}
