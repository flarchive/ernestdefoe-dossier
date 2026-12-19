<?php

namespace ErnestDefoe\Dossier\Module;

use ErnestDefoe\Dossier\Entry;
use ErnestDefoe\Dossier\Storage\Images;
use ErnestDefoe\Dossier\Url;

/**
 * The member's own certificates, in their order, then their Syllabus ones,
 * newest first. Syllabus certificates are read-only here; one the member hid
 * is left out, except for whoever edits the dossier, who sees it marked
 * hidden so they can show it again.
 */
final class Certificates extends BaseModule
{
    public function __construct(private readonly Images $images)
    {
    }

    public function key(): string
    {
        return 'certificates';
    }

    /** @return list<array<string, mixed>> */
    public function present(Context $context): array
    {
        $own = $context->entries('certificates')->map(fn (Entry $e) => ['id' => $e->id, 'issued' => Months::day($e->data['issued'] ?? null)] + $e->data + [
            'url' => Url::safe($e->data['url'] ?? null),
            'image' => $this->images->url($e->image),
            'thumb' => $this->images->url($e->image, true),
        ])->values()->all();

        $hidden = $context->hiddenCertificates();
        $courses = [];

        foreach ($context->earned()['certificates'] ?? [] as $certificate) {
            $isHidden = in_array($certificate['code'], $hidden, true);
            if ($isHidden && ! $context->canEdit) {
                continue;
            }

            $courses[] = [
                'id' => 'syllabus-'.$certificate['code'],
                'syllabus' => true,
                'code' => $certificate['code'],
                'title' => $certificate['courseTitle'],
                'issuer' => $certificate['issuer'] ?: null,
                // The day it was issued: shown as its month, in the forum's calendar.
                'issued' => substr((string) $certificate['issuedAt'], 0, 10),
                'url' => Url::safe($certificate['verifyUrl'] ?? null),
                'image' => null,
                'thumb' => null,
            ] + ($context->canEdit ? ['hidden' => $isHidden] : []);
        }

        return [...$own, ...$courses];
    }
}
