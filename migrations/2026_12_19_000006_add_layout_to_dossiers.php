<?php

use Flarum\Database\Migration;

/* The member's own order of their dossier's main column, when the admin lets members reorder (a JSON list). */
return Migration::addColumns('dossiers', [
    'layout' => ['text', 'nullable' => true],
]);
