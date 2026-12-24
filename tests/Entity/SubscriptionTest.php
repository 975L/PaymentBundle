<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Entity;

use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Enum\SubscriptionStatus;
use PHPUnit\Framework\TestCase;

// Whether a subscription's row opens what it sells, read without asking the provider
class SubscriptionTest extends TestCase
{
    // Running and within its period paid: open; past its period, or in test mode: closed
    public function testAccessFollowsTheStatusAndThePeriodPaid(): void
    {
        $now = new \DateTimeImmutable('2027-01-15');

        $running = $this->subscription()->sync(SubscriptionStatus::Active, new \DateTimeImmutable('2027-02-01'), false);
        $this->assertTrue($running->grantsAccess($now));

        $stopped = $this->subscription()->sync(SubscriptionStatus::Active, new \DateTimeImmutable('2027-02-01'), true);
        $this->assertTrue($stopped->grantsAccess($now));

        $past = $this->subscription()->sync(SubscriptionStatus::Active, new \DateTimeImmutable('2027-01-01'), false);
        $this->assertFalse($past->grantsAccess($now));

        $ended = $this->subscription()->sync(SubscriptionStatus::Canceled, new \DateTimeImmutable('2027-02-01'), false);
        $this->assertFalse($ended->grantsAccess($now));

        $rehearsal = $this->subscription(true)->sync(SubscriptionStatus::Active, new \DateTimeImmutable('2027-02-01'), false);
        $this->assertFalse($rehearsal->grantsAccess($now));
    }

    // A start put off: held but closed until its day, then open
    public function testAStartPutOffOpensOnItsDay(): void
    {
        $start = new \DateTimeImmutable('2027-01-15');
        $subscription = $this->subscription()->sync(SubscriptionStatus::Active, new \DateTimeImmutable('2027-02-15'), false)->setStartsAt($start);

        $this->assertTrue($subscription->isWaiting($start->modify('-1 second')));
        $this->assertTrue($subscription->isHeld($start->modify('-1 second')));
        $this->assertFalse($subscription->grantsAccess($start->modify('-1 second')));

        $this->assertFalse($subscription->isWaiting($start));
        $this->assertTrue($subscription->grantsAccess($start));

        // Given up before, it waits for nothing any more
        $subscription->sync(SubscriptionStatus::Canceled, $start, false);
        $this->assertFalse($subscription->isWaiting($start->modify('-1 second')));
        $this->assertFalse($subscription->isHeld($start->modify('-1 second')));
    }

    // The first charge refused opens nothing while the bank is asked again, a renewal refused keeping its access
    public function testAFirstChargeRefusedOpensNothing(): void
    {
        $start = new \DateTimeImmutable('2027-01-15');
        $now = $start->modify('+1 day');
        $subscription = $this->subscription()->setStartsAt($start)->sync(SubscriptionStatus::PastDue, $start->modify('+1 month'), false);

        $this->assertFalse($subscription->grantsAccess($now));
        $this->assertTrue($subscription->isHeld($now));

        $subscription->sync(SubscriptionStatus::Active, $start->modify('+1 month'), false);
        $this->assertTrue($subscription->grantsAccess($now));

        $subscription->sync(SubscriptionStatus::PastDue, $start->modify('+2 months'), false);
        $this->assertTrue($subscription->grantsAccess($start->modify('+32 days')));
    }

    // A first period spanning the change to summer time ends an hour later in Paris, Stripe counting the month in UTC
    public function testAFirstChargeRefusedAcrossAChangeOfTime(): void
    {
        $start = new \DateTimeImmutable('2027-03-15 00:00', new \DateTimeZone('Europe/Paris'));
        $periodEnd = $start->setTimezone(new \DateTimeZone('UTC'))->modify('+1 month');
        $subscription = $this->subscription()->setStartsAt($start)->sync(SubscriptionStatus::PastDue, $periodEnd, false);

        $this->assertFalse($subscription->grantsAccess($start->modify('+1 day')));
    }

    private function subscription(bool $testMode = false): Subscription
    {
        return new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Month, 900, 'EUR', $testMode);
    }
}
