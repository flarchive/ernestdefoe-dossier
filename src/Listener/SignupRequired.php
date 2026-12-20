<?php

namespace ErnestDefoe\Dossier\Listener;

use ErnestDefoe\Dossier\Fields\SignupFields;
use ErnestDefoe\Dossier\Input;
use Flarum\Foundation\ValidationException;
use Flarum\User\Event\Saving;

/**
 * A required field the sign-up form asks for must be answered to sign up, by
 * the form or by any other client of the API. An admin creating an account is
 * exempt. Costs no query: the fields come from the cache.
 */
class SignupRequired
{
    public function __construct(protected SignupFields $signup, protected Input $input)
    {
    }

    public function handle(Saving $event): void
    {
        if ($event->user->exists || $event->actor->isAdmin()) {
            return;
        }

        $answers = (array) ($event->data['attributes']['dossierFields'] ?? []);
        $missing = $this->signup->missing($answers);

        if ($missing) {
            throw new ValidationException(['dossierFields.'.$missing[0]->key => $this->input->translate('required_field', ['name' => $missing[0]->name])]);
        }
    }
}
