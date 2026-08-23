<?php

namespace justinholtweb\toss\models;

use craft\base\Model;
use craft\helpers\StringHelper;

/**
 * One compiled section of a policy.
 *
 * The anchor is lower-cased and hyphenated rather than being the clause key, because anchors end
 * up in URLs that people paste into emails and support tickets, and `#privacy.rightsCcpa` looks
 * like a bug in a way `#your-california-rights` does not.
 */
class Section extends Model
{
    public string $key = '';
    public string $heading = '';
    public string $html = '';
    public array $warnings = [];
    public bool $custom = false;

    public function anchor(): string
    {
        $source = $this->heading !== '' ? $this->heading : $this->key;

        return StringHelper::slugify(StringHelper::toLowerCase($source));
    }

    public function isEmpty(): bool
    {
        return trim(strip_tags($this->html)) === '';
    }
}
