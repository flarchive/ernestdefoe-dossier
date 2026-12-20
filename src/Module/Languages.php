<?php

namespace ErnestDefoe\Dossier\Module;

use ErnestDefoe\Dossier\Entry;

/** Languages with a CEFR level. */
final class Languages extends BaseModule
{
    public function key(): string
    {
        return 'languages';
    }

    /** @return list<array<string, mixed>> */
    public function present(Context $context): array
    {
        return $context->entries('languages')->map(fn (Entry $e) => ['id' => $e->id] + $e->data)->values()->all();
    }
}
