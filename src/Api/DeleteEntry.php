<?php

namespace ErnestDefoe\Dossier\Api;

use ErnestDefoe\Dossier\Entry;
use ErnestDefoe\Dossier\Event\Saved;
use ErnestDefoe\Dossier\Presenter;
use ErnestDefoe\Dossier\Reach;
use ErnestDefoe\Dossier\Skill;
use ErnestDefoe\Dossier\Storage\Images;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** DELETE /api/dossiers/{id}/entries/{entry}. */
class DeleteEntry extends Controller
{
    public function __construct(Presenter $presenter, protected Images $images, protected Dispatcher $events, protected Reach $reach)
    {
        parent::__construct($presenter);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        [$actor, $owner] = $this->editable($request);

        /** @var Entry $entry */
        $entry = Entry::query()->where('user_id', $owner->id)->findOrFail($this->param($request, 'entry'));
        $this->images->delete($entry->image);
        $entry->delete();
        Skill::pruneUnused($entry->skill_id);
        $this->reach->refresh($owner);
        $this->events->dispatch(new Saved($owner, $actor));

        return $this->respond($owner, $actor);
    }
}
