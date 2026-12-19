<?php

namespace ErnestDefoe\Dossier\Module;

use ErnestDefoe\Dossier\Entry;
use ErnestDefoe\Dossier\Skill;
use Illuminate\Support\Collection;

/**
 * Skills with their names and categories (one query), each with a level, and a
 * Verified badge naming the Syllabus courses that earned it. A badge names its
 * course, so it shows only to whoever may see the certificates.
 */
final class Skills extends BaseModule
{
    public function key(): string
    {
        return 'skills';
    }

    /** @return list<array<string, mixed>> */
    public function present(Context $context): array
    {
        $entries = $context->entries('skills');
        $verified = $this->verified($context);
        $ids = $entries->pluck('skill_id')->filter()->unique()->values()->all();
        $skills = $ids
            ? Skill::query()
                ->leftJoin('dossier_skill_categories', 'dossier_skill_categories.id', '=', 'dossier_skills.category_id')
                ->whereIn('dossier_skills.id', $ids)
                ->get(['dossier_skills.id', 'dossier_skills.name', 'dossier_skills.category_id', 'dossier_skills.approved', 'dossier_skill_categories.name as category_name', 'dossier_skill_categories.position as category_position'])
                ->keyBy('id')
            : new Collection();

        return $entries
            ->filter(fn (Entry $e) => $skills->has($e->skill_id))
            ->map(function (Entry $e) use ($skills, $verified) {
                $skill = $skills->get($e->skill_id);

                return [
                    'id' => $e->id,
                    'skillId' => $skill->id,
                    'name' => $skill->name,
                    'categoryId' => $skill->category_id,
                    'category' => $skill->getAttribute('category_name'),
                    'categoryPosition' => $skill->getAttribute('category_position'),
                    'custom' => ! $skill->approved,
                    'level' => (int) ($e->data['level'] ?? 0),
                    // The courses that earned it; null for a skill the member only picked themselves.
                    'verified' => $verified[Skill::slugFor($skill->name)] ?? null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * For the editor's skill window: every skill the member earned, once, with
     * the courses that earned it, hidden certificates included.
     */
    public function forEditor(Context $context): array
    {
        $skills = [];

        foreach ($context->earned()['skills'] ?? [] as $skill) {
            $slug = Skill::slugFor((string) $skill['name']);
            $skills[$slug] ??= ['name' => (string) $skill['name'], 'courses' => []];
            if (! in_array($skill['courseTitle'], $skills[$slug]['courses'], true)) {
                $skills[$slug]['courses'][] = (string) $skill['courseTitle'];
            }
        }

        return ['earnedSkills' => array_values($skills)];
    }

    /**
     * The skills a shown certificate earned, keyed by skill slug, each with the courses that earned it.
     *
     * @return array<string, list<string>>
     */
    private function verified(Context $context): array
    {
        $verified = [];
        $hidden = $context->hiddenCertificates();

        foreach ($context->earned()['certificates'] ?? [] as $certificate) {
            if (in_array($certificate['code'], $hidden, true)) {
                continue;
            }

            foreach ($certificate['skills'] as $skill) {
                $slug = Skill::slugFor((string) $skill);
                if (! in_array($certificate['courseTitle'], $verified[$slug] ?? [], true)) {
                    $verified[$slug][] = $certificate['courseTitle'];
                }
            }
        }

        return $verified;
    }
}
