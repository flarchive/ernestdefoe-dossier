<?php

namespace ErnestDefoe\Dossier\Fields;

use ErnestDefoe\Dossier\Visibility;
use Flarum\User\User;

/**
 * Who may see and edit a custom field's answer, decided on the server: an
 * answer a viewer may not see is never sent.
 *
 * Levels, widest first: everyone, members (signed in), staff (with "See
 * staff-only profile fields"), owner (the member themself). Whoever may edit
 * any dossier sees every level, since they have to see what they edit. When the
 * field allows it, the member may narrow their own answer, never widen it.
 */
final class FieldGate
{
    public const LEVELS = ['everyone', 'members', 'staff', 'owner'];

    private const RANK = ['owner' => 1, 'staff' => 2, 'members' => 3, 'everyone' => 4];

    public static function normalize(mixed $level): string
    {
        return in_array($level, self::LEVELS, true) ? $level : 'everyone';
    }

    /** The level an answer is shown at: the field's, or the member's narrower choice. */
    public static function levelOf(Field $field, ?Value $value): string
    {
        $level = self::normalize($field->visibility);

        if ($field->member_may_narrow && $value?->visibility && self::RANK[self::normalize($value->visibility)] < self::RANK[$level]) {
            return self::normalize($value->visibility);
        }

        return $level;
    }

    /** The narrowest level this viewer may see on this member's dossier. */
    public static function rankFor(User $actor, User $owner): int
    {
        return match (true) {
            Visibility::seesPrivate($actor, $owner) => self::RANK['owner'],
            ! $actor->isGuest() && $actor->hasPermission('ernestdefoe-dossier.seeStaffFields') => self::RANK['staff'],
            ! $actor->isGuest() => self::RANK['members'],
            default => self::RANK['everyone'],
        };
    }

    public static function allows(string $level, int $viewerRank): bool
    {
        return self::RANK[self::normalize($level)] >= $viewerRank;
    }

    public static function canEdit(Field $field, User $actor, User $owner): bool
    {
        if (! Visibility::canEdit($actor, $owner)) {
            return false;
        }

        return $field->edit_by !== 'staff' || $actor->hasPermission('ernestdefoe-dossier.editAny');
    }

    /** The level as users.dossier_reach counts it: everyone 3, members 2, staff and owner 1. */
    public static function reach(string $level): int
    {
        return ['everyone' => 3, 'members' => 2][self::normalize($level)] ?? 1;
    }
}
