<?php

namespace justinholtweb\toss\services;

use Craft;
use craft\base\Component;
use craft\helpers\Html;
use justinholtweb\toss\elements\Policy;
use justinholtweb\toss\helpers\Conditions;
use justinholtweb\toss\helpers\PolicyHtml;
use justinholtweb\toss\models\Clause;
use justinholtweb\toss\models\Compilation;
use justinholtweb\toss\models\ScriptEntry;
use justinholtweb\toss\models\Section;
use justinholtweb\toss\Plugin;

/**
 * Turns answers into a document.
 *
 * The compiler is a **pure function** of its inputs: the same answers, the same library, the same
 * overrides and the same script inventory produce the same bytes, every time. Purity is not
 * tidiness here, it is the feature — three things fall out of it that are otherwise hard:
 *
 * - **Drift is computable.** Compare the stamp of what is published with the stamp of what would
 *   compile now. One comparison catches a reworded clause from a `composer update`, a changed
 *   answer, and a newly added vendor, where checking clause versions alone would catch only the
 *   first.
 * - **A diff means something.** Two published versions differ only because an input differed.
 * - **CI can assert.** `toss/policies/check` fails a build over a policy that stopped being true.
 *
 * ## The two little languages
 *
 * Clause bodies are not Twig. They are edited by people who are not developers, and a template
 * language in that position is an execution surface. Instead:
 *
 * - `{{ dotted.key }}` interpolates a fact. A missing key renders as **nothing** and is collected
 *   as a warning — never left as literal braces in a published legal text, which is the one
 *   failure everybody sees and nobody can explain.
 * - `[[ … ]]` is an optional run that vanishes whole if any placeholder inside it is empty.
 *   Nesting works, resolved innermost-first, which is how an optional line sits inside an
 *   optional paragraph.
 *
 * Everything interpolated is escaped except the facts the library marks `raw` — a closed list.
 */
class Compiler extends Component
{
    /** Compile one policy for one site. */
    public function compile(Policy $policy, ?int $siteId = null): Compilation
    {
        $siteId ??= $policy->siteId ?? Craft::$app->getSites()->getCurrentSite()->id;
        $plugin = Plugin::getInstance();

        return $this->compileFrom([
            'policyType' => $policy->policyType,
            'facts' => array_merge(
                $plugin->questionnaire->facts($siteId),
                $this->policyFacts($policy)
            ),
            'regimes' => $plugin->questionnaire->regimes($siteId),
            'overrides' => is_array($policy->overrides) ? $policy->overrides : [],
            'customSections' => is_array($policy->customSections) ? $policy->customSections : [],
            'scripts' => $plugin->consent->scripts($siteId),
        ]);
    }

    /**
     * The whole of the compiler. Takes plain data, returns a compilation, touches nothing else.
     *
     * @param array{policyType: string, facts: array, regimes: string[], overrides: array, customSections: array, scripts: ScriptEntry[]} $input
     */
    public function compileFrom(array $input): Compilation
    {
        $library = Plugin::getInstance()->library;
        $policyType = (string)$input['policyType'];
        $facts = (array)$input['facts'];
        $regimes = (array)$input['regimes'];
        $overrides = (array)$input['overrides'];
        $scripts = (array)($input['scripts'] ?? []);

        $compilation = new Compilation();
        $usedFacts = [];
        $clauseStamp = [];

        foreach ($library->clausesFor($policyType) as $clause) {
            if ($this->isDisabled($clause, $overrides)) {
                continue;
            }

            if (!Conditions::evaluate($clause->when, $facts, $regimes, $policyType)) {
                continue;
            }

            $section = $this->renderClause($clause, $facts, $regimes, $overrides, $scripts, $usedFacts);

            if ($section->isEmpty() && $section->heading === '') {
                continue;
            }

            $compilation->sections[] = $section;
            $compilation->warnings = array_merge($compilation->warnings, $section->warnings);
            $clauseStamp[] = $clause->fingerprint();
        }

        foreach ($this->customSections($input['customSections'] ?? [], $facts, $usedFacts) as $section) {
            $compilation->sections[] = $section;
        }

        $compilation->missing = array_values(array_unique(array_map(
            static fn(string $w) => $w,
            array_filter($compilation->warnings, static fn(string $w) => str_starts_with($w, 'missing:'))
        )));

        $compilation->html = $this->assemble($compilation->sections);
        $compilation->plainText = $this->toPlainText($compilation->html);

        // An empty document is a heading with nothing under it, invisible on every screen that
        // lists what exists. Say so loudly rather than publishing a blank privacy policy.
        if ($compilation->isEmpty()) {
            $compilation->warnings[] = 'This policy compiled to nothing. Either every clause was switched off, or the answers it depends on are unanswered.';
        }

        ksort($usedFacts);

        $compilation->stamp = [
            'type' => $policyType,
            'library' => $library->version(),
            'regimes' => $regimes,
            'clauses' => $clauseStamp,
            'facts' => $usedFacts,
            'overrides' => $this->stampableOverrides($overrides),
            'custom' => array_map(
                static fn(array $s) => ['heading' => (string)($s['heading'] ?? ''), 'body' => (string)($s['body'] ?? '')],
                array_values((array)($input['customSections'] ?? []))
            ),
            'scripts' => $this->scriptDigest($scripts),
        ];

        return $compilation;
    }

