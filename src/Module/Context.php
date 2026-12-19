<?php

namespace ErnestDefoe\Dossier\Module;

use ErnestDefoe\Dossier\Dossier;
use ErnestDefoe\Dossier\Earned;
use ErnestDefoe\Dossier\Entry;
use ErnestDefoe\Dossier\Layout;
use ErnestDefoe\Dossier\Visibility;
use Flarum\User\User;
use Illuminate\Support\Collection;

/**
 * One reading of one dossier by one viewer, shared by every module so the
 * whole dossier still costs a fixed number of queries: the dossier row, then
 * (once, when a module first asks) the entries of every section the viewer
 * may see, and the member's Syllabus record.
 */
final class Context
{
    public readonly bool $canEdit;

    public readonly Dossier $dossier;

    /** @var array<string, Collection<int, Entry>>|null */
    private ?array $entries = null;

    /** @var array<string, mixed> */
    private array $memo = [];

    public function __construct(public readonly User $owner, public readonly User $actor, private readonly Layout $layout, private readonly Earned $earned)
    {
        $this->canEdit = Visibility::canEdit($actor, $owner);
        $this->dossier = Dossier::query()->find($owner->id) ?? new Dossier();
    }

    /**
     * Whether the layout shows this module and the member's choice lets the viewer see it. The custom
     * fields count as shown while any of them has a place of its own, even with "fields" hidden.
     */
    public function sees(string $module): bool
    {
        $shown = $this->layout->shown($module) || ($module === 'fields' && $this->layout->placedFields());

        return $shown && Visibility::allows($this->dossier->visibilityOf($module), $this->actor, $this->owner);
    }

    /**
     * A list section's entries in the member's order; null when the viewer may not see the section.
     *
     * @return Collection<int, Entry>|null
     */
    public function entries(string $section): ?Collection
    {
        if (! $this->sees($section)) {
            return null;
        }

        $this->entries ??= Entry::query()
            ->where('user_id', $this->owner->id)
            ->whereIn('section', array_values(array_filter(Entry::SECTIONS, fn (string $s) => $this->sees($s))) ?: ['-'])
            ->orderBy('section')
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->groupBy('section')
            ->all();

        return $this->entries[$section] ?? new Collection();
    }

    /**
     * The member's Syllabus certificates and skills as this viewer may see them, or
     * null without Syllabus or when the certificates are not shown to them.
     *
     * @return array{certificates: list<array<string, mixed>>, skills: list<array<string, mixed>>}|null
     */
    public function earned(): ?array
    {
        return $this->once('earned', fn () => $this->sees('certificates') ? $this->earned->forMember($this->owner, $this->actor) : null);
    }

    /** @return list<string> the codes of the Syllabus certificates the member hid */
    public function hiddenCertificates(): array
    {
        return $this->dossier->hidden_certificates ?? [];
    }

    /**
     * A value worked out once per reading, for modules that share it.
     *
     * @template T
     * @param callable(): T $make
     * @return T
     */
    public function once(string $key, callable $make): mixed
    {
        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = $make();
        }

        return $this->memo[$key];
    }
}
