<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Twig;

use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Service\StoreSubscriptionService;
use c975L\PaymentBundle\Service\SubscriptionService;
use c975L\PaymentBundle\Twig\SubscriptionExtension;
use PHPUnit\Framework\TestCase;

// What the terms of sale ask before announcing subscriptions
class SubscriptionExtensionTest extends TestCase
{
    public function testItAnswersWhatTheSubscriptionsSay(): void
    {
        foreach ([true, false] as $available) {
            $subscriptionService = $this->createStub(SubscriptionService::class);
            $subscriptionService->method('isAvailable')->willReturn($available);

            $this->assertSame($available, new SubscriptionExtension($subscriptionService, $this->createStub(StoreSubscriptionService::class))->sells());
        }
    }

    // A member's page sends to the store what was taken out there
    public function testItGivesTheStorePageOfAStoreSubscription(): void
    {
        $subscription = new Subscription('apple', '1000', 'token', 'item-1', SubscriptionInterval::Month, 900, 'EUR');
        $storeSubscriptionService = $this->createStub(StoreSubscriptionService::class);
        $storeSubscriptionService->method('manageUrl')->willReturn('https://apps.apple.com/account/subscriptions');

        $this->assertSame('https://apps.apple.com/account/subscriptions', new SubscriptionExtension($this->createStub(SubscriptionService::class), $storeSubscriptionService)->storeUrl($subscription));
    }
}
