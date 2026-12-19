<?php

namespace ErnestDefoe\Dossier\Listener;

use ErnestDefoe\Dossier\Fields\Field;
use ErnestDefoe\Dossier\Fields\Fields;
use ErnestDefoe\Dossier\Fields\FieldValues;
use ErnestDefoe\Dossier\Fields\Value;
use ErnestDefoe\Dossier\Input;
use Flarum\Discussion\Event\Saving as DiscussionSaving;
use Flarum\Foundation\ValidationException;
use Flarum\Post\Event\Saving as PostSaving;

/**
 * A field the admin requires "before posting": a member who hasn't filled it
 * in can't start a discussion or reply until they do. Costs nothing unless
 * such a field exists; then one query (two with group-limited fields).
 * Members who can't have a dossier, and fields only staff fill in, are exempt.
 */
class RequiredFields
{
    public function __construct(protected Fields $fields, protected FieldValues $values, protected Input $input)
    {
    }

    public function handle(PostSaving|DiscussionSaving $event): void
    {
        $model = $event instanceof PostSaving ? $event->post : $event->discussion;

        if ($model->exists || $event->actor->isGuest()) {
            return;
        }

        $required = $this->fields->all()->filter(fn (Field $f) => $f->required === 'posting' && $f->edit_by === 'owner');

        if ($required->isEmpty() || ! $event->actor->hasPermission('ernestdefoe-dossier.have')) {
            return;
        }

        $groups = $this->values->groupsOf($event->actor);
        $required = $required->filter(fn (Field $f) => $f->appliesTo($groups));
        $answered = Value::query()->where('user_id', $event->actor->id)->whereIn('field_id', $required->pluck('id')->all())->pluck('field_id')->all();
        $missing = $required->reject(fn (Field $f) => in_array($f->id, $answered, true));

        if ($missing->isNotEmpty()) {
            throw new ValidationException(['dossier' => $this->input->translate('missing_fields', ['fields' => $missing->pluck('name')->implode(', ')])]);
        }
    }
}
