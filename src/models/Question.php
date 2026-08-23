<?php

namespace justinholtweb\toss\models;

use craft\base\Model;

/**
 * One question in the questionnaire.
 *
 * A value object over the library array, so that the rest of the plugin talks about
 * `$question->isMultiple()` rather than `in_array($def['type'], ['multiselect', 'list'])` in five
 * places that will eventually disagree.
 */
class Question extends Model
{
    public string $key = '';
    public string $group = 'general';
    public string $type = 'text';
    public string $label = '';
    public ?string $instructions = null;
    public bool $required = false;
    public array $options = [];
    public array $columns = [];
    public ?array $when = null;
    public mixed $default = null;

    public static function fromDefinition(array $definition): self
    {
        $model = new self();
        $model->key = (string)($definition['key'] ?? '');
        $model->group = (string)($definition['group'] ?? 'general');
        $model->type = (string)($definition['type'] ?? 'text');
        $model->label = (string)($definition['label'] ?? $model->key);
        $model->instructions = $definition['instructions'] ?? null;
        $model->required = (bool)($definition['required'] ?? false);
        $model->options = $definition['options'] ?? [];
        $model->columns = $definition['columns'] ?? [];
        $model->when = $definition['when'] ?? null;
        $model->default = $definition['default'] ?? null;

        return $model;
    }

    public function isMultiple(): bool
    {
        return in_array($this->type, ['multiselect', 'list', 'table'], true);
    }

    public function isBoolean(): bool
    {
        return $this->type === 'bool';
    }

    /** The value a fresh install starts with. Never null for a multiple, so callers can iterate. */
    public function emptyValue(): mixed
    {
        if ($this->isMultiple()) {
            return [];
        }

        if ($this->isBoolean()) {
            return false;
        }

        return '';
    }

    /** A readable label for one stored option value, falling back to the value itself. */
    public function optionLabel(string $value): string
    {
        return (string)($this->options[$value] ?? $value);
    }
}