    // ---------------------------------------------------------------------------------------

    private function renderClause(
        Clause $clause,
        array $facts,
        array $regimes,
        array $overrides,
        array $scripts,
        array &$usedFacts,
    ): Section {
        $section = new Section();
        $section->key = $clause->key;

        $override = $overrides[$clause->key] ?? [];

        $heading = trim((string)($override['heading'] ?? '')) !== ''
            ? (string)$override['heading']
            : $clause->heading;

        $overridden = trim((string)($override['body'] ?? '')) !== '';
        $body = $overridden ? (string)$override['body'] : $clause->body;

        $warnings = [];
        $section->heading = $this->interpolate($heading, $facts, $usedFacts, $warnings, $clause->key);
        $html = $this->interpolate($body, $facts, $usedFacts, $warnings, $clause->key);

        // Somebody's own text, unlike the library's: cleaned before it is published.
        if ($overridden) {
            $html = PolicyHtml::clean($html);
        }

        if ($clause->generator !== null) {
            $html .= $this->generate($clause->generator, $facts, $regimes, $scripts, $usedFacts);
        }

        $section->html = $html;
        $section->warnings = $warnings;

        if ($section->isEmpty() && $clause->required) {
            $section->warnings[] = sprintf('“%s” is a required section and it came out empty.', $section->heading ?: $clause->key);
        }

        return $section;
    }

    /**
     * `[[ … ]]` first, innermost outwards, then `{{ … }}`.
     *
     * Doing optional runs first is what lets an empty placeholder remove the sentence around it
     * rather than leaving "We can be reached at ." on a published page.
     */
    private function interpolate(string $text, array $facts, array &$usedFacts, array &$warnings, string $clauseKey): string
    {
        if ($text === '') {
            return '';
        }

        $raw = array_flip(Plugin::getInstance()->library->rawFacts());

        $guard = 0;

        while (str_contains($text, '[[') && $guard++ < 20) {
            $before = $text;

            $text = preg_replace_callback('/\[\[((?:(?!\[\[|\]\]).)*)\]\]/s', function(array $m) use ($facts, &$usedFacts) {
                $inner = $m[1];

                preg_match_all('/\{\{\s*([a-zA-Z0-9_.]+)\s*\}\}/', $inner, $found);

                foreach ($found[1] as $key) {
                    $value = $facts[$key] ?? null;
                    $usedFacts[$key] = $this->stampable($value);

                    // The whole run vanishes if any placeholder in it is empty.
                    if (!Conditions::isFilled($value)) {
                        return '';
                    }
                }

                return $inner;
            }, $text) ?? $text;

            if ($text === $before) {
                break;
            }
        }

        return preg_replace_callback(
            '/\{\{\s*([a-zA-Z0-9_.]+)\s*\}\}/',
            function(array $m) use ($facts, $raw, &$usedFacts, &$warnings) {
                $key = $m[1];
                $value = $facts[$key] ?? null;
                $usedFacts[$key] = $this->stampable($value);

                if (!Conditions::isFilled($value)) {
                    $warnings[] = 'missing:' . $key;

                    return '';
                }

                if (is_array($value)) {
                    $value = implode(', ', array_map('strval', $value));
                }

                $value = (string)$value;

                return isset($raw[$key]) ? $value : Html::encode($value);
            },
            $text
        ) ?? $text;
    }

    /** @return Section[] */
    private function customSections(array $definitions, array $facts, array &$usedFacts): array
    {
        $sections = [];
        $warnings = [];

        foreach ($definitions as $index => $definition) {
            $heading = trim((string)($definition['heading'] ?? ''));
            $body = trim((string)($definition['body'] ?? ''));

            if ($heading === '' && $body === '') {
                continue;
            }

            $section = new Section();
            $section->key = 'custom.' . $index;
            $section->custom = true;
            $section->heading = $this->interpolate($heading, $facts, $usedFacts, $warnings, $section->key);
            $section->html = PolicyHtml::clean($this->interpolate($body, $facts, $usedFacts, $warnings, $section->key));
            $sections[] = $section;
        }

        return $sections;
    }

