<?php

namespace justinholtweb\toss\models;

use craft\base\Model;

/**
 * What one visitor has consented to, right now.
 *
 * `decided` is separate from "granted nothing" on purpose. A visitor who has declined everything
 * and a visitor who has not been asked look identical if you only store the granted set, and the
 * difference between them is whether to show the banner.
 */
class ConsentState extends Model
{
    public string $token = '';
    public array $granted = ['necessary'];
    public bool $decided = false;
    public int $revision = 1;
    public ?string $source = null;

    public function allows(string $category): bool
    {
        if ($category === 'necessary' || $category === '') {
            return true;
        }

        return in_array($category, $this->granted, true);
    }

    /** Stale consent is consent to a vendor list that has since changed. */
    public function isStale(int $currentRevision): bool
    {
        return $this->decided && $this->revision < $currentRevision;
    }

    public function needsAsking(int $currentRevision): bool
    {
        return !$this->decided || $this->isStale($currentRevision);
    }

    public function toArray(array $fields = [], array $expand = [], $recursive = true): array
    {
        return [
            'granted' => array_values($this->granted),
            'decided' => $this->decided,
            'revision' => $this->revision,
        ];
    }
}
