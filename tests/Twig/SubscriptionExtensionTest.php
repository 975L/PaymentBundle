<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Twig;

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

            $this->assertSame($available, new SubscriptionExtension($subscriptionService)->sells());
        }
    }
}
