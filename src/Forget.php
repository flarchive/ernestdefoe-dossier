<?php

namespace ErnestDefoe\Dossier;

use ErnestDefoe\Dossier\Fields\Value;
use ErnestDefoe\Dossier\Storage\Images;
use Flarum\User\User;

/**
 * Everything Dossier keeps about a member, gone: their certificate pictures,
 * entries, custom field answers and dossier row, the typed skills nobody else uses, and their name
 * on the typed skills others still use. Run when a member is deleted (here as
 * well as by foreign key, which SQLite only enforces when it is switched on)
 * and when flarum/gdpr erases or anonymises them. Safe to run twice.
 */
class Forget
{
    public function __construct(protected Images $images)
    {
    }

    public function member(User $user): void
    {
        $id = $user->id;

        foreach (Entry::query()->where('user_id', $id)->whereNotNull('image')->pluck('image') as $image) {
            $this->images->delete($image);
        }

        $skills = Entry::query()->where('user_id', $id)->whereNotNull('skill_id')->pluck('skill_id')->all();
        Entry::query()->where('user_id', $id)->delete();
        Dossier::query()->where('user_id', $id)->delete();
        Value::purge(Value::query()->where('user_id', $id));
        Skill::query()->where('created_by', $id)->update(['created_by' => null]);

        foreach ($skills as $skill) {
            Skill::pruneUnused($skill);
        }

        if ((int) $user->getAttribute('dossier_reach') !== 0) {
            User::query()->where('id', $id)->update(['dossier_reach' => 0]);
            $user->setRawAttributes(['dossier_reach' => 0] + $user->getAttributes(), true);
        }
    }
}
