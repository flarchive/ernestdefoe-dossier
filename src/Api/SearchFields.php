<?php

namespace ErnestDefoe\Dossier\Api;

use ErnestDefoe\Dossier\Fields\Field;
use ErnestDefoe\Dossier\Fields\FieldGate;
use ErnestDefoe\Dossier\Fields\Fields;
use Flarum\Api\Context;
use Flarum\Api\Schema;
use Flarum\User\User;

/**
 * For fof/user-directory's filter bar (bound only while it is enabled): the custom fields this viewer may
 * find members by, with their options. From the cache: no query. The filter itself is checked again on
 * the server ({@see \ErnestDefoe\Dossier\Search\FieldFilter}).
 */
class SearchFields
{
    public function __construct(protected Fields $fields)
    {
    }

    public function __invoke(): array
    {
        return [
            Schema\Arr::make('dossierSearchFields')
                ->visible(fn ($forum, Context $context) => $context->getActor()->hasPermission('ernestdefoe-dossier.view'))
                ->get(function ($forum, Context $context) {
                    $rank = FieldGate::rankFor($context->getActor(), new User());

                    return $this->fields->all()
                        ->filter(fn (Field $f) => $f->searchable && in_array($f->type, Field::SEARCHABLE, true) && FieldGate::allows($f->visibility, $rank))
                        ->map(fn (Field $f) => [
                            'key' => $f->key,
                            'type' => $f->type,
                            'name' => $f->name,
                            'options' => $f->settings()['options'] ?? [],
                            'min' => $f->settings()['min'] ?? null,
                            'max' => $f->settings()['max'] ?? null,
                            'label' => $f->settings()['label'] ?? null,
                        ])
                        ->values()
                        ->all();
                }),
        ];
    }
}
