<?php

namespace ErnestDefoe\Dossier\Module;

use ErnestDefoe\Dossier\PublishedProjects;

/** The member's projects, from ernestdefoe/projects (null without it). */
final class Projects extends BaseModule
{
    public function __construct(private readonly PublishedProjects $projects)
    {
    }

    public function key(): string
    {
        return 'projects';
    }

    public function present(Context $context): mixed
    {
        return $this->projects->forMember($context->owner, $context->actor);
    }
}
