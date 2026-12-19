<?php

namespace ErnestDefoe\Dossier\Fields;

use Carbon\Carbon;
use ErnestDefoe\Dossier\Input;
use ErnestDefoe\Dossier\Url;
use Flarum\Foundation\ValidationException;
use Illuminate\Support\Str;

/**
 * What each type of custom field takes: the admin's settings for it (config),
 * a member's answer (checked and shaped for storage), and the answer as it is
 * shown. Option keys are always strings that don't look like numbers, so no
 * browser re-sorts them (JavaScript orders integer-like keys first).
 */
class FieldTypes
{
    public const TYPES = ['text', 'textarea', 'number', 'dropdown', 'multi', 'checkbox', 'date', 'url'];

    public const MAX_OPTIONS = 100;

    public function __construct(protected Input $input, protected LiteText $lite)
    {
    }

    /**
     * The admin's settings for a type, cleaned: unknown keys dropped, limits clamped.
     *
     * @return array<string, mixed>
     */
    public function config(string $type, mixed $in): array
    {
        $in = is_array($in) ? $in : [];
        $line = fn (string $key, int $max) => isset($in[$key]) && is_scalar($in[$key]) && trim((string) $in[$key]) !== '' ? mb_substr(trim((string) $in[$key]), 0, $max) : null;
        $number = fn (string $key) => isset($in[$key]) && is_numeric($in[$key]) && abs((float) $in[$key]) < 1e15 ? (float) $in[$key] : null;

        $config = match ($type) {
            'text' => [
                'max' => max(1, min(255, (int) ($in['max'] ?? 100))),
                'pattern' => $line('pattern', SafeRegex::MAX_PATTERN + 1),
                'patternMessage' => $line('patternMessage', 150),
                'prefix' => $line('prefix', 20),
                'placeholder' => $line('placeholder', 80),
            ],
            'textarea' => ['max' => max(1, min(5000, (int) ($in['max'] ?? 1000)))],
            'number' => [
                'decimals' => max(0, min(4, (int) ($in['decimals'] ?? 0))),
                'min' => $number('min'),
                'max' => $number('max'),
                'unit' => $line('unit', 20),
            ],
            'dropdown' => ['options' => $this->options($in['options'] ?? null)],
            'multi' => [
                'options' => $this->options($in['options'] ?? null),
                'minPicks' => isset($in['minPicks']) ? max(0, min(self::MAX_OPTIONS, (int) $in['minPicks'])) : null,
                'maxPicks' => isset($in['maxPicks']) ? max(1, min(self::MAX_OPTIONS, (int) $in['maxPicks'])) : null,
            ],
            'checkbox' => ['label' => $line('label', 80)],
            'date' => [
                'month' => ! empty($in['month']),
                'min' => $this->day($in['min'] ?? null),
                'max' => $this->day($in['max'] ?? null),
            ],
            'url' => ['domains' => $this->domains($in['domains'] ?? null)],
            default => $this->input->fail('type', 'invalid'),
        };

        if ($type === 'text' && $config['pattern'] !== null) {
            $check = SafeRegex::check($config['pattern']);
            if ($check !== 'ok') {
                $this->input->fail('config.pattern', "pattern_$check", ['max' => SafeRegex::MAX_PATTERN]);
            }
        }

        if (in_array($type, ['dropdown', 'multi'], true) && ! $config['options']) {
            $this->input->fail('config.options', 'options_required');
        }

        if ($type === 'number' && $config['min'] !== null && $config['max'] !== null && $config['min'] > $config['max']) {
            $this->input->fail('config.max', 'invalid');
        }

        return array_filter($config, fn ($v) => $v !== null && $v !== false);
    }

    /**
     * A member's answer, checked against the field and shaped for storage;
     * null when it is empty (the answer is removed).
     *
     * @return array{value_text?: string, value_long?: string, value_num?: string, value_date?: string, choices?: list<string>}|null
     */
    public function value(Field $field, mixed $in): ?array
    {
        $c = $field->settings();
        $key = 'fields.'.$field->key;

        if ($in === null || $in === '' || $in === [] || $in === false) {
            return null;
        }

        return match ($field->type) {
            'text' => $this->text($field, $c, $in, $key),
            'textarea' => ($t = $this->input->text($in, (int) ($c['max'] ?? 1000), $key)) === null ? null : ['value_long' => $t],
            'number' => $this->number($c, $in, $key),
            'dropdown' => is_string($in) && in_array($in, array_column($c['options'] ?? [], 'key'), true) ? ['value_text' => $in] : $this->input->fail($key, 'invalid_option'),
            'multi' => $this->multi($c, $in, $key),
            'checkbox' => in_array($in, [true, 1, '1'], true) ? ['value_num' => '1'] : $this->input->fail($key, 'invalid'),
            'date' => $this->date($c, $in, $key),
            'url' => $this->url($c, $in, $key),
            default => null,
        };
    }

