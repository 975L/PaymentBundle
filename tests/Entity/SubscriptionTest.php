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

    private function subscription(bool $testMode = false): Subscription
    {
        return new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Month, 900, 'EUR', $testMode);
    }
}
