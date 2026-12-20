<?php

namespace ErnestDefoe\Dossier\Gdpr;

use ErnestDefoe\Dossier\Dossier;
use ErnestDefoe\Dossier\Entry;
use ErnestDefoe\Dossier\Fields\Value;
use ErnestDefoe\Dossier\Forget;
use ErnestDefoe\Dossier\Storage\Images;
use Flarum\Gdpr\Data\Type;

/**
 * A member's dossier in a flarum/gdpr data export, and gone when they are
 * erased or anonymised (a profile is about its owner: nothing is worth keeping
 * under no name). Registered only while flarum/gdpr is enabled.
 *
 * flarum/gdpr builds each Type with `new` and fixed arguments, so Dossier's
 * services are built here from the filesystem factory the Type is given.
 */
class DossierData extends Type
{
    public static function dataType(): string
    {
        return 'Dossier';
    }

    public static function exportDescription(): string
    {
        return self::staticTranslator()->trans('ernestdefoe-dossier.lib.gdpr.export');
    }

    public static function anonymizeDescription(): string
    {
        return self::staticTranslator()->trans('ernestdefoe-dossier.lib.gdpr.erase');
    }

    public static function deleteDescription(): string
    {
        return self::staticTranslator()->trans('ernestdefoe-dossier.lib.gdpr.erase');
    }

    /** Three or four queries, however much the dossier holds; the pictures come from Dossier's disk. */
    public function export(): ?array
    {
        $dossier = Dossier::query()->find($this->user->id);
        $entries = Entry::query()
            ->leftJoin('dossier_skills', 'dossier_skills.id', '=', 'dossier_entries.skill_id')
            ->where('dossier_entries.user_id', $this->user->id)
            ->orderBy('dossier_entries.section')
            ->orderBy('dossier_entries.position')
            ->orderBy('dossier_entries.id')
            ->get(['dossier_entries.*', 'dossier_skills.name as skill_name']);
        $fields = $this->fields();

        if (! $dossier && $entries->isEmpty() && ! $fields) {
            return null;
        }

        [$list, $files] = $this->entries($entries);

        return [
            ['dossier/profile.json' => $this->encodeForExport(['profile' => $dossier ? $this->profile($dossier) : null, 'entries' => $list, 'fields' => $fields])],
            ...$files,
        ];
    }

    /** @return array<string, mixed> */
    private function profile(Dossier $dossier): array
    {
        return [
            'headline' => $dossier->headline,
            'role' => $dossier->role,
            'bio' => $dossier->bio,
            'specializations' => $dossier->specializations ?? [],
            'interests' => $dossier->interests ?? [],
            'open_to' => $dossier->open_to ?? [],
            'visibility' => $dossier->visibilities(),
            'pinned_builds' => $dossier->pinned_builds ?? [],
            'hidden_certificates' => $dossier->hidden_certificates ?? [],
            'updated_at' => $dossier->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Every entry, with its skill's name and, for a certificate, its picture as a file of the export.
     *
     * @param iterable<Entry> $entries
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, string>>}
     */
    private function entries(iterable $entries): array
    {
        $images = new Images($this->factory);
        $files = [];
        $list = [];

        foreach ($entries as $entry) {
            $picture = null;
            $bytes = $images->contents($entry->image);

            if ($bytes !== null) {
                $picture = "dossier/certificates/{$entry->id}.webp";
                $files[] = [$picture => $bytes];
            }

            $list[] = array_filter([
                'section' => $entry->section,
                'skill' => $entry->getAttribute('skill_name'),
                'picture' => $picture,
            ]) + $entry->data + ['created_at' => $entry->created_at?->toIso8601String(), 'updated_at' => $entry->updated_at?->toIso8601String()];
        }

        return [$list, $files];
    }

    /**
     * Custom field answers by field name, ticked options as their labels: one query, two with multi-selects.
     *
     * @return list<array<string, mixed>>
     */
    private function fields(): array
    {
        $answers = Value::query()
            ->join('dossier_fields', 'dossier_fields.id', '=', 'dossier_values.field_id')
            ->where('dossier_values.user_id', $this->user->id)
            ->orderBy('dossier_fields.position')
            ->get(['dossier_values.*', 'dossier_fields.name as field_name', 'dossier_fields.type as field_type', 'dossier_fields.config as field_config']);
        $ticked = [];

        foreach ($answers->isEmpty() ? [] : $this->user->getConnection()->table(Value::CHOICES)->whereIn('value_id', $answers->pluck('id')->all())->orderBy('position')->get() as $row) {
            $ticked[(int) $row->value_id][] = (string) $row->option_key;
        }

        return $answers->map(function (Value $answer) use ($ticked) {
            $labels = array_column(json_decode((string) $answer->getAttribute('field_config'), true)['options'] ?? [], 'label', 'key');

            return [
                'field' => $answer->getAttribute('field_name'),
                'answer' => match ($answer->getAttribute('field_type')) {
                    'multi' => array_map(fn ($k) => $labels[$k] ?? $k, $ticked[$answer->id] ?? []),
                    'dropdown' => $labels[$answer->value_text] ?? $answer->value_text,
                    default => $answer->value_text ?? $answer->value_long ?? $answer->value_date?->toDateString() ?? $answer->value_num,
                },
                'visibility' => $answer->visibility,
            ];
        })->values()->all();
    }

    public function anonymize(): void
    {
        $this->delete();
    }

    public function delete(): void
    {
        (new Forget(new Images($this->factory)))->member($this->user);
    }
}
