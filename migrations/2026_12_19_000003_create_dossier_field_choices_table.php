<?php

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

/* The options a member ticked in a multi-select field, one row each, in their order. */
return Migration::createTable('dossier_field_choices', function (Blueprint $table) {
    $table->unsignedInteger('value_id');
    $table->string('option_key', 64);
    $table->unsignedSmallInteger('position')->default(0);
    $table->primary(['value_id', 'option_key']);
    $table->index('option_key');
    $table->foreign('value_id')->references('id')->on('dossier_values')->cascadeOnDelete();
});
