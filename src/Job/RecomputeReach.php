<?php

namespace ErnestDefoe\Dossier\Job;

use ErnestDefoe\Dossier\Dossier;
use ErnestDefoe\Dossier\Entry;
use ErnestDefoe\Dossier\Fields\Value;
use ErnestDefoe\Dossier\Reach;
use Flarum\Queue\AbstractJob;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Works out again, for every member with anything on their dossier, whether a viewer would find
 * something there (users.dossier_reach): after an admin changes who sees a field, deletes one, or
 * hides or places modules. Queued, and in chunks of 200 members.
 */
class RecomputeReach extends AbstractJob
{
    public function handle(Reach $reach): void
    {
        User::query()
            ->where(fn (Builder $q) => $q
                ->where('dossier_reach', '>', 0)
                ->orWhereIn('id', Dossier::query()->select('user_id'))
                ->orWhereIn('id', Entry::query()->select('user_id'))
                ->orWhereIn('id', Value::query()->select('user_id')))
            ->chunkById(200, function ($users) use ($reach) {
                foreach ($users as $user) {
                    $reach->refresh($user);
                }
            });
    }
}
