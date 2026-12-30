<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests;

use c975L\PaymentBundle\Contract\BasketItemProviderInterface;
use c975L\PaymentBundle\Entity\Basket;

class c975LPaymentBundleTestBasketItemProviderFixture implements BasketItemProviderInterface
{
    public function getKind(): string
    {
        return 'test';
    }

    public function findItem(int | string $id): ?object
    {
        return null;
    }

    public function validateAddition(object $item, int $quantity): ?string
    {
        return null;
    }

    public function validateCheckout(Basket $basket, array $itemsOfThisKind): ?string
    {
        return null;
    }

    public function toBasketData(object $item, int $quantity): array
    {
        return [];
    }

    public function getContentFlags(array $itemData): int
    {
        return 0;
    }

    public function onBasketValidated(Basket $basket, array $itemsOfThisKind, array $requestData): array
    {
        return [];
    }

    public function onBasketPaid(Basket $basket, array $itemsOfThisKind, array $checkoutData): void
    {
    }
}
