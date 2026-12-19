<?php

namespace ErnestDefoe\Dossier\Api;

use ErnestDefoe\Dossier\Fields\SignupFields;
use Flarum\Api\Context;
use Flarum\Api\Schema;

/**
 * What the forum's payload carries for Dossier: three booleans for the profile tab and editor (the
 * actor's permissions are already loaded), and the fields the sign-up form asks for (from the cache).
 */
class ForumFields
{
    public function __construct(protected SignupFields $signup)
    {
    }

    public function __invoke(): array
    {
        return [
            Schema\Boolean::make('canViewDossiers')
                ->get(fn ($forum, Context $context) => $context->getActor()->hasPermission('ernestdefoe-dossier.view')),
            Schema\Boolean::make('canHaveDossier')
                ->get(fn ($forum, Context $context) => $context->getActor()->hasPermission('ernestdefoe-dossier.have')),
            Schema\Boolean::make('canEditAnyDossier')
                ->get(fn ($forum, Context $context) => $context->getActor()->hasPermission('ernestdefoe-dossier.editAny')),
            Schema\Arr::make('dossierSignupFields')
                ->visible(fn ($forum, Context $context) => $context->getActor()->isGuest())
                ->get(fn () => $this->signup->forForum()),
        ];
    }
}
