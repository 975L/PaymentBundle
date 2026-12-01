<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Contract;

use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use PHPUnit\Framework\TestCase;

// What a site may declare as an offer, refused at once rather than at a checkout
class SubscriptionOfferTest extends TestCase
{
    // Each period has its own price, a period not sold has none
    public function testThePriceOfAPeriod(): void
    {
        $offer = new SubscriptionOffer('item-1', ['fr' => 'Item'], 900, null);

        $this->assertSame(900, $offer->amountFor(SubscriptionInterval::Month));
        $this->assertNull($offer->amountFor(SubscriptionInterval::Year));
    }

    // The name in the language asked, else the first one written
    public function testTheNameFallsBackOnTheFirstLanguage(): void
    {
        $offer = new SubscriptionOffer('item-1', ['fr' => 'Article', 'en' => 'Item'], 900, 9000);

        $this->assertSame('Item', $offer->name('en'));
        $this->assertSame('Article', $offer->name('es'));
        $this->assertSame('Article', $offer->name(null));
    }

    // An id carried in a url and in the provider's metadata, a price above zero, a rate within 0-100
    public function testAMalformedOfferIsRefused(): void
    {
        $builds = [
            static fn () => new SubscriptionOffer('Item 1', ['fr' => 'Item'], 900, null),
            static fn () => new SubscriptionOffer('item-1', ['fr' => 'Item'], null, null),
            static fn () => new SubscriptionOffer('item-1', ['fr' => 'Item'], 0, null),
            static fn () => new SubscriptionOffer('item-1', ['fr' => 'Item'], 900, -1),
            static fn () => new SubscriptionOffer('item-1', ['fr' => 'Item'], 900, null, 120.0),
        ];

        foreach ($builds as $build) {
            try {
                $build();
                $this->fail('A malformed offer was accepted');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
