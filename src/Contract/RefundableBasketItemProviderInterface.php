<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

use c975L\PaymentBundle\Entity\Basket;

// Optional hook for providers that wrote data in onBasketPaid() (credits, stock, edition copy) to take back on full refund
interface RefundableBasketItemProviderInterface extends BasketItemProviderInterface
{
    // Called once on full refund or lost dispute after the credit note, never partial, from the webhook, exceptions only logged
    /** @param array<int|string, array<string, mixed>> $itemsOfThisKind this provider's own basket entries, keyed by item id */
    public function onBasketRefunded(Basket $basket, array $itemsOfThisKind): void;
}
