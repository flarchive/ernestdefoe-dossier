<?php

namespace ErnestDefoe\Dossier\Api;

use ErnestDefoe\Dossier\Entry;
use ErnestDefoe\Dossier\Input;
use ErnestDefoe\Dossier\Presenter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** POST /api/dossiers/{id}/order: {section, ids} puts a section's entries in that order. */
class OrderEntries extends Controller
{
    public function __construct(Presenter $presenter, protected Input $input)
    {
        parent::__construct($presenter);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        [$actor, $owner] = $this->editable($request);
        $body = $this->body($request);
        $section = $body['section'] ?? null;

        if (! in_array($section, Entry::SECTIONS, true) || ! is_array($body['ids'] ?? null)) {
            $this->input->fail('section', 'invalid_section');
        }

        $ids = array_slice(array_values(array_unique(array_map('intval', $body['ids']))), 0, Entry::LIMITS[$section]);
        $mine = Entry::query()->where('user_id', $owner->id)->where('section', $section)->whereIn('id', $ids)->pluck('position', 'id');
        $moved = [];

        foreach ($ids as $position => $id) {
            if ($mine->has($id) && (int) $mine->get($id) !== $position) {
                $moved[$id] = $position;
            }
        }

        // One statement for the whole section: every moved entry takes its new place at once.
        // Ids and positions are integers from the lists above, so they go into the CASE as numbers.
        if ($moved) {
            $query = Entry::query()->where('user_id', $owner->id)->whereIn('id', array_keys($moved));
            $when = implode(' ', array_map(fn (int $id, int $position) => "WHEN $id THEN $position", array_keys($moved), $moved));
            $query->update(['position' => $query->getQuery()->raw('CASE '.$query->getQuery()->getGrammar()->wrap('id')." $when END")]);
        }

        return $this->respond($owner, $actor);
    }
}
