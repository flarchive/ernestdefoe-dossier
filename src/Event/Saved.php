<?php

namespace ErnestDefoe\Dossier\Event;

use Flarum\User\User;

/**
 * A member's dossier changed: About, open-to, visibility, or an entry added,
 * edited or removed. Dispatched once per save, after it is stored.
 *
 * Public API for other extensions (Onramp's "Fill in your dossier" step):
 * read what is filled in with {@see \ErnestDefoe\Dossier\Sections}.
 */
final class Saved
{
    public function __construct(public readonly User $owner, public readonly User $actor)
    {
    }
}
