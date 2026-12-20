<?php

namespace ErnestDefoe\Dossier\Module;

use ErnestDefoe\Dossier\Fields\Field;
use ErnestDefoe\Dossier\Fields\FieldGate;
use ErnestDefoe\Dossier\Fields\Fields;
use ErnestDefoe\Dossier\Fields\FieldTypes;
use ErnestDefoe\Dossier\Fields\FieldValues;
use ErnestDefoe\Dossier\Layout;

/**
 * The admin's custom fields, as one module: every answer the viewer may see,
 * in the admin's order. An answer the viewer may not see is never sent, nor
 * is a field the member doesn't have (limited to groups they aren't in).
 * Two queries for the answers, plus one for the member's groups when some
 * field is limited to groups; the fields themselves come from the cache.
 */
final class CustomFields extends BaseModule
{
    public function __construct(private readonly Fields $fields, private readonly FieldValues $values, private readonly FieldTypes $types, private readonly Layout $layout)
    {
    }

    public function key(): string
    {
        return 'fields';
    }

    /** @return list<array<string, mixed>> */
    public function present(Context $context): array
    {
        $rank = FieldGate::rankFor($context->actor, $context->owner);
        ['values' => $values, 'choices' => $choices] = $this->answers($context);
        $out = [];

        foreach ($this->mine($context) as $field) {
            $value = $values->get($field->id);

            if (! $value || ! FieldGate::allows(FieldGate::levelOf($field, $value), $rank)) {
                continue;
            }

            $shown = $this->types->present($field, $value, $choices[$value->id] ?? []);

            if ($shown !== null) {
                $out[] = ['key' => $field->key, 'type' => $field->type, 'name' => $field->name, 'icon' => $field->icon] + $shown;
            }
        }

        return $out;
    }

    /**
     * For the editor: every field the member has, its settings, the stored
     * answer and whether this editor may change it; and the required ones
     * still empty.
     */
    public function forEditor(Context $context): array
    {
        ['values' => $values, 'choices' => $choices] = $this->answers($context);
        $editor = [];
        $missing = [];

        foreach ($this->mine($context) as $field) {
            $value = $values->get($field->id);
            $shown = $value ? $this->types->present($field, $value, $choices[$value->id] ?? []) : null;
            $c = $field->settings();

            $editor[] = [
                'key' => $field->key,
                'type' => $field->type,
                'name' => $field->name,
                'help' => $field->help,
                'icon' => $field->icon,
                // The pattern goes too, so the browser can say early what the server will refuse.
                'config' => $c,
                'visibility' => FieldGate::normalize($field->visibility),
                'memberMayNarrow' => $field->member_may_narrow,
                'ownLevel' => $value?->visibility,
                'required' => $field->required,
                'canEdit' => FieldGate::canEdit($field, $context->actor, $context->owner),
                'value' => $shown['value'] ?? null,
            ];

            if ($field->required !== 'none' && $field->edit_by === 'owner' && $shown === null) {
                $missing[] = $field->key;
            }
        }

        return ['customFields' => $editor, 'missingFields' => $missing];
    }

    /**
     * The fields this member has. With the Profile module hidden, only those the layout places
     * elsewhere: the rest show nowhere, so they aren't sent either.
     *
     * @return list<Field>
     */
    private function mine(Context $context): array
    {
        $groups = $context->once('groups', fn () => $this->values->groupsOf($context->owner));
        $placed = $this->layout->shown('fields') ? null : $this->layout->placedFields();

        return $this->fields->all()
            ->filter(fn (Field $f) => $f->appliesTo($groups) && ($placed === null || in_array($f->key, $placed, true)))
            ->values()
            ->all();
    }

    /** @return array{values: \Illuminate\Support\Collection<int, \ErnestDefoe\Dossier\Fields\Value>, choices: array<int, list<string>>} */
    private function answers(Context $context): array
    {
        return $context->once('fieldValues', fn () => $this->values->of($context->owner));
    }
}
