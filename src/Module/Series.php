<?php

namespace ErnestDefoe\Dossier\Module;

use ErnestDefoe\Dossier\WrittenSeries;

/** The series a writer published, from Anthology (null without it). */
final class Series extends BaseModule
{
    public function __construct(private readonly WrittenSeries $series)
    {
    }

    public function key(): string
    {
        return 'series';
    }

    public function present(Context $context): mixed
    {
        return $this->series->forMember($context->owner, $context->actor);
    }
}
