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
            $replacements['{{ ' . $name . ' }}'] = (string)$value;
            $replacements['{{' . $name . '}}'] = (string)$value;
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
}
