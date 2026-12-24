<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Service;

// The right of withdrawal of a contract signed at a distance (art. L 221-18 and L 221-19 of the French consumer code)
final class WithdrawalPeriod
{
    public const int DAYS = 14;

    // The French public holidays falling on the same day every year
    private const array FIXED_HOLIDAYS = ['01-01', '05-01', '05-08', '07-14', '08-15', '11-01', '11-11', '12-25'];

    // The first midnight after the period of a contract signed then: its day is not counted, and a last day that is not worked moves to the next one worked
    public static function endOf(\DateTimeImmutable $signed): \DateTimeImmutable
    {
        $last = $signed->setTime(0, 0)->modify('+' . self::DAYS . ' days');
        while (!self::isWorked($last)) {
            $last = $last->modify('+1 day');
        }

        return $last->modify('+1 day');
    }

    // Whether a day is neither a Saturday, a Sunday nor a French public holiday
    private static function isWorked(\DateTimeImmutable $day): bool
    {
        if (6 <= (int) $day->format('N') || \in_array($day->format('m-d'), self::FIXED_HOLIDAYS, true)) {
            return false;
        }

        // Easter Monday, Ascension Day and Whit Monday
        $sinceEaster = (int) self::easter($day)->diff($day)->format('%r%a');

        return !\in_array($sinceEaster, [1, 39, 50], true);
    }

    // Easter Sunday of a day's year, by the Gregorian computus, ext-calendar not being required
    private static function easter(\DateTimeImmutable $day): \DateTimeImmutable
    {
        $year = (int) $day->format('Y');
        $century = intdiv($year, 100);
        $golden = $year % 19;
        $epact = ($century - intdiv($century, 4) - intdiv(8 * $century + 13, 25) + 19 * $golden + 15) % 30;
        $moon = $epact - intdiv($epact, 28) * (1 - intdiv(29, $epact + 1) * intdiv(21 - $golden, 11));
        $weekday = ($year + intdiv($year, 4) + $moon + 2 - $century + intdiv($century, 4)) % 7;

        return $day->setDate($year, 3, 28 + $moon - $weekday);
    }
}
