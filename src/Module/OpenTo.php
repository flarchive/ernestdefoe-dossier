<?php

namespace ErnestDefoe\Dossier\Module;

use ErnestDefoe\Dossier\Settings;

/** The admin's "Open to" chips the member picked; a chip the admin no longer offers is dropped. */
final class OpenTo extends BaseModule
{
    public function __construct(private readonly Settings $settings)
    {
    }

    public function key(): string
    {
        return 'open_to';
    }

    public function field(): string
    {
        return 'openTo';
    }

    /** @return list<array{id: string, label: string}> */
    public function present(Context $context): array
    {
        $names = array_column($this->settings->openTo(), 'label', 'id');

        return array_values(array_map(
            fn ($id) => ['id' => $id, 'label' => $names[$id]],
            array_filter($context->dossier->open_to ?? [], fn ($id) => isset($names[$id]))
        ));
    }
}
