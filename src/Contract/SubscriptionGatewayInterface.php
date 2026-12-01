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

// Implemented, on top of PaymentGatewayInterface, by a provider able to charge on a cadence. Optional, like ExpirableGatewayInterface: a provider without it sells no subscription, and nothing of PaymentGatewayInterface changes for the others
interface SubscriptionGatewayInterface extends PaymentGatewayInterface
{
    // Opens a checkout that subscribes the customer: where to send them, and what the provider calls the checkout by
    public function createSubscriptionCheckout(SubscriptionCheckoutRequest $request): CheckoutSession;

    // Reads a notification about a subscription, signature verified, the subscription read back from the provider
    /**
     * @return SubscriptionNotification|null null for an event that concerns no subscription, which readNotification() answers instead
     *
     * @throws \c975L\PaymentBundle\Exception\InvalidNotificationException when the payload or its signature does not check out
     */
    public function readSubscriptionNotification(Request $request): ?SubscriptionNotification;

    // Stops the renewal, the period paid running to its end; or takes it back when $atPeriodEnd is false. Returns the subscription as it stands after
    public function cancelSubscription(string $subscriptionId, bool $atPeriodEnd = true): SubscriptionState;

    // The provider's own page where the customer changes their card or reads their past charges, back on $returnUrl
    public function createCustomerPortalUrl(string $customerId, string $returnUrl): string;
}
