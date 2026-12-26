<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Twig;

use c975L\PaymentBundle\Contract\SubscriptionCard;
use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Service\StoreSubscriptionService;
use c975L\PaymentBundle\Service\SubscriptionCardsInterface;
use c975L\PaymentBundle\Service\SubscriptionService;
use c975L\PaymentBundle\Twig\SubscriptionExtension;
use PHPUnit\Framework\TestCase;

// What the templates ask of the subscriptions: whether any is sold, where a store one is managed, and the offers compared
class SubscriptionExtensionTest extends TestCase
{
    public function testItAnswersWhatTheSubscriptionsSay(): void
    {
        foreach ([true, false] as $available) {
            $subscriptionService = $this->createStub(SubscriptionService::class);
            $subscriptionService->method('isAvailable')->willReturn($available);

            $this->assertSame($available, new SubscriptionExtension($subscriptionService, $this->createStub(StoreSubscriptionService::class), $this->createStub(SubscriptionCardsInterface::class))->sells());
        }
    }

    // A member's page sends to the store what was taken out there
    public function testItGivesTheStorePageOfAStoreSubscription(): void
    {
        $subscription = new Subscription('apple', '1000', 'token', 'item-1', SubscriptionInterval::Month, 900, 'EUR');
        $storeSubscriptionService = $this->createStub(StoreSubscriptionService::class);
        $storeSubscriptionService->method('manageUrl')->willReturn('https://apps.apple.com/account/subscriptions');

        $this->assertSame('https://apps.apple.com/account/subscriptions', new SubscriptionExtension($this->createStub(SubscriptionService::class), $storeSubscriptionService, $this->createStub(SubscriptionCardsInterface::class))->storeUrl($subscription));
    }

    // The page asks the service which offers wait for the days already paid
    public function testItSaysWhichOfferWaits(): void
    {
        $subscriptionService = $this->createStub(SubscriptionService::class);
        $subscriptionService->method('waitsForPaidDays')->willReturn(true);
        $subscription = new Subscription('stripe', '1000', 'token', 'item-1', SubscriptionInterval::Month, 900, 'EUR');

        $this->assertTrue(new SubscriptionExtension($subscriptionService, $this->createStub(StoreSubscriptionService::class), $this->createStub(SubscriptionCardsInterface::class))->waitsForPaidDays($subscription, new SubscriptionOffer('item-2', ['fr' => 'Item'], 400, null)));
    }

    // The offers block reads its cards and the one running through the service, for the reference asked
    public function testItHandsOverTheCardsAndTheRunningOne(): void
    {
        $card = new SubscriptionCard('free', 'Free');
        $subscription = new Subscription('stripe', '1000', 'token', 'item-1', SubscriptionInterval::Month, 900, 'EUR');
        $cards = $this->createStub(SubscriptionCardsInterface::class);
        $cards->method('all')->willReturn([$card]);
        $cards->method('current')->willReturnCallback(static fn ($user, ?string $reference): ?Subscription => 'item-uuid' === $reference ? $subscription : null);
        $extension = new SubscriptionExtension($this->createStub(SubscriptionService::class), $this->createStub(StoreSubscriptionService::class), $cards);

        $this->assertSame([$card], $extension->cards());
        $this->assertSame($subscription, $extension->current(null, 'item-uuid'));
        $this->assertNull($extension->current(null));
    }

    // Zeros after the comma are left out, cents that count are not
    public function testAShortPriceDropsItsZeros(): void
    {
        $locale = \Locale::getDefault();
        \Locale::setDefault('fr');
        $extension = new SubscriptionExtension($this->createStub(SubscriptionService::class), $this->createStub(StoreSubscriptionService::class), $this->createStub(SubscriptionCardsInterface::class));

        try {
            $prices = array_map(static fn (int $cents): string => (string) preg_replace('/\s/u', ' ', $extension->shortPrice($cents, 'EUR')), [0, 300, 750, 13800, 1158]);
        } finally {
            \Locale::setDefault($locale);
        }

        $this->assertSame(['0 €', '3 €', '7,50 €', '138 €', '11,58 €'], $prices);
    }
}
