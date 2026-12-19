<?php

namespace ErnestDefoe\Dossier\Module;

/**
 * One part of a dossier: a built-in section, a section another extension
 * fills, and (from 2.0) a custom profile field. The layout places modules by
 * key; a dossier's answer carries each one's content under its field.
 *
 * Public API, stable from Dossier 2.0: new methods only ever arrive with a
 * default in {@see BaseModule}.
 */
interface Module
{
    /** The module's key: its visibility setting and its place in the layout. */
    public function key(): string;

    /** The key its content goes under in a dossier's answer. */
    public function field(): string;

    /**
     * What this viewer may see. Called only when the module is shown and its
     * visibility lets the viewer in; otherwise the answer carries null.
     */
    public function present(Context $context): mixed;

    /**
     * Extra keys for whoever may edit the dossier, such as what a picker offers.
     *
     * @return array<string, mixed>
     */
    public function forEditor(Context $context): array;
}
