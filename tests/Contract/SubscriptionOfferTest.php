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

    // Two offers are compared by their year, twelve months standing for one not sold
    public function testAYearsWorth(): void
    {
        $this->assertSame(9000, new SubscriptionOffer('item-1', ['fr' => 'Item'], 900, 9000)->yearlyValue());
        $this->assertSame(10800, new SubscriptionOffer('item-1', ['fr' => 'Item'], 900, null)->yearlyValue());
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

    // The year told by the month and what it saves, the same on both periods
    public function testThePricesOfEachPeriodSold(): void
    {
        $prices = new SubscriptionOffer('item-1', ['fr' => 'Item'], 350, 3500)->prices();

        $this->assertSame(['month', 'year'], array_keys($prices));
        $this->assertSame([350, 350, 700, 17], [$prices['month']->amount, $prices['month']->perMonth, $prices['month']->saving, $prices['month']->percent]);
        $this->assertSame([3500, 292, 700, 17], [$prices['year']->amount, $prices['year']->perMonth, $prices['year']->saving, $prices['year']->percent]);
        $this->assertSame(SubscriptionInterval::Year, $prices['year']->interval);
    }

    // A single period has nothing to be compared with, and a year dearer than twelve months saves nothing
    public function testNothingIsSavedWithoutACheaperYear(): void
    {
        $this->assertSame(['month'], array_keys(new SubscriptionOffer('item-1', ['fr' => 'Item'], 900, null)->prices()));

        foreach ([[null, 9000], [900, null], [500, 9000]] as [$monthly, $yearly]) {
            foreach (new SubscriptionOffer('item-1', ['fr' => 'Item'], $monthly, $yearly)->prices() as $price) {
                $this->assertSame([0, 0], [$price->saving, $price->percent]);
            }
        }
    }
}
