<?php

namespace ErnestDefoe\Dossier\Module;

use ErnestDefoe\Dossier\Entry;

/** Work and education, drawn to scale on the page. */
final class Timeline extends BaseModule
{
    public function key(): string
    {
        return 'timeline';
    }

    /** @return list<array<string, mixed>> */
    public function present(Context $context): array
    {
        return $context->entries('timeline')->map(function (Entry $entry) {
            $data = ['start' => Months::day($entry->data['start'] ?? null), 'end' => Months::day($entry->data['end'] ?? null)] + $entry->data;

            return ['id' => $entry->id] + $data + ['description' => null];
        })->values()->all();
    }
}