    private function generate(string $generator, array $facts, array $regimes, array $scripts, array &$usedFacts): string
    {
        return match ($generator) {
            'privacySummary' => $this->generatePrivacySummary($facts, $regimes, $usedFacts),
            'dataCategories' => $this->generateOptionList('data.categories', $facts, $usedFacts),
            'dataSources' => $this->generateOptionList('data.sources', $facts, $usedFacts),
            'dataPurposes' => $this->generateOptionList('data.purposes', $facts, $usedFacts),
            'sharingRecipients' => $this->generateOptionList('sharing.recipients', $facts, $usedFacts),
            'vendorTable' => $this->generateVendorTable($facts, $usedFacts),
            'cookieCategories' => $this->generateCookieCategories($scripts),
            'cookieTable' => $this->generateCookieTable($scripts),
            default => '',
        };
    }

    private function generateOptionList(string $questionKey, array $facts, array &$usedFacts): string
    {
        $question = Plugin::getInstance()->library->question($questionKey);
        $values = (array)($facts[$questionKey] ?? []);
        $usedFacts[$questionKey] = $this->stampable($values);

        if (!$question || $values === []) {
            return '';
        }

        $items = '';

        foreach ($values as $value) {
            $items .= Html::tag('li', Html::encode($question->optionLabel((string)$value)));
        }

        return Html::tag('ul', $items);
    }

