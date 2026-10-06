<?php

namespace justinholtweb\toss\services;

use Craft;
use craft\base\Component;
use craft\helpers\Db;
use craft\helpers\Json;
use craft\helpers\StringHelper;
use justinholtweb\toss\elements\Policy;
use justinholtweb\toss\helpers\Conditions;
use justinholtweb\toss\models\Compilation;
use justinholtweb\toss\Plugin;
use justinholtweb\toss\records\AcceptanceRecord;
use justinholtweb\toss\records\PolicyRecord;
use justinholtweb\toss\records\VersionRecord;

/**
 * Creating, compiling, publishing and versioning policies.
 *
 * The rule the whole service is built around: **compiling and publishing are separate acts.**
 * Compiling is cheap, automatic, and happens whenever an answer changes. Publishing is
 * deliberate, writes an immutable row, and is the thing somebody can be asked to sign off on.
 * Collapsing the two would mean a half-typed address appearing on a live privacy policy the
 * moment it was saved.
 */
class Policies extends Component
{
    public function findByHandle(string $handle, ?int $siteId = null): ?Policy
    {
        return Policy::find()
            ->handle($handle)
            ->siteId($siteId ?? Craft::$app->getSites()->getCurrentSite()->id)
            ->status(null)
            ->one();
    }

    public function findByType(string $policyType, ?int $siteId = null): ?Policy
    {
        return Policy::find()
            ->policyType($policyType)
            ->siteId($siteId ?? Craft::$app->getSites()->getCurrentSite()->id)
            ->status(null)
            ->one();
    }

    /** @return Policy[] */
    public function all(?int $siteId = null): array
    {
        return Policy::find()
            ->siteId($siteId ?? Craft::$app->getSites()->getCurrentSite()->id)
            ->status(null)
            ->all();
    }

    /**
     * Create a policy of a type.
     *
     * The handle is derived from the type and made unique. Handles are what Twig, ref tags and
     * the footer links kit look a policy up by, so they are not allowed to collide, and a deleted
     * policy releases its handle rather than parking it forever.
     */
    public function create(string $policyType, ?int $siteId = null): ?Policy
    {
        $library = Plugin::getInstance()->library;
        $definition = $library->type($policyType);

        if (!$definition) {
            return null;
        }

        $siteId ??= Craft::$app->getSites()->getPrimarySite()->id;

        $policy = new Policy();
        $policy->policyType = $policyType;
        $policy->siteId = $siteId;
        $policy->title = $definition['name'];
        $policy->handle = $this->uniqueHandle((string)($definition['slug'] ?? $policyType));
        $policy->slug = $this->uniqueSlug((string)($definition['slug'] ?? $policyType), $siteId);
        $policy->sortOrder = (int)($definition['order'] ?? 0);
        $policy->enabled = true;

        if (!Craft::$app->getElements()->saveElement($policy)) {
            return null;
        }

        $this->compileAndSave($policy);

        return $policy;
    }

    /** Compile a policy and store the result, without publishing it. */
    public function compileAndSave(Policy $policy): Compilation
    {
        $compilation = Plugin::getInstance()->compiler->compile($policy, $policy->siteId);

        $policy->html = $compilation->html;
        $policy->plainText = $compilation->plainText;
        $policy->stamp = $compilation->stamp;
        $policy->warnings = $compilation->warnings;
        $policy->compiledAt = new \DateTime('now', new \DateTimeZone('UTC'));

        Craft::$app->getElements()->saveElement($policy, false, false, false);

        return $compilation;
    }

    /**
     * Publish the current compilation as a new immutable version.
     *
     * `requiresAcceptance` is the editor's call, not ours. Toss cannot tell a typo fix from a new
     * arbitration clause, and guessing in either direction is worse than asking: guessing "yes"
     * trains people to click through, guessing "no" silently loses the record.
     */
    public function publish(Policy $policy, ?string $note = null, bool $requiresAcceptance = false, ?string $summary = null): ?VersionRecord
    {
        $compilation = $this->compileAndSave($policy);

        if ($compilation->isEmpty()) {
            return null;
        }

        $num = (int)VersionRecord::find()
            ->where(['policyId' => $policy->id, 'siteId' => $policy->siteId])
            ->max('num');

        $version = new VersionRecord();
        $version->policyId = $policy->id;
        $version->siteId = $policy->siteId;
        $version->num = $num + 1;
        $version->html = $compilation->html;
        $version->plainText = $compilation->plainText;
        $version->stamp = Json::encode($compilation->stamp);
        $version->note = $note;
        $version->summary = $summary;
        $version->libraryVersion = Plugin::getInstance()->library->version();
        $version->effectiveDate = Db::prepareDateForDb(new \DateTime());
        $version->requiresAcceptance = $requiresAcceptance;
        $version->publishedBy = Craft::$app->getUser()->getIdentity()?->id;

        if (!$version->save()) {
            return null;
        }

        $policy->publishedVersionId = $version->id;
        $policy->publishedAt = new \DateTime('now', new \DateTimeZone('UTC'));

        // Recompile after pointing at the version, because `policy.version` and
        // `policy.effectiveDate` are facts, and the text that quotes them has to quote the right
        // ones. Then write the corrected text back over the version we just stored — this is the
        // only place a version row is ever updated, and it happens before anybody can have seen it.
        $second = Plugin::getInstance()->compiler->compile($policy, $policy->siteId);

        $policy->html = $second->html;
        $policy->plainText = $second->plainText;
        $policy->stamp = $second->stamp;
        $policy->warnings = $second->warnings;

        Craft::$app->getElements()->saveElement($policy, false, false, false);

        $version->html = $second->html;
        $version->plainText = $second->plainText;
        $version->stamp = Json::encode($second->stamp);
        $version->save(false);

        return $version;
    }

