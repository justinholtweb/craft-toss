<?php

namespace justinholtweb\toss\services;

use Craft;
use craft\base\Component;
use craft\helpers\Html;
use craft\helpers\Json;
use justinholtweb\toss\helpers\Conditions;
use justinholtweb\toss\models\Question;
use justinholtweb\toss\Plugin;
use justinholtweb\toss\records\AnswerRecord;

/**
 * The questionnaire: the answers, and the facts derived from them.
 *
 * Two rules shape everything here.
 *
 * **A site row holds only what differs.** The global row (`siteId` null) is the business; a site
 * row is the handful of keys that are not the same on that site. A translated site is the same
 * company, and making somebody retype the address for it guarantees that one of the two copies
 * is eventually wrong. A blank value in a site row therefore falls back — it does not erase, or
 * saving an override with three fields would empty the address out of that site's policies.
 *
 * **Derivation happens once.** `company.display`, the address block, the governing-law phrase and
 * the sentences chosen by a dropdown are computed here and nowhere else. Deriving them in each
 * clause is how the imprint and the privacy policy end up disagreeing about the address.
 */
class Questionnaire extends Component
{
    private array $_answers = [];
    private array $_facts = [];
    private array $_regimes = [];

    /** The raw stored answers for one scope, with nothing merged or defaulted. */
    public function stored(?int $siteId = null): array
    {
        $record = $this->record($siteId);
        $decoded = $record ? Json::decodeIfJson((string)$record->answers) : [];

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * The effective answers for a site: defaults, then the global row, then the site's overrides,
     * with questions whose `when` is false blanked.
     *
     * Blanking rather than merely hiding matters. Turning "do you sell physical goods" off must
     * not leave a stale shipping address to be picked up by a clause whose own condition happens
     * to be true for another reason.
     */
    public function answers(?int $siteId = null): array
    {
        $siteId ??= Craft::$app->getSites()->getCurrentSite()->id;
        $cacheKey = (string)$siteId;

        if (isset($this->_answers[$cacheKey])) {
            return $this->_answers[$cacheKey];
        }

        $questions = Plugin::getInstance()->library->questions();
        $answers = [];

        foreach ($questions as $key => $question) {
            $answers[$key] = $question->default ?? $question->emptyValue();
        }

        $layers = ['global' => $this->stored(null), 'site' => $this->stored($siteId)];

        foreach ($layers as $scope => $layer) {
            foreach ($layer as $key => $value) {
                if (!isset($questions[$key])) {
                    continue;
                }

                // An empty override falls back to the layer beneath rather than clearing it.
                // Keyed by scope name rather than compared by value, because a site row that
                // happens to be identical to the global one is still a site row.
                if ($scope === 'site' && $this->isBlank($value)) {
                    continue;
                }

                $answers[$key] = $this->normalize($questions[$key], $value);
            }
        }

        // Two passes: a question can be hidden by an answer that is itself hidden, and one pass
        // would leave the second one standing.
        for ($pass = 0; $pass < 2; $pass++) {
            foreach ($questions as $key => $question) {
                if ($question->when !== null && !Conditions::evaluate($question->when, $answers)) {
                    $answers[$key] = $question->emptyValue();
                }
            }
        }

        return $this->_answers[$cacheKey] = $answers;
    }

    /** Answers plus derived facts, which is what the compiler interpolates. */
    public function facts(?int $siteId = null): array
    {
        $siteId ??= Craft::$app->getSites()->getCurrentSite()->id;

        if (isset($this->_facts[$siteId])) {
            return $this->_facts[$siteId];
        }

        $answers = $this->answers($siteId);

        // array_merge, not `+`. The union operator keeps the left-hand value, so `$answers + $d`
        // would silently discard every derived fact whose key collides with a question.
        return $this->_facts[$siteId] = array_merge($answers, $this->derive($answers, $siteId));
    }

    /** The legal regimes active for a site, derived rather than asked about. */
    public function regimes(?int $siteId = null): array
    {
        $siteId ??= Craft::$app->getSites()->getCurrentSite()->id;

        if (isset($this->_regimes[$siteId])) {
            return $this->_regimes[$siteId];
        }

        $answers = $this->answers($siteId);
        $active = [];

        foreach (Plugin::getInstance()->library->regimes() as $key => $definition) {
            if (Conditions::evaluate($definition['when'] ?? null, $answers)) {
                $active[] = $key;
            }
        }

        return $this->_regimes[$siteId] = $active;
    }

    public function save(array $answers, ?int $siteId = null): bool
    {
        $questions = Plugin::getInstance()->library->questions();
        $clean = [];

        foreach ($answers as $key => $value) {
            if (!isset($questions[$key])) {
                continue;
            }

            $clean[$key] = $this->normalize($questions[$key], $value);
        }

        $record = $this->record($siteId) ?? new AnswerRecord(['siteId' => $siteId]);
        $record->answers = Json::encode($clean);

        if (!$record->save()) {
            return false;
        }

        $this->flush();

        return true;
    }

    /** Required questions that are visible and unanswered. */
    public function missingRequired(?int $siteId = null): array
    {
        $answers = $this->answers($siteId);
        $missing = [];

        foreach (Plugin::getInstance()->library->questions() as $key => $question) {
            if (!$question->required) {
                continue;
            }

            if ($question->when !== null && !Conditions::evaluate($question->when, $answers)) {
                continue;
            }

            if (!Conditions::isFilled($answers[$key] ?? null)) {
                $missing[] = $question;
            }
        }

        return $missing;
    }

    /** @return Question[] */
    public function visibleQuestions(?int $siteId = null): array
    {
        $answers = $this->answers($siteId);

        return array_filter(
            Plugin::getInstance()->library->questions(),
            static fn(Question $q) => $q->when === null || Conditions::evaluate($q->when, $answers)
        );
    }

    /** Rough share of visible questions answered, for a progress bar that means something. */
    public function completeness(?int $siteId = null): int
    {
        $visible = $this->visibleQuestions($siteId);

        if ($visible === []) {
            return 100;
        }

        $answers = $this->answers($siteId);
        $filled = 0;

        foreach ($visible as $key => $question) {
            // A boolean is answered the moment it is saved, and there is no way to tell "no" from
            // "not yet" — so booleans count as answered rather than dragging the bar down forever.
            if ($question->isBoolean() || Conditions::isFilled($answers[$key] ?? null)) {
                $filled++;
            }
        }

        return (int)round($filled / count($visible) * 100);
    }

    public function flush(): void
    {
        $this->_answers = [];
        $this->_facts = [];
        $this->_regimes = [];
    }

    // ---------------------------------------------------------------------------------------

    private function record(?int $siteId): ?AnswerRecord
    {
        return AnswerRecord::findOne(['siteId' => $siteId]);
    }

    private function isBlank(mixed $value): bool
    {
        if (is_array($value)) {
            return $value === [];
        }

        if (is_bool($value)) {
            return false;
        }

        return trim((string)$value) === '';
    }

    private function normalize(Question $question, mixed $value): mixed
    {
        if ($question->isBoolean()) {
            return (bool)$value && $value !== 'false';
        }

        if ($question->type === 'table') {
            if (!is_array($value)) {
                return [];
            }

            // An editable table posts a blank trailing row whenever somebody clicks add and then
            // thinks better of it. Rows that are entirely empty are not rows.
            return array_values(array_filter($value, static function($row) {
                foreach ((array)$row as $cell) {
                    if (trim((string)$cell) !== '') {
                        return true;
                    }
                }

                return false;
            }));
        }

        if ($question->isMultiple()) {
            $value = is_array($value) ? $value : array_filter(array_map('trim', explode(',', (string)$value)));

            return array_values(array_filter(array_map('strval', $value), static fn($v) => $v !== ''));
        }

        return is_scalar($value) ? trim((string)$value) : '';
    }

    /**
     * @return array<string, string> the derived facts
     */
    private function derive(array $answers, int $siteId): array
    {
        $library = Plugin::getInstance()->library;
        $get = static fn(string $key) => Conditions::get($answers, $key);
        $str = static fn(string $key) => trim((string)(Conditions::get($answers, $key) ?? ''));

        $derived = [];

        $derived['company.display'] = $str('company.tradingName') ?: $str('company.name');

        $addressLines = array_values(array_filter([
            $derived['company.display'],
            $str('company.street'),
            $str('company.street2'),
            trim(implode(' ', array_filter([
                $str('company.city') ? $str('company.city') . ',' : '',
                $str('company.state'),
                $str('company.postalCode'),
            ]))),
            $str('company.country'),
        ]));

        $derived['company.addressInline'] = implode(', ', $addressLines);
        $derived['company.addressBlock'] = $addressLines === []
            ? ''
            : '<p>' . implode('<br>', array_map([Html::class, 'encode'], $addressLines)) . '</p>';

        $derived['contact.link'] = $str('contact.email') !== ''
            ? Html::a(Html::encode($str('contact.email')), 'mailto:' . $str('contact.email'))
            : '';

        $derived['optOut.href'] = $str('sharing.optOutUrl')
            ?: ($str('contact.email') !== '' ? 'mailto:' . $str('contact.email') : '');

        $derived['data.breachSentence'] = $get('data.breachNotify')
            ? 'If a breach affects your personal information, we will tell you and the relevant regulator as quickly as the law requires, and sooner where we can.'
            : '';

        $categories = (array)($get('data.categories') ?: []);
        $categoryQuestion = $library->question('data.categories');
        $derived['data.categoryList'] = $this->readableList(array_map(
            static fn(string $value) => $categoryQuestion ? lcfirst($categoryQuestion->optionLabel($value)) : $value,
            $categories
        ));

        $derived['rights.appealSentence'] = $get('rights.appealProcess')
            ? 'If we turn down a request, you may appeal by replying to our decision. We will answer the appeal in writing, and tell you how to complain to your state attorney general if you are still unhappy.'
            : '';

        $derived['rights.gpcSentence'] = $get('rights.honorsGpc')
            ? 'We do honour Global Privacy Control signals, which is a different and more specific thing.'
            : '';

        $derived['children.consentSentence'] = $this->template(
            'children.consentSentence',
            $get('children.verifiableConsent') ? 'yes' : 'no'
        );

        $governing = array_values(array_filter([$str('company.governingState'), $str('company.governingCountry')]));
        $derived['terms.governingLaw'] = $governing === [] ? 'the United States' : implode(', ', $governing);
        $derived['terms.forum'] = $str('company.governingState')
            ?: ($str('company.state') ?: $str('company.governingCountry'));

        $derived['terms.changeSentence'] = $this->template('terms.changeSentence', $str('terms.noticeOfChanges'));
        $derived['commerce.returnShippingSentence'] = $this->template('commerce.returnShippingSentence', $str('commerce.returnShippingPaidBy'));
        $derived['commerce.digitalRefundSentence'] = $this->template(
            'commerce.digitalRefundSentence',
            $get('commerce.digitalRefundable') ? 'yes' : 'no'
        );

        $derived['eula.product'] = $str('eula.productName') ?: $str('site.name');
        $derived['eula.grantSentence'] = $this->template('eula.grantSentence', $str('eula.licenceType'));

        $derived['dmca.email'] = $str('dmca.agentEmail') ?: $str('contact.email');

        $derived['cookies.policyLink'] = $this->cookiePolicyLink($siteId);
        $derived['cookies.preferencesLink'] = $this->preferencesLink();

        // Sentence templates may themselves contain placeholders — the digital refund sentence
        // names the refund window. Resolve them against the facts we have so far, once.
        foreach ($derived as $key => $value) {
            if (is_string($value) && str_contains($value, '{{')) { // @phpstan-ignore function.alreadyNarrowedType (defensive: a derived fact need not stay a string)
                $derived[$key] = preg_replace_callback(
                    '/\{\{\s*([a-zA-Z0-9_.]+)\s*\}\}/',
                    static function(array $m) use ($answers, $derived) {
                        $resolved = $derived[$m[1]] ?? Conditions::get($answers, $m[1]);

                        return is_scalar($resolved) ? (string)$resolved : '';
                    },
                    $value
                );
            }
        }

        return $derived;
    }

    private function template(string $fact, string $choice): string
    {
        $variants = Plugin::getInstance()->library->templates()[$fact] ?? [];

        return (string)($variants[$choice] ?? $variants['default'] ?? '');
    }

    private function readableList(array $items): string
    {
        $items = array_values(array_filter(array_map('trim', $items)));

        if ($items === []) {
            return '';
        }

        if (count($items) === 1) {
            return $items[0];
        }

        $last = array_pop($items);

        return implode(', ', $items) . ' and ' . $last;
    }

    private function cookiePolicyLink(int $siteId): string
    {
        try {
            $policy = Plugin::getInstance()->policies->findByType('cookies', $siteId);
        } catch (\Throwable) {
            return '';
        }

        if (!$policy || !$policy->publishedVersionId || !$policy->getUrl()) {
            return '';
        }

        return 'Read our ' . Html::a('cookie policy', $policy->getUrl()) . ' for the detail.';
    }

    private function preferencesLink(): string
    {
        if (!Plugin::getInstance()->getSettings()->isKitEnabled('cookie-consent')) {
            return '';
        }

        return 'use the ' . Html::button('cookie settings', [
            'type' => 'button',
            'data' => ['toss-consent' => 'open'],
            'class' => 'toss-inline-button',
        ]) . ' link to reopen the panel';
    }
}
