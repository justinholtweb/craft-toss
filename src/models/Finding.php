<?php

namespace justinholtweb\toss\models;

use craft\base\Model;

/**
 * One audit finding.
 *
 * Every finding carries a remedy. A compliance screen that lists problems without saying what to
 * do about them trains people to ignore it, and an ignored audit is worse than none because it
 * looks like coverage.
 */
class Finding extends Model
{
    public const SEVERITY_CRITICAL = 'critical';
    public const SEVERITY_WARNING = 'warning';
    public const SEVERITY_NOTICE = 'notice';

    public string $severity = self::SEVERITY_NOTICE;
    public string $key = '';
    public string $title = '';
    public string $detail = '';
    public string $remedy = '';
    public ?string $url = null;
    public ?string $urlLabel = null;

    public function isProblem(): bool
    {
        return $this->severity !== self::SEVERITY_NOTICE;
    }

    public function weight(): int
    {
        return match ($this->severity) {
            self::SEVERITY_CRITICAL => 0,
            self::SEVERITY_WARNING => 1,
            default => 2,
        };
    }
}
