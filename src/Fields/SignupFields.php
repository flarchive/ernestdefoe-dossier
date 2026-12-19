<?php

namespace ErnestDefoe\Dossier\Fields;

use ErnestDefoe\Dossier\Reach;
use Flarum\User\User;

/**
 * The custom fields asked for on the sign-up form: those the admin ticked
 * "on sign-up", that every member has (no group limit, since a new member has
 * no groups yet) and that the member fills in themself. Answers are checked
 * by the same rules as on the dossier (the pattern under the same caps) before
 * the account is created, and stored once it exists.
 */
class SignupFields
{
    public function __construct(protected Fields $fields, protected FieldValues $values, protected Reach $reach)
    {
    }

    public static function asks(Field $field): bool
    {
        return $field->on_signup && ! $field->group_ids && $field->edit_by === 'owner';
    }

    /** @return list<Field> */
    public function all(): array
    {
        return $this->fields->all()->filter(fn (Field $f) => self::asks($f))->values()->all();
    }

    /**
     * For the sign-up form (guests see it): each field's settings, the pattern included so the
     * browser can say early what the server will refuse. From the cache: no query.
     *
     * @return list<array<string, mixed>>
     */
    public function forForum(): array
    {
        return array_map(fn (Field $f) => [
            'key' => $f->key,
            'type' => $f->type,
            'name' => $f->name,
            'help' => $f->help,
            'config' => $f->settings(),
            'required' => $f->required !== 'none',
        ], $this->all());
    }

    /**
     * Checks a new member's answers; the account is refused before it is created if one is wrong
     * or a required one is missing. Returns what to store once it exists.
     *
     * @param array<string, mixed> $answers
     * @return array{rows: array<int, array<string, mixed>>, clear: list<int>, choices: array<int, list<string>>, narrow: array<int, string|null>}
     */
    public function check(User $user, array $answers): array
    {
        return $this->values->check($user, null, $answers, []);
    }

    /** @return list<Field> required sign-up fields these answers leave empty */
    public function missing(array $answers): array
    {
        return array_values(array_filter($this->all(), fn (Field $f) => $f->required !== 'none' && in_array($answers[$f->key] ?? null, [null, '', [], false], true)));
    }

    /** @param array{rows: array<int, array<string, mixed>>, clear: list<int>, choices: array<int, list<string>>, narrow: array<int, string|null>} $batch */
    public function store(User $user, array $batch): void
    {
        if ($batch['rows'] || $batch['choices']) {
            $this->values->store($user, $batch);
            $this->reach->refresh($user);
        }
    }
}
