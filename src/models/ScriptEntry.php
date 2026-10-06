<?php

namespace justinholtweb\toss\models;

use craft\base\Model;

/**
 * A vendor tag in the inventory.
 *
 * `renderedCode` substitutes the row's own params into the preset's template. Params come from
 * the row and never from the questionnaire: a measurement ID is configuration, and letting a
 * legal answer reach a `<script>` body would turn the questionnaire into an injection surface.
 */
class ScriptEntry extends Model
{
    /**
     * What a parameter may contain: the identifiers vendors hand out — `G-ABC123`, `GTM-XYZ`,
     * `1234567890`, `example.com`. Parameters are substituted straight into a `<script>` body, so a
     * quote, bracket, space or angle bracket would let the value break out of its string; until
     * 5.0.1 a preset's measurement ID could carry arbitrary JavaScript onto every page.
     */
    public const PARAM_PATTERN = '/^[A-Za-z0-9._:\/\-]{0,200}$/';

    public ?int $id = null;
    public string $key = '';
    public string $name = '';
    public string $category = 'marketing';
    public string $placement = 'head';
    public string $code = '';
    public array $params = [];
    public array $cookies = [];
    public ?string $privacyUrl = null;
    public ?string $purpose = null;
    public ?int $siteId = null;
    public bool $enabled = true;
    public bool $custom = false;
    public int $sortOrder = 0;

    /** Whether this tag may run before a consent decision. */
    public function isNecessary(): bool
    {
        return $this->category === 'necessary';
    }

    public function hasCode(): bool
    {
        return trim($this->code) !== '' && $this->placement !== 'none';
    }

    public function renderedCode(): string
    {
        if (!$this->hasCode()) {
            return '';
        }

        $replacements = [];

        foreach ($this->params as $name => $value) {
            // A value saved before 5.0.1, or written straight to the table, is never trusted into a
            // script: one that isn't a plain identifier renders as nothing.
            $value = preg_match(self::PARAM_PATTERN, (string)$value) === 1 ? (string)$value : '';
            $replacements['{{ ' . $name . ' }}'] = $value;
            $replacements['{{' . $name . '}}'] = $value;
        }

        return strtr($this->code, $replacements);
    }

    /** Param names the preset wants that this row has not been given. */
    public function missingParams(array $expected): array
    {
        $missing = [];

        foreach (array_keys($expected) as $name) {
            if (trim((string)($this->params[$name] ?? '')) === '') {
                $missing[] = $name;
            }
        }

        return $missing;
    }

    protected function defineRules(): array
    {
        return [
            [['params'], 'validateParams'],
        ];
    }

    public function validateParams(string $attribute): void
    {
        foreach ($this->params as $name => $value) {
            if (preg_match(self::PARAM_PATTERN, (string)$value) !== 1) {
                $this->addError($attribute, \Craft::t('toss', '“{name}” can only contain letters, numbers and . _ : / -', ['name' => $name]));
            }
        }
    }
}
