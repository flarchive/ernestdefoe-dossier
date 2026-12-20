<?php

namespace ErnestDefoe\Dossier\Listener;

use ErnestDefoe\Dossier\Input;
use ErnestDefoe\Dossier\Job\RecomputeReach;
use ErnestDefoe\Dossier\Layout;
use Flarum\Foundation\ValidationException;
use Flarum\Settings\Event\Saved;
use Flarum\Settings\Event\Saving;
use Illuminate\Contracts\Queue\Queue;

/**
 * The layout an admin saves is checked on the server (a card holds at most 4
 * fields, a post header at most 2, and only types that fit there) and stored
 * cleaned, so what is stored is what every reader gets.
 */
class SaveLayout
{
    public function __construct(protected Layout $layout, protected Input $input, protected Queue $queue)
    {
    }

    public function handle(Saving $event): void
    {
        if (! array_key_exists(Layout::KEY, $event->settings) || in_array($event->settings[Layout::KEY], [null, ''], true)) {
            return;
        }

        $problems = $this->layout->problems($event->settings[Layout::KEY]);

        if ($problems) {
            throw new ValidationException([Layout::KEY => $this->input->translate($problems[0][0], $problems[0][1])]);
        }

        $event->settings[Layout::KEY] = json_encode(['v' => 2] + $this->layout->normalize($event->settings[Layout::KEY]));
    }

    /**
     * Once saved: modules hidden or shown, or fields given a place, change whether each dossier has
     * something to show, so that is worked out again (queued).
     */
    public function saved(Saved $event): void
    {
        if (array_key_exists(Layout::KEY, $event->settings)) {
            $this->queue->push(new RecomputeReach());
        }
    }
}
