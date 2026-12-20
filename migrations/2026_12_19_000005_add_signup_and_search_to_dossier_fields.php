<?php

use Flarum\Database\Migration;

/* Whether a custom field is asked for on the sign-up form, and whether members can be found by it. */
return Migration::addColumns('dossier_fields', [
    'on_signup' => ['boolean', 'default' => false],
    'searchable' => ['boolean', 'default' => false],
]);