    /**
     * One line, checked against the admin's pattern under {@see SafeRegex}'s caps.
     *
     * @param array<string, mixed> $c
     * @return array{value_text: string}|null
     */
    private function text(Field $field, array $c, mixed $in, string $key): ?array
    {
        $text = $this->input->line($in, (int) ($c['max'] ?? 100), $key);

        if ($text !== null && isset($c['pattern'])) {
            $ok = SafeRegex::matches($c['pattern'], $text);
            if ($ok === null) {
                $this->input->fail($key, 'pattern_unchecked');
            }
            if ($ok === false) {
                throw new ValidationException([$key => $c['patternMessage'] ?? $this->input->translate('pattern_mismatch')]);
            }
        }

        return $text === null ? null : ['value_text' => $text];
    }

    /**
     * @param array<string, mixed> $c
     * @return array{value_num: string}
     */
    private function number(array $c, mixed $in, string $key): array
    {
        if (! is_numeric($in)) {
            $this->input->fail($key, 'not_a_number');
        }

        $decimals = (int) ($c['decimals'] ?? 0);
        $number = (float) $in;
        if ($decimals === 0 && floor($number) !== $number) {
            $this->input->fail($key, 'whole_number');
        }

        $number = round($number, $decimals);
        if ((isset($c['min']) && $number < $c['min']) || (isset($c['max']) && $number > $c['max']) || abs($number) >= 1e15) {
            $this->input->fail($key, 'out_of_range', ['min' => $c['min'] ?? '−∞', 'max' => $c['max'] ?? '∞']);
        }

        return ['value_num' => number_format($number, $decimals, '.', '')];
    }

    /**
     * @param array<string, mixed> $c
     * @return array{choices: list<string>}
     */
    private function multi(array $c, mixed $in, string $key): array
    {
        $picked = is_array($in) ? array_values(array_unique(array_filter($in, 'is_string'))) : [];

        if (! $picked || array_diff($picked, array_column($c['options'] ?? [], 'key')) || count($picked) !== count(is_array($in) ? $in : [0])) {
            $this->input->fail($key, 'invalid_option');
        }

        if (count($picked) < (int) ($c['minPicks'] ?? 0) || count($picked) > (int) ($c['maxPicks'] ?? self::MAX_OPTIONS)) {
            $this->input->fail($key, 'picks', ['min' => (int) ($c['minPicks'] ?? 1), 'max' => (int) ($c['maxPicks'] ?? self::MAX_OPTIONS)]);
        }

        return ['choices' => $picked];
    }

    /**
     * A day, or the first of a month for a month-only field ("YYYY-MM" is taken as that month).
     *
     * @param array<string, mixed> $c
     * @return array{value_date: string}
     */
    private function date(array $c, mixed $in, string $key): array
    {
        $day = $this->day(is_string($in) && preg_match('/^\d{4}-\d{2}$/', $in) ? "$in-01" : $in);

        if ($day === null || (isset($c['min']) && $day < $c['min']) || (isset($c['max']) && $day > $c['max'])) {
            $this->input->fail($key, 'invalid_date');
        }

        return ['value_date' => ! empty($c['month']) ? substr($day, 0, 8).'01' : $day];
    }

    /**
     * An http(s) address, on one of the admin's sites when there is a list.
     *
     * @param array<string, mixed> $c
     * @return array{value_text: string}
     */
    private function url(array $c, mixed $in, string $key): array
    {
        $url = is_string($in) && mb_strlen($in) <= 255 ? Url::safe(trim($in)) : null;
        $host = $url ? strtolower((string) parse_url($url, PHP_URL_HOST)) : '';
        $allowed = $c['domains'] ?? [];

        if ($url === null || ($allowed && ! array_filter($allowed, fn (string $d) => $host === $d || str_ends_with($host, ".$d")))) {
            $this->input->fail($key, $url === null ? 'invalid_url' : 'url_domain', ['domains' => implode(', ', $allowed)]);
        }

        return ['value_text' => $url];
    }

