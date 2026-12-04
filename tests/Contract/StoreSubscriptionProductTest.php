<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Contract;

use c975L\PaymentBundle\Contract\InAppProduct;
use c975L\PaymentBundle\Contract\StoreSubscriptionProduct;
use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use PHPUnit\Framework\TestCase;

// The store products of a subscription offer: one per period sold, ids both stores accept, never typed
class StoreSubscriptionProductTest extends TestCase
{
    public function testEachPeriodSoldIsAProductOfItsOwn(): void
    {
        $products = StoreSubscriptionProduct::of(new SubscriptionOffer('family-item-1', ['fr' => 'Famille'], 900, 9000));

        $this->assertSame(['sub.family_item_1.month', 'sub.family_item_1.year'], array_map(static fn (StoreSubscriptionProduct $product): string => $product->productId, $products));
        $this->assertSame([900, 9000], array_map(static fn (StoreSubscriptionProduct $product): int => $product->price, $products));
        $this->assertSame('sub.family_item_1', $products[0]->group());
        // Both stores take it as it is
        $this->assertSame($products[1]->productId, new InAppProduct($products[1]->productId, 9000, ['fr' => 'Famille'])->productId);
    }

    public function testAPeriodNotSoldIsNoProduct(): void
    {
        $products = StoreSubscriptionProduct::of(new SubscriptionOffer('item-1', ['fr' => 'Item'], null, 9000));

        $this->assertCount(1, $products);
        $this->assertSame(SubscriptionInterval::Year, $products[0]->interval);
    }
}
