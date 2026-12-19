<?php

namespace ErnestDefoe\Dossier\Module;

/** A module whose content goes under its own key and adds nothing for editors. */
abstract class BaseModule implements Module
{
    public function field(): string
    {
        return $this->key();
    }

    public function forEditor(Context $context): array
    {
        return [];
    }
}
