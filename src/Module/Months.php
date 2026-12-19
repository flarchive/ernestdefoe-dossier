<?php

namespace ErnestDefoe\Dossier\Module;

/** Months are kept as the day they start (so any calendar's month fits); older ones as "YYYY-MM". */
final class Months
{
    /** Saved before 1.6 as "YYYY-MM" (Gregorian only): read as the 1st, so old entries need no migration. */
    public static function day(?string $month): ?string
    {
        return $month !== null && strlen($month) === 7 ? "$month-01" : $month;
    }
}
