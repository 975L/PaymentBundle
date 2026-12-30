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

// Plugs a bundle's own sellable items into the checkout engine, which only ever knows their "kind".
interface BasketItemProviderInterface
{
    // The Basket::$items key this provider is responsible for (e.g. "product", "crowdfunding").
    public function getKind(): string;

    // Resolves a sellable item by id, or null if not found/no longer available.
    public function findItem(int | string $id): ?object;

    /**
     * @return string|null a translated error message if $quantity of $item cannot be added (stock/dates/...), null if OK
     */
    public function validateAddition(object $item, int $quantity): ?string;

    // Checked first at checkout with whole quantities, as baskets sit for days and items may run out or be withdrawn
    /**
     * @param array<int|string, array<string, mixed>> $itemsOfThisKind this provider's own basket entries, keyed by item id
     *
     * @return string|null a translated error message if the basket can no longer be ordered, null if OK
     */
    public function validateCheckout(Basket $basket, array $itemsOfThisKind): ?string;

    // Builds Basket::$items[kind][itemId], "item" needing "id", title, description and media, "parent" naming url or title, slug, image
    /** @return array{item: array<string, mixed>, parent: array<string, mixed>, type: string, quantity: int, totalVat: int, total: int} */
    public function toBasketData(object $item, int $quantity): array;

    // Basket::CONTENT_FLAG_* bitmask from one basket entry (digital, physical, service, shipping)
    /** @param array<string, mixed> $itemData one entry as toBasketData() built it */
    public function getContentFlags(array $itemData): int;

    // Returns data persisted on the basket and passed to onBasketPaid(), since the payment confirmation carries no customer session
    /**
     * @param array<int|string, array<string, mixed>> $itemsOfThisKind this provider's own basket entries, keyed by item id
     * @param array<string, mixed>                    $requestData     the checkout form's raw POST data
     *
     * @return array<string, mixed> handed back to onBasketPaid(); an empty array when there is nothing to carry over
     */
    public function onBasketValidated(Basket $basket, array $itemsOfThisKind, array $requestData): array;

    // Applies effects in the delivery transaction, a throw retrying it (BasketService::paid()); reads nothing off the request
    /**
     * @param array<int|string, array<string, mixed>> $itemsOfThisKind this provider's own basket entries, keyed by item id
     * @param array<string, mixed>                    $checkoutData    what onBasketValidated() handed over, empty if nothing
     */
    public function onBasketPaid(Basket $basket, array $itemsOfThisKind, array $checkoutData): void;
}
