<?php

namespace justinholtweb\toss\models;

use craft\base\Model;
use craft\helpers\Json;

/**
 * The result of compiling one policy for one site.
 *
 * Carries the stamp as well as the text. The stamp is the point: two compilations with the same
 * stamp are the same document, which is how drift detection avoids diffing HTML.
 *
 * @property Section[] $sections
 */
class Compilation extends Model
{
    /** @var Section[] */
    public array $sections = [];

    public string $html = '';
    public string $plainText = '';
    public array $stamp = [];

    /** Things that are wrong but not fatal — a missing answer, an empty section. */
    public array $warnings = [];

    /** Question keys a clause wanted and the questionnaire did not have. */
    public array $missing = [];

    public function isEmpty(): bool
    {
        foreach ($this->sections as $section) {
            if (!$section->isEmpty()) {
                return false;
            }
        }

        return true;
    }

    /**
     * A stable digest of the inputs, for cheap comparison.
     *
     * Craft's `Json::encode`, not PHP's — and the same call on both sides of a drift comparison.
     * Craft's adds `JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE`, so mixing the two encoders
     * makes every policy containing a URL read as drifted the moment it is published.
     */
    public function digest(): string
    {
        return hash('sha256', Json::encode($this->stamp));
    }

    public function tableOfContents(): array
    {
        $out = [];

        foreach ($this->sections as $section) {
            if ($section->heading === '' || $section->isEmpty()) {
                continue;
            }

            $out[] = ['heading' => $section->heading, 'anchor' => $section->anchor()];
        }

        return $out;
    }
}
