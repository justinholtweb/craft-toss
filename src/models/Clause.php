<?php

namespace justinholtweb\toss\models;

use craft\base\Model;

/**
 * One clause from the library.
 *
 * `version` and `updated` are what make maintenance possible: when a `composer update` brings a
 * reworded clause, Toss can say which clause changed and when, rather than presenting a wall of
 * diff and hoping somebody reads it.
 */
class Clause extends Model
{
    public string $key = '';
    public array $policyTypes = [];
    public int $order = 500;
    public string $version = '1.0.0';
    public string $updated = '';
    public string $heading = '';
    public string $body = '';
    public ?array $when = null;
    public ?string $generator = null;

    /** A required clause cannot be switched off by an editor. */
    public bool $required = false;

    public static function fromDefinition(array $definition): self
    {
        $model = new self();
        $model->key = (string)($definition['key'] ?? '');
        $model->policyTypes = (array)($definition['policyTypes'] ?? []);
        $model->order = (int)($definition['order'] ?? 500);
        $model->version = (string)($definition['version'] ?? '1.0.0');
        $model->updated = (string)($definition['updated'] ?? '');
        $model->heading = (string)($definition['heading'] ?? '');
        $model->body = (string)($definition['body'] ?? '');
        $model->when = $definition['when'] ?? null;
        $model->generator = $definition['generator'] ?? null;
        $model->required = (bool)($definition['required'] ?? false);

        return $model;
    }

    public function appliesTo(string $policyType): bool
    {
        return in_array($policyType, $this->policyTypes, true);
    }

    /** The identity a stamp records: change either and the clause counts as changed. */
    public function fingerprint(): string
    {
        return $this->key . '@' . $this->version;
    }
}
