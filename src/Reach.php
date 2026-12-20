<?php

namespace ErnestDefoe\Dossier;

use ErnestDefoe\Dossier\Fields\FieldGate;
use ErnestDefoe\Dossier\Fields\Fields;
use ErnestDefoe\Dossier\Fields\Value;
use Flarum\User\User;

/**
 * Keeps users.dossier_reach up to date: the widest visibility of anything
 * filled in and shown (custom field answers included; a module the layout
 * hides doesn't count), so a profile can tell whether a viewer would find
 * anything on the dossier without reading it.
 */
class Reach
{
    public function __construct(protected Fields $fields, protected Layout $layout)
    {
    }

    public function refresh(User $owner): int
    {
        $dossier = Dossier::query()->find($owner->id);
        $visibility = $dossier ? $dossier->visibilities() : array_fill_keys(Visibility::SECTIONS, Visibility::EVERYONE);
        $ranks = [];

        $shown = fn (string $module) => $this->layout->shown($module);

        if ($shown('about') && $dossier && ($dossier->headline || $dossier->role || $dossier->bio || $dossier->specializations || $dossier->interests)) {
            $ranks[] = Visibility::RANK[$visibility['about']];
        }

        if ($shown('open_to') && $dossier && $dossier->open_to) {
            $ranks[] = Visibility::RANK[$visibility['open_to']];
        }

        foreach (Entry::query()->where('user_id', $owner->id)->whereIn('section', array_values(array_filter(Entry::SECTIONS, $shown)) ?: ['-'])->get(['section', 'data']) as $entry) {
            $ranks[] = Visibility::RANK[$entry->section === 'links'
                ? Visibility::narrower($visibility['links'], Visibility::normalize($entry->data['visibility'] ?? null))
                : $visibility[$entry->section]];
        }

        if ($this->fields->all()->isNotEmpty()) {
            foreach (Value::query()->where('user_id', $owner->id)->get(['field_id', 'visibility']) as $value) {
                $field = $this->fields->all()->firstWhere('id', $value->field_id);
                if ($field && ($shown('fields') || in_array($field->key, $this->layout->placedFields(), true))) {
                    $ranks[] = FieldGate::reach(FieldGate::levelOf($field, $value));
                }
            }
        }

        $reach = $ranks ? max($ranks) : 0;

        if ((int) $owner->getAttribute('dossier_reach') !== $reach) {
            User::query()->where('id', $owner->id)->update(['dossier_reach' => $reach]);
            $owner->setRawAttributes(['dossier_reach' => $reach] + $owner->getAttributes(), true);
        }

        return $reach;
    }
}
