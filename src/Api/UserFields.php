<?php

namespace ErnestDefoe\Dossier\Api;

use ErnestDefoe\Dossier\Fields\Field;
use ErnestDefoe\Dossier\Fields\FieldGate;
use ErnestDefoe\Dossier\Fields\FieldTypes;
use ErnestDefoe\Dossier\Fields\FieldValues;
use ErnestDefoe\Dossier\Fields\SignupFields;
use ErnestDefoe\Dossier\Fields\Value;
use ErnestDefoe\Dossier\Layout;
use ErnestDefoe\Dossier\Visibility;
use Flarum\Api\Context;
use Flarum\Api\Resource\UserResource;
use Flarum\Api\Schema;
use Flarum\User\User;

/**
 * What Dossier adds to a user in the API:
 *
 * - hasDossier: whether this viewer would find anything on the dossier (a column, no query); on a profile only.
 * - dossierCard: the card's fields (at most 4), on a profile only; two queries, and only when the admin put fields on the card.
 * - dossierPost: the post header's fields (at most 2), on users who come with posts. The answers are
 *   eager-loaded for every author of the page at once (extend.php), so a page of 20 posts by 20 people
 *   costs one query, the same as one post.
 * - dossierFields: written once, at sign-up: the answers to the fields the sign-up form asks for.
 *
 * Every answer is gated for this viewer here, on the server.
 */
class UserFields
{
    public function __construct(
        protected Layout $layout,
        protected FieldValues $values,
        protected FieldTypes $types,
        protected SignupFields $signup,
    ) {
    }

    public function __invoke(): array
    {
        return [
            Schema\Boolean::make('hasDossier')
                ->visible(fn (User $user, Context $context) => $context->showing(UserResource::class))
                ->get(function (User $user, Context $context) {
                    $actor = $context->getActor();
                    $reach = (int) $user->getAttribute('dossier_reach');

                    return $reach > 0 && Visibility::canView($actor, $user) && $reach >= Visibility::rankFor($actor, $user);
                }),

            Schema\Arr::make('dossierCard')
                ->visible(fn (User $user, Context $context) => $context->showing(UserResource::class) && $this->layout->cardFields() && Visibility::canView($context->getActor(), $user))
                ->get(function (User $user, Context $context) {
                    ['values' => $values, 'choices' => $choices] = $this->values->of($user);

                    return $this->shown($this->layout->cardFields(), $user, $context->getActor(), fn (Field $f) => $values->get($f->id), $choices);
                }),

            Schema\Arr::make('dossierPost')
                ->visible(fn (User $user, Context $context) => $user->relationLoaded('dossierPostValues') && Visibility::canView($context->getActor(), $user))
                ->get(function (User $user, Context $context) {
                    $values = $user->getRelation('dossierPostValues')->keyBy('field_id');

                    return $this->shown($this->layout->postFields(), $user, $context->getActor(), fn (Field $f) => $values->get($f->id), []);
                }),

            Schema\Arr::make('dossierFields')
                ->visible(false)
                ->writableOnCreate()
                // Checked before the account exists (a wrong answer refuses the sign-up), stored once it does.
                ->set(function (User $user, mixed $answers) {
                    $batch = $this->signup->check($user, is_array($answers) ? $answers : []);
                    $user->afterSave(fn (User $saved) => $this->signup->store($saved, $batch));
                }),
        ];
    }

    /**
     * The answers in the given fields this viewer may see, shaped for display.
     *
     * @param list<Field> $fields
     * @param callable(Field): ?Value $valueOf
     * @param array<int, list<string>> $choices
     * @return list<array<string, mixed>>
     */
    private function shown(array $fields, User $owner, User $actor, callable $valueOf, array $choices): array
    {
        $rank = FieldGate::rankFor($actor, $owner);
        $groups = $owner->relationLoaded('groups') ? $owner->groups->pluck('id')->map(fn ($id) => (int) $id)->all() : null;
        $out = [];

        foreach ($fields as $field) {
            $value = $valueOf($field);

            // A group-limited field shows only when the member's groups came with them (no query per author).
            if (! $value || ($field->group_ids && ($groups === null || ! $field->appliesTo($groups))) || ! FieldGate::allows(FieldGate::levelOf($field, $value), $rank)) {
                continue;
            }

            $shown = $this->types->present($field, $value, $choices[$value->id] ?? []);
            if ($shown !== null) {
                $out[] = ['key' => $field->key, 'type' => $field->type, 'name' => $field->name, 'icon' => $field->icon, 'display' => $shown['display']];
            }
        }

        return $out;
    }
}
