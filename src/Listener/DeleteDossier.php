<?php

namespace ErnestDefoe\Dossier\Listener;

use ErnestDefoe\Dossier\Forget;
use Flarum\User\Event\Deleting;

/** A deleted member's dossier goes with them. */
class DeleteDossier
{
    public function __construct(protected Forget $forget)
    {
    }

    public function handle(Deleting $event): void
    {
        $this->forget->member($event->user);
    }
}
