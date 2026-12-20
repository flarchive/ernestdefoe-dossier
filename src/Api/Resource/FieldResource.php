<?php

namespace ErnestDefoe\Dossier\Api\Resource;

use ErnestDefoe\Dossier\Fields\Field;
use ErnestDefoe\Dossier\Fields\FieldGate;
use ErnestDefoe\Dossier\Fields\Fields;
use ErnestDefoe\Dossier\Fields\FieldTypes;
use ErnestDefoe\Dossier\Fields\Value;
use ErnestDefoe\Dossier\Input;
use ErnestDefoe\Dossier\Job\RecomputeReach;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Api\Sort\SortColumn;
use Flarum\Group\Group;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Database\Eloquent\Builder;
use Laminas\Diactoros\Response\EmptyResponse;
use Tobyz\JsonApiServer\Context as OriginalContext;

/**
 * The admin's custom profile fields. Only admins read or change them here;
 * members get the fields they have with their dossier. A field's key and type
 * are fixed once members have answered it, so no answer is ever read as
 * another type.
 *
 * @extends AbstractDatabaseResource<Field>
 */
class FieldResource extends AbstractDatabaseResource
{
    public function __construct(private readonly Fields $fields, private readonly FieldTypes $types, private readonly Input $input, private readonly Queue $queue)
    {
    }

    public function type(): string
    {
        return 'dossier-fields';
    }

    public function model(): string
    {
        return Field::class;
    }

    /** How many members answered each field, for the delete warning: one query for the whole list. */
    public function scope(Builder $query, OriginalContext $context): void
    {
        $query->withCount('values');
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()->admin()->defaultSort('position'),
            Endpoint\Show::make()->admin(),
            Endpoint\Create::make()->admin(),
            Endpoint\Update::make()->admin(),
            Endpoint\Delete::make()->admin(),
            // {"ids": [3, 1, 2]}: the fields in their new order, in one statement.
            Endpoint\Endpoint::make('dossier.fields.order')
                ->route('POST', '/order')
                ->admin()
                ->action(function (Context $context) {
                    $ids = array_values(array_unique(array_map('intval', (array) ($context->body()['ids'] ?? []))));
                    if ($ids) {
                        $query = Field::query()->whereIn('id', $ids);
                        $when = implode(' ', array_map(fn (int $id, int $position) => "WHEN $id THEN $position", $ids, array_keys($ids)));
                        // Integers from the list above, so they go into the CASE as numbers.
                        $query->update(['position' => $query->getQuery()->raw('CASE '.$query->getQuery()->getGrammar()->wrap('id')." $when ELSE ".count($ids).' END')]);
                        $this->fields->forget();
                    }

                    return [];
                })
                ->response(fn () => new EmptyResponse(204)),
        ];
    }

    public function creating(object $model, OriginalContext $context): ?object
    {
        /** @var Field $model */
        $model->position = (int) Field::query()->max('position') + 1;

        return $model;
    }

    public function saving(object $model, OriginalContext $context): ?object
    {
        /** @var Field $model */
        if (! preg_match('/^[a-z][a-z0-9_]{1,39}$/', (string) $model->key)) {
            $this->input->fail('key', 'invalid');
        }

        if (! in_array($model->type, FieldTypes::TYPES, true)) {
            $this->input->fail('type', 'invalid');
        }

        if ($model->isDirty('key') && Field::query()->where('key', $model->key)->whereKeyNot($model->id ?? 0)->exists()) {
            $this->input->fail('key', 'key_taken');
        }

        if ($model->exists && $model->isDirty(['key', 'type']) && Value::query()->where('field_id', $model->id)->exists()) {
            $this->input->fail('key', 'key_locked');
        }

        $model->config = $this->types->config($model->type, $model->config);

        return $model;
    }

    public function saved(object $model, OriginalContext $context): ?object
    {
        /** @var Field $model */
        $this->fields->forget();

        // Who may see answers changed: whether each dossier has something to show is worked out again.
        if (! $model->wasRecentlyCreated && $model->wasChanged(['visibility', 'member_may_narrow', 'group_ids'])) {
            $this->queue->push(new RecomputeReach());
        }

        return $model;
    }

    /** Its answers go with it (here as well as by foreign key, which SQLite only enforces when it is switched on). */
    public function deleting(object $model, OriginalContext $context): void
    {
        /** @var Field $model */
        Value::purge(Value::query()->where('field_id', $model->id));
    }

    public function deleted(object $model, OriginalContext $context): void
    {
        $this->fields->forget();
        $this->queue->push(new RecomputeReach());
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('key')->writable()->requiredOnCreate()->maxLength(40),
            Schema\Str::make('type')->writable()->requiredOnCreate()->in(FieldTypes::TYPES),
            Schema\Str::make('name')->writable()->requiredOnCreate()->maxLength(80)->rule('regex:/\S/'),
            Schema\Str::make('help')->nullable()->writable()->maxLength(255),
            Schema\Str::make('icon')->nullable()->writable()->maxLength(60)->rule('regex:/^[a-z0-9 -]*$/'),
            Schema\Arr::make('config')
                ->get(fn (Field $f) => $f->settings())
                ->writable()
                ->set(fn (Field $f, $value) => $f->config = is_array($value) ? $value : []),
            Schema\Str::make('visibility')->writable()->in(FieldGate::LEVELS),
            Schema\Boolean::make('memberMayNarrow')->property('member_may_narrow')->writable(),
            Schema\Str::make('editBy')->property('edit_by')->writable()->in(Field::EDIT_BY),
            Schema\Arr::make('groupIds')
                ->get(fn (Field $f) => $f->group_ids ?? [])
                ->writable()
                ->set(function (Field $f, $value) {
                    $ids = array_values(array_unique(array_map('intval', is_array($value) ? $value : [])));
                    // Only real groups a member can join: never guests or members (everyone has those).
                    $f->group_ids = $ids ? Group::query()->whereIn('id', $ids)->whereNotIn('id', [Group::GUEST_ID, Group::MEMBER_ID])->pluck('id')->map(fn ($id) => (int) $id)->all() ?: null : null;
                }),
            Schema\Str::make('required')->writable()->in(Field::REQUIRED),
            Schema\Boolean::make('onSignup')->property('on_signup')->writable(),
            Schema\Boolean::make('searchable')->writable(),
            Schema\Integer::make('position'),
            Schema\Integer::make('answerCount')->get(fn (Field $f) => (int) $f->getAttribute('values_count')),
        ];
    }

    public function sorts(): array
    {
        return [SortColumn::make('position')];
    }
}
