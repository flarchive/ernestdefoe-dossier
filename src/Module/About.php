<?php

namespace ErnestDefoe\Dossier\Module;

/** Headline, role, bio, specializations and interests: null when nothing is filled in. */
final class About extends BaseModule
{
    public function key(): string
    {
        return 'about';
    }

    /** @return array<string, mixed>|null */
    public function present(Context $context): ?array
    {
        $dossier = $context->dossier;
        $about = [
            'headline' => $dossier->headline,
            'role' => $dossier->role,
            'bio' => $dossier->bio,
            'specializations' => $dossier->specializations ?? [],
            'interests' => $dossier->interests ?? [],
        ];

        return array_filter($about) ? $about : null;
    }
}
