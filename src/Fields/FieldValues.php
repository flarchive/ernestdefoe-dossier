<?php

namespace ErnestDefoe\Dossier\Fields;

use Carbon\Carbon;
use ErnestDefoe\Dossier\Input;
use Flarum\User\Exception\PermissionDeniedException;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;

/**
 * Members' answers to the custom fields: read a member's in two queries (their
 * answers, then the options ticked in multi-selects), and save a batch of them
 * in a fixed number of queries however many fields change.
 */
class FieldValues
{
    public function __construct(protected Fields $fields, protected FieldTypes $types, protected Input $input, protected ConnectionInterface $db)
    {
    }

    /**
     * @return array{values: Collection<int, Value>, choices: array<int, list<string>>} answers keyed by field id; ticked options by answer id
     */
    public function of(User $owner): array
    {
        $values = Value::query()->where('user_id', $owner->id)->get()->keyBy('field_id');
        $multi = $values->filter(fn (Value $v) => $this->fields->all()->firstWhere('id', $v->field_id)?->type === 'multi')->pluck('id')->all();
        $choices = [];

        if ($multi) {
            foreach ($this->db->table(Value::CHOICES)->whereIn('value_id', $multi)->orderBy('position')->get(['value_id', 'option_key']) as $row) {
                $choices[(int) $row->value_id][] = (string) $row->option_key;
            }
        }

        return ['values' => $values, 'choices' => $choices];
    }

    /** @return list<int> the member's group ids, read only when some field is limited to groups */
    public function groupsOf(User $owner): array
    {
        if (! $this->fields->all()->contains(fn (Field $f) => (bool) $f->group_ids)) {
            return [];
        }

        $groups = $owner->relationLoaded('groups') ? $owner->groups : $owner->groups()->get(['groups.id']);

        return $groups->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Saves answers ({key: value}, null to clear) and the member's own visibility
     * choices ({key: level}, null for the field's). Everything is checked first:
     * a field the actor may not edit refuses the whole save, so nothing half-saves.
     *
     * @param array<string, mixed> $answers
     * @param array<string, mixed> $levels
     */
    public function save(User $owner, User $actor, array $answers, array $levels): void
    {
        $this->store($owner, $this->check($owner, $actor, $answers, $levels));
    }

    /**
     * Checks a batch of answers and shapes them for {@see store()}. With no actor (sign-up) only
     * the fields asked for at sign-up may be answered, and the member fills those in themself.
     *
     * @param array<string, mixed> $answers
     * @param array<string, mixed> $levels
     * @return array{rows: array<int, array<string, mixed>>, clear: list<int>, choices: array<int, list<string>>, narrow: array<int, string|null>}
     */
    public function check(User $owner, ?User $actor, array $answers, array $levels): array
    {
        $groups = $actor ? $this->groupsOf($owner) : [];
        $batch = ['rows' => [], 'clear' => [], 'choices' => [], 'narrow' => []];

        foreach (array_unique([...array_keys($answers), ...array_keys($levels)]) as $key) {
            $field = is_string($key) ? $this->fields->byKey($key) : null;

            if (! $field || ($actor ? ! $field->appliesTo($groups) : ! SignupFields::asks($field))) {
                $this->input->fail('fields.'.$key, 'unknown_field');
            }

            if ($actor && ! FieldGate::canEdit($field, $actor, $owner)) {
                throw new PermissionDeniedException();
            }

            if (array_key_exists($key, $levels)) {
                $level = $levels[$key];
                if ($level !== null && (! $field->member_may_narrow || ! in_array($level, FieldGate::LEVELS, true))) {
                    $this->input->fail('fieldVisibility.'.$key, 'invalid_visibility');
                }
                $batch['narrow'][$field->id] = $level;
            }

            if (array_key_exists($key, $answers)) {
                $stored = $this->types->value($field, $answers[$key]);

                if ($stored === null) {
                    $batch['clear'][] = $field->id;
                    continue;
                }

                if (isset($stored['choices'])) {
                    $batch['choices'][$field->id] = $stored['choices'];
                    unset($stored['choices']);
                }

                $batch['rows'][$field->id] = $stored + ['value_text' => null, 'value_long' => null, 'value_num' => null, 'value_date' => null];
            }
        }

        return $batch;
    }

    /**
     * Stores a checked batch in a fixed number of queries however many fields it holds.
     *
     * @param array{rows: array<int, array<string, mixed>>, clear: list<int>, choices: array<int, list<string>>, narrow: array<int, string|null>} $batch
     */
    public function store(User $owner, array $batch): void
    {
        ['rows' => $rows, 'clear' => $clear, 'choices' => $choices, 'narrow' => $narrow] = $batch;

        $this->db->transaction(function () use ($owner, $rows, $clear, $choices, $narrow) {
            if ($clear) {
                Value::purge(Value::query()->where('user_id', $owner->id)->whereIn('field_id', $clear));
            }

            $now = Carbon::now();
            $upsert = [];
            foreach ($rows as $fieldId => $row) {
                $upsert[] = ['field_id' => $fieldId, 'user_id' => $owner->id, 'updated_at' => $now] + $row;
            }
            if ($upsert) {
                Value::query()->upsert($upsert, ['field_id', 'user_id'], ['value_text', 'value_long', 'value_num', 'value_date', 'updated_at']);
            }

            // The member's own narrower level, on answers that exist (one statement per level used, at most four).
            foreach (array_unique(array_map(fn ($l) => $l ?? '', $narrow)) as $level) {
                $fieldIds = array_keys(array_filter($narrow, fn ($l) => ($l ?? '') === $level));
                Value::query()->where('user_id', $owner->id)->whereIn('field_id', $fieldIds)->update(['visibility' => $level === '' ? null : $level]);
            }

            if ($choices) {
                $ids = Value::query()->where('user_id', $owner->id)->whereIn('field_id', array_keys($choices))->pluck('id', 'field_id');
                $this->db->table(Value::CHOICES)->whereIn('value_id', $ids->values()->all())->delete();
                $insert = [];
                foreach ($choices as $fieldId => $keys) {
                    foreach ($keys as $position => $optionKey) {
                        $insert[] = ['value_id' => $ids[$fieldId], 'option_key' => $optionKey, 'position' => $position];
                    }
                }
                $this->db->table(Value::CHOICES)->insert($insert);
            }
        });
    }
}
