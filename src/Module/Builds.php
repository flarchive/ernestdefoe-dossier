<?php

namespace ErnestDefoe\Dossier\Module;

use ErnestDefoe\Dossier\FinishedBuilds;
use ErnestDefoe\Dossier\Settings;

/**
 * Finished builds from Garage, the member's own and their teams', pins first
 * (null without Garage). Whoever may edit the dossier also gets up to 100
 * builds for the pin window, from the same query.
 */
final class Builds extends BaseModule
{
    public function __construct(private readonly FinishedBuilds $builds, private readonly Settings $settings)
    {
    }

    public function key(): string
    {
        return 'builds';
    }

    /** @return list<array<string, mixed>>|null */
    public function present(Context $context): ?array
    {
        $builds = $this->all($context);

        return $builds === null ? null : array_slice($builds, 0, Settings::BUILDS_SHOWN);
    }

    public function forEditor(Context $context): array
    {
        $builds = $context->sees('builds') ? $this->all($context) : null;

        if ($builds === null) {
            return [];
        }

        return [
            'pinLimit' => $this->settings->pinLimit(),
            'buildChoices' => array_map(fn (array $b) => ['id' => $b['id'], 'title' => $b['title'], 'finishedAt' => $b['finishedAt'], 'pinned' => $b['pinned']], $builds),
        ];
    }

    /** @return list<array<string, mixed>>|null */
    private function all(Context $context): ?array
    {
        return $context->once('builds', function () use ($context) {
            $pins = array_slice($context->dossier->pinned_builds ?? [], 0, $this->settings->pinLimit());

            return $this->builds->forMember($context->owner, $context->actor, $pins, $context->canEdit ? 100 : Settings::BUILDS_SHOWN);
        });
    }
}
