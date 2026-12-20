<?php

namespace ErnestDefoe\Dossier\Fields;

use Flarum\Database\AbstractModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A custom profile field the admin made.
 *
 * @property int $id
 * @property string $key
 * @property string $type one of {@see FieldTypes::TYPES}
 * @property string $name
 * @property string|null $help
 * @property string|null $icon
 * @property array<string, mixed>|null $config
 * @property string $visibility one of {@see FieldGate::LEVELS}
 * @property bool $member_may_narrow
 * @property string $edit_by owner|staff
 * @property list<int>|null $group_ids
 * @property string $required none|nudge|posting
 * @property bool $on_signup
 * @property bool $searchable
 * @property int $position
 */
class Field extends AbstractModel
{
    public const REQUIRED = ['none', 'nudge', 'posting'];

    public const EDIT_BY = ['owner', 'staff'];

    /** The types members can be found by: each is an indexed lookup, never a text search. */
    public const SEARCHABLE = ['dropdown', 'multi', 'number', 'checkbox'];

    /** The types that fit on a user card, and in a post's header (short, one line). */
    public const CARD_TYPES = ['text', 'number', 'dropdown', 'multi', 'checkbox', 'date', 'url'];

    public const POST_TYPES = ['text', 'number', 'dropdown', 'checkbox', 'date', 'url'];

    protected $table = 'dossier_fields';

    public $timestamps = true;

    protected $casts = [
        'config' => 'array',
        'member_may_narrow' => 'boolean',
        'on_signup' => 'boolean',
        'searchable' => 'boolean',
        'group_ids' => 'array',
        'position' => 'integer',
    ];

    /** @return HasMany<Value, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(Value::class, 'field_id');
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        return $this->config ?? [];
    }

    /** Whether this member has the field at all: every member, or only those in its groups. */
    public function appliesTo(array $groupIds): bool
    {
        return ! $this->group_ids || array_intersect($this->group_ids, $groupIds);
    }
}
