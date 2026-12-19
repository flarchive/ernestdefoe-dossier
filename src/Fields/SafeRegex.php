<?php

namespace ErnestDefoe\Dossier\Fields;

/**
 * An admin's pattern for a text field, run so that no pattern and no value can
 * stall a request (ReDoS). Every match runs with PCRE's JIT off and its
 * backtracking and recursion capped, and gives up past a time cap: a value
 * that couldn't be checked is refused, never let through. When the admin
 * saves a pattern it is first run against inputs built to trip catastrophic
 * backtracking; one that hits the caps is refused.
 */
final class SafeRegex
{
    public const MAX_PATTERN = 200;

    /** Longer than any value a text field takes, so every check is bounded. */
    public const MAX_INPUT = 255;

    private const BACKTRACK_LIMIT = 10000;

    private const RECURSION_LIMIT = 1000;

    private const TIME_CAP_MS = 25;

    /** "ok", "invalid" (it doesn't compile, or is too long) or "slow" (it trips the caps). */
    public static function check(string $pattern): string
    {
        if ($pattern === '' || mb_strlen($pattern) > self::MAX_PATTERN || preg_match('/[\x00-\x1f]/', $pattern) || @preg_match(self::delimit($pattern), '') === false) {
            return 'invalid';
        }

        foreach (self::stressInputs($pattern) as $input) {
            if (self::matches($pattern, $input) === null) {
                return 'slow';
            }
        }

        return 'ok';
    }

    /** true or false, or null when the value couldn't be checked within the caps. */
    public static function matches(string $pattern, string $value): ?bool
    {
        if (mb_strlen($value) > self::MAX_INPUT) {
            return null;
        }

        $saved = [ini_get('pcre.backtrack_limit'), ini_get('pcre.recursion_limit'), ini_get('pcre.jit')];
        ini_set('pcre.backtrack_limit', (string) self::BACKTRACK_LIMIT);
        ini_set('pcre.recursion_limit', (string) self::RECURSION_LIMIT);
        ini_set('pcre.jit', '0');

        try {
            $started = hrtime(true);
            $result = @preg_match(self::delimit($pattern), $value);
            $error = preg_last_error();
            $elapsedMs = (hrtime(true) - $started) / 1e6;
        } finally {
            ini_set('pcre.backtrack_limit', (string) $saved[0]);
            ini_set('pcre.recursion_limit', (string) $saved[1]);
            ini_set('pcre.jit', (string) $saved[2]);
        }

        if ($result === false || $error !== PREG_NO_ERROR || $elapsedMs > self::TIME_CAP_MS) {
            return null;
        }

        return $result === 1;
    }

    /** The admin types the pattern alone; \x01 never appears in one (control characters are refused), so it delimits safely. */
    private static function delimit(string $pattern): string
    {
        return "\x01".$pattern."\x01u";
    }

    /**
     * Long runs of each common character class, each spoiled at the end so a
     * match must backtrack. The pattern's own literal characters go in as
     * spoilers too: PCRE gives up at once on a subject missing a character
     * the pattern requires, which would hide a catastrophic pattern.
     *
     * @return list<string>
     */
    private static function stressInputs(string $pattern): array
    {
        preg_match_all('/(?<!\\\\)[A-Za-z0-9@#%&=:;,.\/_ -]/', $pattern, $m);
        $literals = array_slice(array_values(array_unique($m[0])), 0, 12);
        $spoilers = ['!', "\u{fffd}", '', ...$literals];
        foreach ($literals as $a) {
            foreach ($literals as $b) {
                $spoilers[] = $a.$b;
            }
        }
        $spoilers = array_slice(array_values(array_unique($spoilers)), 0, 60);

        $inputs = [];
        foreach (['a', 'A', '0', '_', ' ', '-', '.', 'aA0', 'a ', 'ab', '@a.'] as $unit) {
            $run = substr(str_repeat($unit, (int) ceil(240 / strlen($unit))), 0, 240);
            foreach ($spoilers as $spoiler) {
                $inputs[] = $run.$spoiler;
            }
        }

        return $inputs;
    }
}
