<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// Plugs app sales into the stores, the site saying what it sells and grants; $holder (191 chars max) is only compared and stored
interface InAppProductProviderInterface
{
    // Everything for sale in the app, as the stores are to be told
    /** @return iterable<InAppProduct> */
    public function getProducts(): iterable;

    // Whether this provider sells the product, so the registry knows whom a purchase goes to
    public function supports(string $productId): bool;

    // Grants a purchase, called again on restore, retry or refund reversal, so it must be idempotent except for consumables
    public function deliver(string $holder, string $productId, string $store): void;

    // Takes back what a refund cancelled
    public function revoke(string $holder, string $productId, string $store): void;
}
