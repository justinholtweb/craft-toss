<?php

namespace justinholtweb\toss\services;

use craft\base\Component;
use justinholtweb\toss\models\Clause;
use justinholtweb\toss\models\Question;

/**
 * The shipped library: questions, clauses, policy types, regimes, sentence templates and vendor
 * script presets.
 *
 * Read-only at runtime and versioned by content, not by hand. `composer update` is how a site's
 * legal texts get better — which is the answer to "what happens when the law changes" that the
 * WordPress plugin this is modelled on does not have. Because the library version is part of a
 * policy's stamp, an update that reworded a clause shows up as drift on every site that has that
 * clause, with the clause named.
 *
 * Everything is memoized per request. The files are `require`d, not parsed, so this costs one
 * opcache hit.
 */
class Library extends Component
{
    private ?array $_questions = null;
    private ?array $_clauses = null;
    private ?array $_types = null;
    private ?array $_regimes = null;
    private ?array $_templates = null;
    private ?array $_derived = null;
    private ?array $_scripts = null;
    private ?string $_version = null;

    /** @return array<string, Question> */
    public function questions(): array
    {
        if ($this->_questions !== null) {
            return $this->_questions;
        }

        $this->_questions = [];

        foreach ($this->readFile('questions.php') as $definition) {
            $question = Question::fromDefinition($definition);

            if ($question->key !== '') {
                $this->_questions[$question->key] = $question;
            }
        }

        return $this->_questions;
    }

    public function question(string $key): ?Question
    {
        return $this->questions()[$key] ?? null;
    }

    /** Questions grouped for display, in the order the file declares them. */
    public function questionGroups(): array
    {
        $groups = [];

        foreach ($this->questions() as $question) {
            $groups[$question->group][] = $question;
        }

        return $groups;
    }

    /** @return Clause[] sorted by order then key, so two clauses at the same order are stable. */
    public function clauses(): array
    {
        if ($this->_clauses !== null) {
            return $this->_clauses;
        }

        $clauses = [];

        foreach (glob(__DIR__ . '/../library/clauses/*.php') ?: [] as $file) {
            foreach ((array)require $file as $definition) {
                $clause = Clause::fromDefinition($definition);

                if ($clause->key !== '') {
                    $clauses[] = $clause;
                }
            }
        }

        usort($clauses, static fn(Clause $a, Clause $b) => [$a->order, $a->key] <=> [$b->order, $b->key]);

        return $this->_clauses = $clauses;
    }

    /** @return Clause[] */
    public function clausesFor(string $policyType): array
    {
        return array_values(array_filter(
            $this->clauses(),
            static fn(Clause $clause) => $clause->appliesTo($policyType)
        ));
    }

    public function clause(string $key): ?Clause
    {
        foreach ($this->clauses() as $clause) {
            if ($clause->key === $key) {
                return $clause;
            }
        }

        return null;
    }

    public function types(): array
    {
        if ($this->_types !== null) {
            return $this->_types;
        }

        $types = $this->readFile('types.php');

        uasort($types, static fn(array $a, array $b) => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));

