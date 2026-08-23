<?php

namespace justinholtweb\toss\helpers;

/**
 * The condition vocabulary shared by questions, clauses and policy types.
 *
 * Declarative arrays, not expressions. A legal-text library does not need an expression
 * evaluator, and giving it one turns a data file into an execution surface that somebody will
 * eventually edit through a web form.
 *
 * **Named conditions are ANDed; values inside one are ORed** — except for the two "none of these"
 * forms, which is what makes them the exact complement of their positive partner:
 *
 * - `answerTruthy: [a, b]` — *any* of a, b is truthy
 * - `answerFalsy: [a, b]` — *none* of a, b is truthy
 * - `answerFilled: [a, b]` — *any* of a, b has a value
 * - `answerEmpty: [a, b]` — *none* of a, b has a value
 * - `answerIn: {k: [v1, v2]}` — every named key's answer includes one of its values
 * - `regime: [x, y]` — *any* of the regimes is active
 * - `regimeNone: [x, y]` — *none* of the regimes is active
 * - `policyType: [p]` — the policy being compiled is one of these
 *
 * Pairing them this way is the difference between "we do not sell your information" appearing on
 * a site that sells nothing and appearing on a site that sells one of two things.
 */
final class Conditions
{
    /**
     * @param array<string, mixed> $condition
     * @param array<string, mixed> $answers
     * @param string[] $regimes
     */
    public static function evaluate(?array $condition, array $answers, array $regimes = [], ?string $policyType = null): bool
    {
        if ($condition === null || $condition === []) {
            return true;
        }

        foreach ($condition as $name => $operand) {
            if (!self::evaluateOne((string)$name, $operand, $answers, $regimes, $policyType)) {
                return false;
            }
        }

        return true;
    }

    private static function evaluateOne(string $name, mixed $operand, array $answers, array $regimes, ?string $policyType): bool
    {
        return match ($name) {
            'answerTruthy' => self::anyTruthy((array)$operand, $answers),
            'answerFalsy' => !self::anyTruthy((array)$operand, $answers),
            'answerFilled' => self::anyFilled((array)$operand, $answers),
            'answerEmpty' => !self::anyFilled((array)$operand, $answers),
            'answerIn' => self::allIn((array)$operand, $answers),
            'regime' => (bool)array_intersect((array)$operand, $regimes),
            'regimeNone' => !array_intersect((array)$operand, $regimes),
            'policyType' => $policyType !== null && in_array($policyType, (array)$operand, true),
            // An unknown condition name is a typo in a data file, and silently passing it would
            // put a clause on a page it was written to stay off.
            default => false,
        };
    }

    private static function anyTruthy(array $keys, array $answers): bool
    {
        foreach ($keys as $key) {
            if (self::isTruthy(self::get($answers, (string)$key))) {
                return true;
            }
        }

        return false;
    }

    private static function anyFilled(array $keys, array $answers): bool
    {
        foreach ($keys as $key) {
            if (self::isFilled(self::get($answers, (string)$key))) {
                return true;
            }
        }

        return false;
    }

    private static function allIn(array $map, array $answers): bool
    {
        foreach ($map as $key => $wanted) {
            $value = self::get($answers, (string)$key);
            $have = is_array($value) ? $value : [$value];
            $have = array_map(static fn($v) => is_scalar($v) ? (string)$v : '', $have);

            if (!array_intersect($have, array_map('strval', (array)$wanted))) {
                return false;
            }
        }

        return true;
    }

    public static function isTruthy(mixed $value): bool
    {
        if (is_array($value)) {
            return $value !== [];
        }

        if (is_string($value)) {
            // '0' is a legitimate answer to "how many days", so only the obvious negatives count.
            return !in_array(strtolower(trim($value)), ['', 'false', 'no', 'off'], true);
        }

        return (bool)$value;
    }

    public static function isFilled(mixed $value): bool
    {
        if (is_array($value)) {
            return $value !== [];
        }

        if (is_bool($value)) {
            return $value;
        }

        return trim((string)$value) !== '';
    }

    /** Dotted lookup, with a flat key taking precedence — answers are stored flat. */
    public static function get(array $answers, string $key): mixed
    {
        if (array_key_exists($key, $answers)) {
            return $answers[$key];
        }

        $cursor = $answers;

        foreach (explode('.', $key) as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                return null;
            }

            $cursor = $cursor[$segment];
        }

        return $cursor;
    }
}
