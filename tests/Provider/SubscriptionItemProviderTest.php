<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Provider;

use c975L\PaymentBundle\Contract\SubscriptionPeriod;
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Provider\SubscriptionItemProvider;
use PHPUnit\Framework\TestCase;

// The line a subscription's period is recorded as, and the basket it never enters from a page
class SubscriptionItemProviderTest extends TestCase
{
    // The period's dates, its price and its VAT, as the order, its invoice and its confirmation read them
    public function testTheLineOfAPeriod(): void
    {
        $line = new SubscriptionItemProvider()->toBasketData(new SubscriptionPeriod('item-1', 'Item', 1200, 20.0, 'EUR', new \DateTimeImmutable('2027-01-01'), new \DateTimeImmutable('2027-02-01')), 1);

        $this->assertSame('Item', $line['item']['title']);
        $this->assertSame('01/01/2027 - 01/02/2027', $line['item']['description']);
        $this->assertSame(1200, $line['total']);
        $this->assertSame(200, $line['totalVat']);
        $this->assertSame(SubscriptionItemProvider::KIND, $line['type']);
    }

    // Never added from a page, and open at once like digital content
    public function testAPeriodIsNeverAddedAndIsDigital(): void
    {
        $provider = new SubscriptionItemProvider();

        $this->assertNull($provider->findItem(1));
        $this->assertSame('error.subscription_not_addable', $provider->validateAddition(new \stdClass(), 1));
        $this->assertSame(Basket::CONTENT_FLAG_DIGITAL, $provider->getContentFlags([]));
    }
}