    public function versionNumber(int $versionId): ?int
    {
        $num = VersionRecord::find()->select(['num'])->where(['id' => $versionId])->scalar();

        return $num === false || $num === null ? null : (int)$num;
    }

    public function version(int $versionId): ?VersionRecord
    {
        return VersionRecord::findOne($versionId);
    }

    /** @return VersionRecord[] newest first */
    public function versions(Policy $policy, int $limit = 50): array
    {
        /** @var VersionRecord[] $versions */
        $versions = VersionRecord::find()
            ->where(['policyId' => $policy->id, 'siteId' => $policy->siteId])
            ->orderBy(['num' => SORT_DESC])
            ->limit($limit)
            ->all();

        return $versions;
    }

    public function currentVersion(Policy $policy): ?VersionRecord
    {
        return $policy->publishedVersionId ? VersionRecord::findOne($policy->publishedVersionId) : null;
    }

    /** @return Policy[] policies whose published text no longer matches what would compile now */
    public function stale(?int $siteId = null): array
    {
        if (!Plugin::getInstance()->getSettings()->detectDrift) {
            return [];
        }

        return array_values(array_filter($this->all($siteId), static fn(Policy $p) => $p->isStale()));
    }

    /**
     * What changed between two versions, as a line diff.
     *
     * Plain-text lines rather than HTML, because a diff of markup shows a heading move as a
     * hundred changed characters and tells a reviewer nothing about whether the meaning moved.
     *
     * @return array<int, array{type: string, text: string}>
     */
    public function diff(?VersionRecord $from, ?VersionRecord $to): array
    {
        $a = $this->lines($from->plainText ?? '');
        $b = $this->lines($to->plainText ?? '');

        $lcs = $this->lcs($a, $b);

        $out = [];
        $i = 0;
        $j = 0;

        foreach ($lcs as $common) {
            while ($i < count($a) && $a[$i] !== $common) {
                $out[] = ['type' => 'removed', 'text' => $a[$i++]];
            }

            while ($j < count($b) && $b[$j] !== $common) {
                $out[] = ['type' => 'added', 'text' => $b[$j++]];
            }

            $out[] = ['type' => 'same', 'text' => $common];
            $i++;
            $j++;
        }

        while ($i < count($a)) {
            $out[] = ['type' => 'removed', 'text' => $a[$i++]];
        }

        while ($j < count($b)) {
            $out[] = ['type' => 'added', 'text' => $b[$j++]];
        }

        return $out;
    }

    /**
     * A one-line-per-change summary of what a republish would alter, in terms of *inputs*.
     *
     * This is the thing a stamp buys that a text diff cannot: "the CCPA clause was reworded in
     * the library" and "you changed your contact email" are different events with different
     * consequences, and a text diff makes them look identical.
     *
     * @return string[]
     */
    public function driftReasons(Policy $policy): array
    {
        $current = $this->currentVersion($policy);

        if (!$current) {
            return [];
        }

        $before = Json::decodeIfJson((string)$current->stamp);
        $after = Plugin::getInstance()->compiler->compile($policy, $policy->siteId)->stamp;

        if (!is_array($before)) {
            return ['The published version has no stamp, so what changed cannot be worked out. Republish to fix it.'];
        }

        $reasons = [];

        if (($before['library'] ?? null) !== ($after['library'] ?? null)) {
            $changed = array_diff($after['clauses'] ?? [], $before['clauses'] ?? []);
            $removed = array_diff($before['clauses'] ?? [], $after['clauses'] ?? []);

            $reasons[] = sprintf(
                'The clause library was updated (%s → %s).',
                $before['library'] ?? '?',
                $after['library'] ?? '?'
            );

            foreach ($changed as $fingerprint) {
                $reasons[] = 'Clause added or revised: ' . $fingerprint;
            }

            foreach ($removed as $fingerprint) {
                $reasons[] = 'Clause no longer applies: ' . $fingerprint;
            }
        }

        foreach (($after['facts'] ?? []) as $key => $value) {
            $was = $before['facts'][$key] ?? null;

            if ($was !== $value) {
                $reasons[] = sprintf('The answer to “%s” changed.', $this->factLabel($key));
            }
        }

        foreach (array_diff(array_keys($before['facts'] ?? []), array_keys($after['facts'] ?? [])) as $key) {
            $reasons[] = sprintf('“%s” is no longer used by this policy.', $this->factLabel($key));
        }

        if (($before['regimes'] ?? []) != ($after['regimes'] ?? [])) {
            $reasons[] = 'The legal regimes that apply changed.';
        }

        if (($before['scripts'] ?? null) !== ($after['scripts'] ?? null)) {
            $reasons[] = 'The cookie and vendor script inventory changed.';
        }

        if (($before['overrides'] ?? []) != ($after['overrides'] ?? [])) {
            $reasons[] = 'A clause override was edited.';
        }

        if (($before['custom'] ?? []) != ($after['custom'] ?? [])) {
            $reasons[] = 'A custom section was edited.';
        }

        return array_values(array_unique($reasons));
    }

