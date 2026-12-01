<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Enum;

use c975L\PaymentBundle\Enum\SubscriptionStatus;
use PHPUnit\Framework\TestCase;

// Which provider states open what a subscription sells
class SubscriptionStatusTest extends TestCase
{
    // Running, on trial and retrying open it; the rest, and a state no case names, do not
    public function testWhatOpensAccess(): void
    {
        $this->assertTrue(SubscriptionStatus::fromGateway('active')->grantsAccess());
        $this->assertTrue(SubscriptionStatus::fromGateway('trialing')->grantsAccess());
        $this->assertTrue(SubscriptionStatus::fromGateway('past_due')->grantsAccess());
        $this->assertFalse(SubscriptionStatus::fromGateway('unpaid')->grantsAccess());
        $this->assertFalse(SubscriptionStatus::fromGateway('canceled')->grantsAccess());
        $this->assertFalse(SubscriptionStatus::fromGateway('item-1')->grantsAccess());
    }

    // A first charge never paid is an end, not a wait
    public function testAnExpiredFirstChargeIsCanceled(): void
    {
        $this->assertSame(SubscriptionStatus::Canceled, SubscriptionStatus::fromGateway('incomplete_expired'));
    }
}
