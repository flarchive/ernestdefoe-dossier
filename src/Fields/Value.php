<?php

namespace ErnestDefoe\Dossier\Fields;

use Flarum\Database\AbstractModel;
use Illuminate\Database\Eloquent\Builder;

/**
 * A member's answer to a custom field.
 *
 * @property int $id
 * @property int $field_id
 * @property int $user_id
 * @property string|null $value_text
 * @property string|null $value_long
 * @property string|null $value_num
 * @property \Carbon\Carbon|null $value_date
 * @property string|null $visibility
 */
class Value extends AbstractModel
{
    public const CHOICES = 'dossier_field_choices';

    protected $table = 'dossier_values';

    public $timestamps = false;

    protected $casts = [
        'field_id' => 'integer',
        'user_id' => 'integer',
        'value_date' => 'date',
    ];

    /**
     * Deletes the answers a query selects and the options ticked in them: two statements (three to
     * read the ids), here as well as by foreign key, which SQLite only enforces when it is switched on.
     *
     * @param Builder<Value> $answers
     */
    public static function purge(Builder $answers): void
    {
        $ids = (clone $answers)->pluck('id')->all();

        if ($ids) {
            $answers->getConnection()->table(self::CHOICES)->whereIn('value_id', $ids)->delete();
            static::query()->whereIn('id', $ids)->delete();
        }
    }
}
