<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Service;

use c975L\PaymentBundle\Service\WithdrawalPeriod;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

// The day a contract's right of withdrawal has run out, the French calendar moving its last day
class WithdrawalPeriodTest extends TestCase
{
    #[TestWith(['2026-12-24 10:30', '2027-01-08'], 'a last day worked')]
    #[TestWith(['2027-01-02 10:30', '2027-01-19'], 'a Saturday moved to Monday')]
    #[TestWith(['2026-12-18 10:30', '2027-01-05'], 'New Year on a Friday moved to Monday')]
    #[TestWith(['2027-03-13 23:59', '2027-03-31'], 'the Easter weekend moved to Tuesday')]
    #[TestWith(['2027-04-22 10:30', '2027-05-08'], 'Ascension Day moved to Friday')]
    #[TestWith(['2027-05-03 10:30', '2027-05-19'], 'Whit Monday moved to Tuesday')]
    public function testTheEndOfThePeriod(string $signed, string $end): void
    {
        $this->assertSame($end . ' 00:00', WithdrawalPeriod::endOf(new \DateTimeImmutable($signed))->format('Y-m-d H:i'));
    }

    // Checked against PHP's own calendar, where it is installed
    #[RequiresPhpExtension('calendar')]
    public function testEasterMondayIsNeverTheLastDay(): void
    {
        for ($year = 2026; $year < 2126; ++$year) {
            $monday = new \DateTimeImmutable($year . '-03-21')->modify('+' . (easter_days($year) + 1) . ' days');

            $this->assertGreaterThan($monday->modify('+1 day'), WithdrawalPeriod::endOf($monday->modify('-14 days')), (string) $year);
        }
    }
}