        return $this->_types = $types;
    }

    public function type(string $key): ?array
    {
        return $this->types()[$key] ?? null;
    }

    public function typeName(string $key): string
    {
        return (string)($this->type($key)['name'] ?? ucfirst(str_replace('-', ' ', $key)));
    }

    /** The two policy types a free install may create. */
    public function liteTypes(): array
    {
        return array_keys(array_filter($this->types(), static fn(array $t) => !empty($t['lite'])));
    }

    public function regimes(): array
    {
        return $this->_regimes ??= $this->readFile('regimes.php');
    }

    public function templates(): array
    {
        return $this->_templates ??= $this->readFile('templates.php');
    }

    public function derived(): array
    {
        return $this->_derived ??= $this->readFile('derived.php');
    }

    /** Derived facts whose value is already HTML and must not be escaped again. */
    public function rawFacts(): array
    {
        return array_keys(array_filter($this->derived(), static fn(array $d) => !empty($d['raw'])));
    }

    public function scriptPresets(): array
    {
        return $this->_scripts ??= $this->readFile('scripts.php');
    }

    public function scriptPreset(string $key): ?array
    {
        return $this->scriptPresets()[$key] ?? null;
    }

    /**
     * A version for the library as a whole.
     *
     * The latest `updated` date plus a short hash of every clause fingerprint. The date is what a
     * human reads; the hash is what makes the version change when a clause body is edited without
     * anybody remembering to bump its date.
     */
    public function version(): string
    {
        if ($this->_version !== null) {
            return $this->_version;
        }

        $latest = '0000-00-00';
        $parts = [];

        foreach ($this->clauses() as $clause) {
            $parts[] = $clause->fingerprint() . ':' . md5($clause->heading . $clause->body);

            if ($clause->updated > $latest) {
                $latest = $clause->updated;
            }
        }

        return $this->_version = $latest . '.' . substr(md5(implode('|', $parts)), 0, 8);
    }

    /**
     * Every placeholder used anywhere in the library, with the clauses that use it.
     *
     * @return array<string, string[]>
     */
    public function placeholders(): array
    {
        $used = [];

        foreach ($this->clauses() as $clause) {
            preg_match_all('/\{\{\s*([a-zA-Z0-9_.]+)\s*\}\}/', $clause->heading . ' ' . $clause->body, $matches);

            foreach ($matches[1] as $key) {
                $used[$key][] = $clause->key;
            }
        }

        foreach ($this->templates() as $factKey => $variants) {
            foreach ($variants as $sentence) {
                preg_match_all('/\{\{\s*([a-zA-Z0-9_.]+)\s*\}\}/', $sentence, $matches);

                foreach ($matches[1] as $key) {
                    $used[$key][] = 'template:' . $factKey;
                }
            }
        }

        return array_map('array_unique', $used);
    }

    /**
     * Structural problems in the library itself.
     *
     * Not called `validate()`: `Component` extends `yii\base\Model`, whose `validate()` has a
     * different signature, and overriding it is a fatal compile error rather than a runtime one —
     * so the whole console blows up before anything can report it.
     *
     * This is a build-time check with a test behind it, not a runtime screen: a placeholder no
     * question produces renders as nothing, and "nothing" in a published legal document is the
     * one failure mode that is invisible to everybody until it matters.
     *
     * @return string[]
     */
    public function problems(): array
    {
        $problems = [];
        $known = array_flip(array_keys($this->questions()));

        foreach (array_keys($this->derived()) as $key) {
            $known[$key] = true;
        }

        foreach ($this->placeholders() as $placeholder => $users) {
            if (!isset($known[$placeholder])) {
                $problems[] = sprintf(
                    '“%s” is used by %s but nothing produces it.',
                    $placeholder,
                    implode(', ', $users)
                );
            }
        }

        $types = $this->types();

        foreach ($this->clauses() as $clause) {
            foreach ($clause->policyTypes as $policyType) {
                if (!isset($types[$policyType])) {
                    $problems[] = sprintf('Clause “%s” targets unknown policy type “%s”.', $clause->key, $policyType);
                }
            }

            if ($clause->policyTypes === []) {
                $problems[] = sprintf('Clause “%s” belongs to no policy type, so it can never appear.', $clause->key);
            }

            if ($clause->body === '' && $clause->generator === null) {
                $problems[] = sprintf('Clause “%s” has neither a body nor a generator.', $clause->key);
            }
        }

        $seen = [];

        foreach ($this->clauses() as $clause) {
            if (isset($seen[$clause->key])) {
                $problems[] = sprintf('Clause key “%s” is defined more than once.', $clause->key);
            }

            $seen[$clause->key] = true;
        }

        // Every policy type needs at least one clause, or creating it produces a heading with
        // nothing under it and no error anywhere.
        foreach ($types as $key => $definition) {
            if (!empty($definition['custom'])) {
                continue;
            }

            if ($this->clausesFor($key) === []) {
                $problems[] = sprintf('Policy type “%s” has no clauses.', $key);
            }
        }

        return $problems;
    }

    /**
     * Not called `load()` either — `yii\base\Model::load()` is public, and a private override is
     * another fatal compile error. Both traps come from the same place: `Component` is a `Model`,
     * and a service that reads like a plain object is quietly inheriting sixty method names.
     */
    private function readFile(string $file): array
    {
        $path = __DIR__ . '/../library/' . $file;

        return is_file($path) ? (array)require $path : [];
    }
}