    /**
     * An answer as readers see it: the stored value, and how it reads.
     *
     * @param list<string> $choices
     * @return array{value: mixed, display: mixed, html?: string, month?: bool, min?: float, max?: float}|null
     */
    public function present(Field $field, Value $value, array $choices): ?array
    {
        $c = $field->settings();
        $labels = array_column($c['options'] ?? [], 'label', 'key');

        return match ($field->type) {
            'text' => $value->value_text === null ? null : ['value' => $value->value_text, 'display' => ($c['prefix'] ?? '').$value->value_text],
            'textarea' => $value->value_long === null ? null : ['value' => $value->value_long, 'display' => $value->value_long, 'html' => $this->lite->render($value->value_long)],
            'number' => $value->value_num === null ? null : [
                'value' => (float) $value->value_num,
                'display' => trim(number_format((float) $value->value_num, (int) ($c['decimals'] ?? 0)).' '.($c['unit'] ?? '')),
                // A number with both bounds is drawn as a bar between them.
            ] + (isset($c['min'], $c['max']) && $c['max'] > $c['min'] ? ['min' => (float) $c['min'], 'max' => (float) $c['max']] : []),
            'dropdown' => isset($labels[$value->value_text]) ? ['value' => $value->value_text, 'display' => $labels[$value->value_text]] : null,
            'multi' => ($kept = array_values(array_filter($choices, fn ($k) => isset($labels[$k])))) ? ['value' => $kept, 'display' => array_map(fn ($k) => $labels[$k], $kept)] : null,
            'checkbox' => $value->value_num !== null && (float) $value->value_num > 0 ? ['value' => true, 'display' => $c['label'] ?? $field->name] : null,
            'date' => $value->value_date ? ['value' => $value->value_date->toDateString(), 'display' => $value->value_date->toDateString(), 'month' => ! empty($c['month'])] : null,
            'url' => $value->value_text === null ? null : ['value' => $value->value_text, 'display' => preg_replace('#^https?://(www\.)?#', '', rtrim($value->value_text, '/'))],
            default => null,
        };
    }

    /** @return list<array{key: string, label: string}> */
    private function options(mixed $in): array
    {
        $options = [];

        foreach (is_array($in) ? array_slice($in, 0, self::MAX_OPTIONS) : [] as $option) {
            $label = is_array($option) && is_scalar($option['label'] ?? null) ? trim(mb_substr((string) $option['label'], 0, 80)) : '';
            if ($label === '') {
                continue;
            }

            $key = is_array($option) && is_string($option['key'] ?? null) ? $option['key'] : '';
            if (! preg_match('/^[a-z][a-z0-9_-]{0,63}$/', $key)) {
                // Derived from the label, and never integer-like (UI rule 9): a leading letter.
                $key = 'o-'.substr(Str::slug($label) ?: 'option', 0, 60);
            }

            $base = $key;
            for ($n = 2; isset($options[$key]); $n++) {
                $key = substr($base, 0, 60)."-$n";
            }

            $options[$key] = ['key' => $key, 'label' => $label];
        }

        return array_values($options);
    }

    /** @return list<string> */
    private function domains(mixed $in): array
    {
        $domains = [];

        foreach (is_array($in) ? array_slice($in, 0, 20) : [] as $domain) {
            $domain = is_string($domain) ? strtolower(trim(preg_replace('#^https?://|/.*$#', '', trim($domain)) ?? '')) : '';
            if (preg_match('/^(?=.{1,253}$)([a-z0-9-]{1,63}\.)+[a-z]{2,63}$/', $domain)) {
                $domains[] = $domain;
            }
        }

        return array_values(array_unique($domains));
    }

    private function day(mixed $in): ?string
    {
        if (! is_string($in) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $in)) {
            return null;
        }

        $date = Carbon::createFromFormat('!Y-m-d', $in);

        return $date && $date->format('Y-m-d') === $in && $date->year >= 1900 && $date->year <= 2200 ? $in : null;
    }
}
