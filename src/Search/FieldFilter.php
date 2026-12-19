<?php

namespace ErnestDefoe\Dossier\Search;

use ErnestDefoe\Dossier\Fields\Field;
use ErnestDefoe\Dossier\Fields\FieldGate;
use ErnestDefoe\Dossier\Fields\Fields;
use ErnestDefoe\Dossier\Fields\Value;
use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\User\User;
use Illuminate\Database\Query\Builder;

/**
 * Finds members by a custom field the admin made searchable: GET /api/users?filter[dossier]=platform:o-pc
 * (an option of a dropdown or multi-select), squad:1 (a ticked checkbox), rank>=50, rank<=90 or rank=78
 * (a number). Several terms (filter[dossier][]=…) must all match; "-dossier" excludes.
 *
 * Every term is one indexed lookup (field + option, or field + number range): never a text search.
 * A viewer only finds members by an answer they could see: a field above their level is no match, and so
 * is an answer its member narrowed below it.
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class FieldFilter implements FilterInterface
{
    public function __construct(protected Fields $fields)
    {
    }

    public function getFilterKey(): string
    {
        return 'dossier';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $actor = $state->getActor();
        $query = $state->getQuery();
        $rank = $this->rankFor($actor);

        foreach (array_slice((array) $value, 0, 5) as $term) {
            $field = null;
            $match = is_string($term) && preg_match('/^([a-z][a-z0-9_]{1,39})(:|>=|<=|=)([a-z0-9_.-]{1,64})$/', $term, $m) ? $m : null;
            $field = $match ? $this->fields->byKey($match[1]) : null;

            if (! $field || ! $field->searchable || ! in_array($field->type, Field::SEARCHABLE, true) || ! $actor->hasPermission('ernestdefoe-dossier.view') || ! FieldGate::allows($field->visibility, $rank)) {
                // Nothing matches a term this viewer can't search by.
                if (! $negate) {
                    $query->whereIn('users.id', []);
                }
                continue;
            }

            $method = $negate ? 'whereNotExists' : 'whereExists';
            $query->getQuery()->{$method}(function (Builder $sub) use ($field, $match, $rank) {
                $sub->select('dossier_values.id')
                    ->from('dossier_values')
                    ->whereColumn('dossier_values.user_id', 'users.id')
                    ->where('dossier_values.field_id', $field->id);

                // A field limited to groups counts only for its members still in them (their old answer is shown nowhere).
                if ($field->group_ids) {
                    $sub->whereExists(fn (Builder $g) => $g->select('group_user.user_id')->from('group_user')
                        ->whereColumn('group_user.user_id', 'dossier_values.user_id')
                        ->whereIn('group_user.group_id', $field->group_ids));
                }

                // An answer its member narrowed below this viewer's level doesn't count.
                if ($field->member_may_narrow) {
                    $sub->where(fn (Builder $q) => $q->whereNull('dossier_values.visibility')->orWhereIn('dossier_values.visibility', $this->levelsFor($rank)));
                }

                [, , $op, $operand] = $match;

                match ($field->type) {
                    // An option is named with ":"; any other operator on an option matches nothing.
                    'dropdown' => $op === ':' ? $sub->where('dossier_values.value_text', $operand) : $sub->whereIn('dossier_values.id', []),
                    'multi' => $op === ':' ? $sub->whereExists(fn (Builder $c) => $c->select('value_id')->from(Value::CHOICES)
                        ->whereColumn(Value::CHOICES.'.value_id', 'dossier_values.id')
                        ->where(Value::CHOICES.'.option_key', $operand)) : $sub->whereIn('dossier_values.id', []),
                    'checkbox' => $sub->where('dossier_values.value_num', '>', 0),
                    'number' => is_numeric($operand)
                        ? $sub->where('dossier_values.value_num', ['>=' => '>=', '<=' => '<=', '=' => '=', ':' => '='][$op], (float) $operand)
                        : $sub->whereIn('dossier_values.id', []),
                    default => $sub->whereIn('dossier_values.id', []),
                };
            });
        }
    }

    /** The narrowest level this viewer may see on anyone's dossier (the owner level only for whoever edits any). */
    private function rankFor(User $actor): int
    {
        return FieldGate::rankFor($actor, new User());
    }

    /** @return list<string> the levels a viewer of this rank may see */
    private function levelsFor(int $rank): array
    {
        return array_values(array_filter(FieldGate::LEVELS, fn (string $level) => FieldGate::allows($level, $rank)));
    }
}
