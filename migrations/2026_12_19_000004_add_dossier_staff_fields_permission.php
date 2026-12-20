<?php

use Flarum\Database\Migration;
use Flarum\Group\Group;

/* Who counts as staff for a custom field shown only to staff. */
return Migration::addPermissions([
    'ernestdefoe-dossier.seeStaffFields' => Group::MODERATOR_ID,
]);
