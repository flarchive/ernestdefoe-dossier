<?php

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

/*
 * The admin's custom profile fields: a key, a type and its settings (config
 * JSON: options, limits, pattern), who sees and edits it, and where it shows.
 */
return Migration::createTable('dossier_fields', function (Blueprint $table) {
    $table->increments('id');
    $table->string('key', 40)->unique();
    $table->string('type', 20);
    $table->string('name', 80);
    $table->string('help', 255)->nullable();
    $table->string('icon', 60)->nullable();
    $table->text('config')->nullable();
    $table->string('visibility', 10)->default('everyone');
    $table->boolean('member_may_narrow')->default(false);
    $table->string('edit_by', 10)->default('owner');
    $table->text('group_ids')->nullable();
    $table->string('required', 10)->default('none');
    $table->unsignedSmallInteger('position')->default(0);
    $table->dateTime('created_at')->nullable();
    $table->dateTime('updated_at')->nullable();
});
