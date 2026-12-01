<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Provider;

use c975L\PaymentBundle\Contract\BasketItemProviderInterface;
use c975L\PaymentBundle\Contract\SubscriptionPeriod;
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Service\VatCalculator;

// The line of the order a subscription's period is recorded as (see BasketService::recordSubscriptionCharge()), registered like any other kind because BasketService::paid() looks it up. Never added from a page: a subscription is taken out on its own checkout, and its periods are written by the provider's notifications alone
class SubscriptionItemProvider implements BasketItemProviderInterface
{
    public const string KIND = 'subscription';

    public function getKind(): string
    {
        return self::KIND;
    }

    // Nothing to resolve from a page
    public function findItem(int | string $id): ?object
    {
        return null;
    }

    // The front's "add to basket" never takes a period, whatever it is handed
    public function validateAddition(object $item, int $quantity): ?string
    {
        return 'error.subscription_not_addable';
    }

    // A period is recorded paid, never checked out
    public function validateCheckout(Basket $basket, array $itemsOfThisKind): ?string
    {
        return null;
    }

    // The line the order's page, its invoice and its confirmation read, the period's dates in its description
    public function toBasketData(object $item, int $quantity): array
    {
        if (!$item instanceof SubscriptionPeriod) {
            throw new \InvalidArgumentException(sprintf('A subscription line is built from a %s, not from a %s', SubscriptionPeriod::class, $item::class));
        }

        $total = $item->amount * $quantity;

        return [
            'item' => [
                'id' => SubscriptionPeriod::ID,
                'title' => $item->name,
                'description' => null !== $item->start && null !== $item->end ? $item->start->format('d/m/Y') . ' - ' . $item->end->format('d/m/Y') : '',
                'price' => $item->amount,
                'currency' => $item->currency,
                'vat' => $item->vatRate,
                'media' => null,
                'slug' => null,
                'limitedQuantity' => 0,
                'service' => true,
                'offer' => $item->offer,
            ],
            'parent' => [
                'title' => '',
                'slug' => null,
                'image' => false,
            ],
            'type' => self::KIND,
            'quantity' => $quantity,
            'totalVat' => VatCalculator::included($total, $item->vatRate),
            'total' => $total,
        ];
    }

    // Digital content open at once, which is what the waiver of the right of withdrawal at subscription covers
    public function getContentFlags(array $itemData): int
    {
        return Basket::CONTENT_FLAG_DIGITAL;
    }

    // Nothing carried over: the line is entirely held by the order it was written on
    public function onBasketValidated(Basket $basket, array $itemsOfThisKind, array $requestData): array
    {
        return [];
    }

    // Nothing to deliver: what a subscription opens is read from the subscription itself (see SubscriptionCheckerInterface)
    public function onBasketPaid(Basket $basket, array $itemsOfThisKind, array $checkoutData): void
    {
    }
}
