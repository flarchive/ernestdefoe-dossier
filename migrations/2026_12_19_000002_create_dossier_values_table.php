<?php

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

/*
 * A member's answer to a custom field, typed: short text and option keys in
 * value_text, long text in value_long, numbers and checkboxes in value_num,
 * dates in value_date. visibility is the member's own narrower choice, if the
 * field lets them make one.
 */
return Migration::createTable('dossier_values', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('field_id');
    $table->unsignedInteger('user_id');
    $table->string('value_text', 255)->nullable();
    $table->text('value_long')->nullable();
    $table->decimal('value_num', 20, 4)->nullable();
    $table->date('value_date')->nullable();
    $table->string('visibility', 10)->nullable();
    $table->dateTime('updated_at')->nullable();
    $table->unique(['field_id', 'user_id']);
    $table->index(['field_id', 'value_text']);
    $table->index(['field_id', 'value_num']);
    $table->index('user_id');
    $table->foreign('field_id')->references('id')->on('dossier_fields')->cascadeOnDelete();
    $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
});