    /** Recompile everything after something that changes every document. */
    public function onAnswersChanged(?int $siteId = null): void
    {
        if (!Plugin::getInstance()->getSettings()->autoCompile) {
            return;
        }

        Plugin::getInstance()->questionnaire->flush();

        foreach (Craft::$app->getSites()->getAllSites() as $site) {
            if ($siteId !== null && $site->id !== $siteId) {
                continue;
            }

            foreach ($this->all($site->id) as $policy) {
                $this->compileAndSave($policy);
            }
        }
    }

    /** How many people have accepted the current version, and how many accepted an older one. */
    public function acceptanceSummary(Policy $policy): array
    {
        $current = (int)AcceptanceRecord::find()
            ->where(['policyId' => $policy->id, 'siteId' => $policy->siteId, 'versionId' => $policy->publishedVersionId])
            ->count();

        $total = (int)AcceptanceRecord::find()
            ->where(['policyId' => $policy->id, 'siteId' => $policy->siteId])
            ->count();

        return ['current' => $current, 'outdated' => max(0, $total - $current), 'total' => $total];
    }

    /** Policy types that could sensibly exist on this site and do not yet. */
    public function suggestedTypes(?int $siteId = null): array
    {
        $plugin = Plugin::getInstance();
        $answers = $plugin->questionnaire->answers($siteId);
        $existing = array_map(static fn(Policy $p) => $p->policyType, $this->all($siteId));
        $suggested = [];

        foreach ($plugin->library->types() as $key => $definition) {
            if (in_array($key, $existing, true) || !empty($definition['custom'])) {
                continue;
            }

            if (!Conditions::evaluate($definition['requires'] ?? null, $answers)) {
                continue;
            }

            $suggested[$key] = $definition;
        }

        return $suggested;
    }

    // ---------------------------------------------------------------------------------------

    private function factLabel(string $key): string
    {
        return Plugin::getInstance()->library->question($key)->label ?? $key;
    }

    private function uniqueHandle(string $base): string
    {
        $handle = StringHelper::toKebabCase($base);
        $candidate = $handle;
        $suffix = 2;

        while (PolicyRecord::find()->where(['handle' => $candidate])->exists()) {
            $candidate = $handle . '-' . $suffix++;
        }

        return $candidate;
    }

    private function uniqueSlug(string $base, int $siteId): string
    {
        $slug = StringHelper::toKebabCase($base);
        $candidate = $slug;
        $suffix = 2;

        while (Policy::find()->slug($candidate)->siteId($siteId)->status(null)->exists()) {
            $candidate = $slug . '-' . $suffix++;
        }

        return $candidate;
    }

    /** @return string[] */
    private function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $text) ?: [])));
    }

    /**
     * Longest common subsequence, memoized.
     *
     * Recursion would blow the stack on a long privacy policy, so this is the bottom-up table.
     * Policies run to a few hundred lines, which is small enough that the quadratic table is not
     * worth avoiding.
     *
     * @return string[]
     */
    private function lcs(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);

        if ($n === 0 || $m === 0) {
            return [];
        }

        $table = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));

        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $table[$i][$j] = $a[$i] === $b[$j]
                    ? $table[$i + 1][$j + 1] + 1
                    : max($table[$i + 1][$j], $table[$i][$j + 1]);
            }
        }

        $out = [];
        $i = 0;
        $j = 0;

        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $out[] = $a[$i];
                $i++;
                $j++;
            } elseif ($table[$i + 1][$j] >= $table[$i][$j + 1]) {
                $i++;
            } else {
                $j++;
            }
        }

        return $out;
    }
}
