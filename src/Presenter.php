<?php

namespace ErnestDefoe\Dossier;

use ErnestDefoe\Dossier\Module\Context;
use Flarum\User\User;

/**
 * A dossier as one viewer may see it, module by module.
 *
 * 🚨 A module the viewer may not see, or that the layout hides, is left out of
 * the answer entirely (null), never sent and hidden in the browser, and so is
 * a link narrower than the viewer. The section settings themselves only go to
 * whoever can edit the dossier.
 *
 * A fixed number of queries whatever the dossier holds: the dossier row, its
 * entries, the skills they name (with their categories, one join), the
 * member's projects when Projects is enabled, their series when Anthology is,
 * their certificates and earned skills (three) when Syllabus is, and their
 * finished builds, own and team, pins first (three) when Garage is. Each of
 * those is a class bound only while its extension is enabled (extend.php).
 */
class Presenter
{
    public function __construct(protected Modules $modules, protected Layout $layout, protected Earned $earned)
    {
    }

    /** @return array<string, mixed> */
    public function present(User $owner, User $actor): array
    {
        $context = new Context($owner, $actor, $this->layout, $this->earned);
        $out = ['userId' => (string) $owner->id, 'canEdit' => $context->canEdit];

        foreach ($this->modules->all() as $module) {
            $out[$module->field()] = $context->sees($module->key()) ? $module->present($context) : null;
        }

        // The member's own order of the main column, only while the admin lets members reorder.
        if ($this->layout->zones()['memberReorder'] && $context->dossier->layout) {
            $out['order'] = array_values(array_intersect($context->dossier->layout, $this->layout->mainIds()));
        }

        if ($context->canEdit) {
            $out['visibility'] = $context->dossier->visibilities();

            foreach ($this->modules->all() as $module) {
                $out += $module->forEditor($context);
            }
        }

        return $out;
    }
}
