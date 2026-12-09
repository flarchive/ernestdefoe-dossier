<?php

namespace ErnestDefoe\Dossier;

use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;

/**
 * Which of a dossier's sections the member filled in themselves: the
 * supported way for another extension to ask, instead of reading Dossier's
 * tables. A section counts once anything is in it, whatever its visibility.
 * Projects, series and builds come from other extensions and never count.
 *
 * Public API, stable from Dossier 1.7: new parameters only ever arrive optional.
 */
final class Sections
{
    /** The sections a member fills in themselves, in the order they are shown. */
    public const OWN = ['about', 'timeline', 'skills', 'languages', 'certificates', 'links', 'open_to'];

    public function __construct(private readonly ConnectionInterface $db)
    {
    }

    /**
     * Two queries.
     *
     * @return list<string> filled sections, in {@see OWN} order
     */
    public function filled(User $user): array
    {
        $filled = $this->db->table('dossier_entries')->where('user_id', $user->id)
            ->whereIn('section', Entry::SECTIONS)
            ->distinct()
            ->pluck('section')
            ->all();

        $dossier = Dossier::query()->find($user->id);

        if ($dossier && (trim((string) $dossier->headline) !== '' || trim((string) $dossier->role) !== '' || trim((string) $dossier->bio) !== ''
            || $dossier->specializations || $dossier->interests)) {
            $filled[] = 'about';
        }

        if ($dossier && $dossier->open_to) {
            $filled[] = 'open_to';
        }

        return array_values(array_intersect(self::OWN, $filled));
    }
}
