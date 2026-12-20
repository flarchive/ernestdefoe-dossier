<?php

namespace ErnestDefoe\Dossier\Module;

use ErnestDefoe\Dossier\Url;
use ErnestDefoe\Dossier\Visibility;

/** Links, each with its own visibility: the narrower of the link's and the section's wins. */
final class Links extends BaseModule
{
    public function key(): string
    {
        return 'links';
    }

    /** @return list<array<string, mixed>> */
    public function present(Context $context): array
    {
        $sectionLevel = $context->dossier->visibilityOf('links');
        $links = [];

        foreach ($context->entries('links') as $entry) {
            $url = Url::safe($entry->data['url'] ?? null);
            $level = Visibility::normalize($entry->data['visibility'] ?? null);

            if ($url === null || ! Visibility::allows(Visibility::narrower($sectionLevel, $level), $context->actor, $context->owner)) {
                continue;
            }

            $kind = (string) ($entry->data['kind'] ?? 'custom');
            [$icon, $site] = Url::icon($kind, $url);
            $link = ['id' => $entry->id, 'kind' => $kind, 'url' => $url, 'label' => $entry->data['label'] ?? null, 'icon' => $icon, 'site' => $site];

            if ($context->canEdit) {
                $link['visibility'] = $level;
            }

            $links[] = $link;
        }

        return $links;
    }
}
