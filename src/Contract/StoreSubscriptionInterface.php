<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

use Symfony\Component\HttpFoundation\Request;

// A store that also sells the site's subscriptions, beside InAppStoreInterface. The store is the merchant of record: no order, no invoice, no renewal e-mail on this side, only a Subscription row kept in step with what the store answers. The SubscriptionState it gives carries in its metadata the "product" bought, the "account_token" the app bought under and the "environment"; its subscriptionId stays the same across renewals and a switch of period
interface StoreSubscriptionInterface
{
    // Asks the store itself about a subscription the app reports ("transactionId" from Apple, "productId" and "purchaseToken" from Google), never trusting the phone
    /**
     * @param array<string, mixed> $proof
     *
     * @throws \c975L\PaymentBundle\Exception\InvalidNotificationException when the store does not know it or it is not one of this app
     * @throws \c975L\PaymentBundle\Exception\PaymentUnavailableException  when the store cannot be reached
     */
    public function verifySubscription(array $proof): SubscriptionState;

    // Tells the store the subscription was granted - Google refunds one left unacknowledged for three days, Apple asks nothing
    public function acknowledgeSubscription(SubscriptionState $state): void;

    // Reads a store notification about a subscription, authenticity checked, and the subscription as the store now holds it; null for a notification about anything else
    /** @throws \c975L\PaymentBundle\Exception\InvalidNotificationException when the payload or its signature does not check out */
    public function readSubscriptionNotification(Request $request): ?SubscriptionState;

    // Creates the subscription product at the store or brings it up to date - names, descriptions, period, price
    public function publishSubscription(StoreSubscriptionProduct $product): void;

    // The store's page where the member stops or changes a subscription, the only place it can be
    public function manageUrl(string $productId): string;
}
