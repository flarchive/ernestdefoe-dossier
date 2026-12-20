<?php

namespace ErnestDefoe\Dossier;

use ErnestDefoe\Dossier\Fields\Fields;
use ErnestDefoe\Dossier\Module\About;
use ErnestDefoe\Dossier\Module\Builds;
use ErnestDefoe\Dossier\Module\Certificates;
use ErnestDefoe\Dossier\Module\CustomFields;
use ErnestDefoe\Dossier\Module\Languages;
use ErnestDefoe\Dossier\Module\Links;
use ErnestDefoe\Dossier\Module\Module;
use ErnestDefoe\Dossier\Module\OpenTo;
use ErnestDefoe\Dossier\Module\Projects;
use ErnestDefoe\Dossier\Module\Series;
use ErnestDefoe\Dossier\Module\Skills;
use ErnestDefoe\Dossier\Module\Timeline;

/**
 * Every module a dossier is made of, in the order their content appears in a
 * dossier's answer. (The order on the page is the layout's.).
 */
class Modules
{
    /** @var list<Module> */
    private array $modules;

    public function __construct(About $about, Timeline $timeline, Skills $skills, Languages $languages, Certificates $certificates, Links $links, OpenTo $openTo, Projects $projects, Series $series, Builds $builds, CustomFields $custom, Fields $fields)
    {
        $this->modules = [$about, $timeline, $skills, $languages, $certificates, $links, $openTo, $projects, $series, $builds];

        if ($fields->all()->isNotEmpty()) {
            $this->modules[] = $custom;
        }
    }

    /** @return list<Module> */
    public function all(): array
    {
        return $this->modules;
    }
}