    private function generateVendorTable(array $facts, array &$usedFacts): string
    {
        $rows = (array)($facts['sharing.vendors'] ?? []);
        $usedFacts['sharing.vendors'] = $this->stampable($rows);

        if ($rows === []) {
            return '';
        }

        $body = '';

        foreach ($rows as $row) {
            $name = trim((string)($row['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $url = trim((string)($row['url'] ?? ''));

            $body .= Html::tag('tr',
                Html::tag('td', Html::encode($name))
                . Html::tag('td', Html::encode(trim((string)($row['purpose'] ?? ''))))
                . Html::tag('td', $url !== '' ? Html::a('Privacy policy', $url, ['rel' => 'nofollow noopener']) : '')
            );
        }

        if ($body === '') {
            return '';
        }

        return Html::tag('table',
            Html::tag('thead', Html::tag('tr',
                Html::tag('th', 'Provider') . Html::tag('th', 'What they do') . Html::tag('th', 'Their policy')
            ))
            . Html::tag('tbody', $body),
            ['class' => 'toss-table']
        );
    }

    /**
     * @param ScriptEntry[] $scripts
     */
    private function generateCookieCategories(array $scripts): string
    {
        $descriptions = [
            'necessary' => 'Strictly necessary — the site cannot work without them. They keep you signed in, remember what is in your basket, and protect forms against forgery. These are set whatever you choose.',
            'preferences' => 'Preferences — they remember choices you have made, such as language or a dismissed notice.',
            'analytics' => 'Analytics — they tell us which pages get read and where people give up, in aggregate.',
            'marketing' => 'Marketing — they build a picture of what you are interested in so that advertising can be targeted, here and on other sites.',
        ];

        $present = [];

        foreach ($scripts as $script) {
            $present[$script->category] = true;
        }

        $items = '';

        foreach ($descriptions as $category => $description) {
            if (!isset($present[$category])) {
                continue;
            }

            $items .= Html::tag('li', Html::encode($description));
        }

        return $items === '' ? '' : Html::tag('ul', $items);
    }

    /**
     * @param ScriptEntry[] $scripts
     */
    private function generateCookieTable(array $scripts): string
    {
        $body = '';

        foreach ($scripts as $script) {
            $cookies = array_filter(array_map('trim', $script->cookies));

            if ($cookies === [] && trim((string)$script->purpose) === '') {
                continue;
            }

            $body .= Html::tag('tr',
                Html::tag('td', Html::encode($script->name))
                . Html::tag('td', Html::encode(ucfirst($script->category)))
                . Html::tag('td', $cookies === [] ? '' : Html::tag('code', Html::encode(implode(', ', $cookies))))
                . Html::tag('td', Html::encode((string)$script->purpose))
                . Html::tag('td', $script->privacyUrl ? Html::a('Policy', $script->privacyUrl, ['rel' => 'nofollow noopener']) : '')
            );
        }

        if ($body === '') {
            return '';
        }

        return Html::tag('table',
            Html::tag('thead', Html::tag('tr',
                Html::tag('th', 'Service')
                . Html::tag('th', 'Category')
                . Html::tag('th', 'Cookies')
                . Html::tag('th', 'What it does')
                . Html::tag('th', 'Their policy')
            ))
            . Html::tag('tbody', $body),
            ['class' => 'toss-table']
        );
    }

    /**
     * The plain-language summary.
     *
     * Generated from the same answers as the detail below it, so it cannot drift away from the
     * document it summarises — which is the usual failure of a hand-written summary, and worse
     * than having none because people read the summary and stop.
     */
    private function generatePrivacySummary(array $facts, array $regimes, array &$usedFacts): string
    {
        $library = Plugin::getInstance()->library;
        $lines = [];

        $categories = (array)($facts['data.categories'] ?? []);
        $usedFacts['data.categories'] = $this->stampable($categories);

        if ($categories !== []) {
            $question = $library->question('data.categories');
            $names = array_map(
                static fn(string $v) => $question ? lcfirst($question->optionLabel($v)) : $v,
                array_slice($categories, 0, 3)
            );
            $lines[] = 'We collect ' . Html::encode(implode(', ', $names))
                . (count($categories) > 3 ? ', and a little more besides' : '') . '.';
        }

        $sells = Conditions::isTruthy($facts['sharing.sellsData'] ?? null)
            || Conditions::isTruthy($facts['sharing.sharesForAds'] ?? null);
        $usedFacts['sharing.sellsData'] = $this->stampable($facts['sharing.sellsData'] ?? null);
        $usedFacts['sharing.sharesForAds'] = $this->stampable($facts['sharing.sharesForAds'] ?? null);

        $lines[] = $sells
            ? 'We do sell or share personal information for advertising, and you can tell us to stop.'
            : 'We do not sell your personal information.';

        if (in_array('ccpa', $regimes, true) || in_array('us-state', $regimes, true)) {
            $lines[] = 'You can ask us what we hold about you, ask us to correct it, and ask us to delete it.';
        }

        $email = trim((string)($facts['contact.email'] ?? ''));
        $usedFacts['contact.email'] = $this->stampable($email);

        if ($email !== '') {
            $lines[] = 'Questions go to ' . Html::a(Html::encode($email), 'mailto:' . $email) . '.';
        }

        $lines[] = 'The detail is below, and it is the part that governs.';

        return Html::tag('ul', implode('', array_map(static fn(string $l) => Html::tag('li', $l), $lines)), [
            'class' => 'toss-summary',
        ]);
    }

    /** @param Section[] $sections */
    private function assemble(array $sections): string
    {
        $out = '';

        foreach ($sections as $section) {
            if ($section->isEmpty() && $section->heading === '') {
                continue;
            }

            $out .= '<section id="' . Html::encode($section->anchor()) . '">';

            if ($section->heading !== '') {
                $out .= Html::tag('h2', Html::encode($section->heading));
            }

            $out .= $section->html;
            $out .= '</section>';
        }

        return $out;
    }

    private function toPlainText(string $html): string
    {
        $text = preg_replace('/<\/(h[1-6]|p|li|tr|section)>/i', "\n", $html) ?? $html;
        $text = preg_replace('/<li>/i', '- ', $text) ?? $text;
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    private function isDisabled(Clause $clause, array $overrides): bool
    {
        if ($clause->required) {
            return false;
        }

        return !empty($overrides[$clause->key]['disabled']);
    }

    /** Facts injected for one policy that are not derived from the questionnaire. */
    private function policyFacts(Policy $policy): array
    {
        $version = $policy->versionNumber();

        return [
            'policy.name' => (string)$policy->title,
            'policy.url' => (string)($policy->getUrl() ?? ''),
            'policy.version' => $version !== null ? (string)$version : '',
            // UTC on both sides. An effective date that depends on the reader's clock is not a
            // date a contract can turn on, and mixing zones here is what makes a freshly
            // published policy report itself as out of date.
            'policy.effectiveDate' => ($policy->publishedAt instanceof \DateTime
                ? $policy->publishedAt
                : new \DateTime('now', new \DateTimeZone('UTC')))->format('j F Y'),
        ];
    }

    /** Values go into the stamp normalised, so that '1' and true do not read as a change. */
    private function stampable(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn($v) => $this->stampable($v), $value);
        }

        if (is_bool($value)) {
            return $value;
        }

        return $value === null ? null : (string)$value;
    }

    private function stampableOverrides(array $overrides): array
    {
        ksort($overrides);

        return array_map(static fn($o) => [
            'disabled' => !empty($o['disabled']),
            'heading' => (string)($o['heading'] ?? ''),
            'body' => (string)($o['body'] ?? ''),
        ], $overrides);
    }

    /**
     * @param ScriptEntry[] $scripts
     */
    private function scriptDigest(array $scripts): string
    {
        $parts = [];

        foreach ($scripts as $script) {
            $parts[] = $script->key . ':' . $script->category . ':' . implode(',', $script->cookies) . ':' . $script->purpose;
        }

        sort($parts);

        return substr(md5(implode('|', $parts)), 0, 12);
    }
}
