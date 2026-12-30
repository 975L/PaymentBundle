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

// New provider: implement in Gateway, add slug to payment-gateway choices and label.gateway_<slug>, found by the registry
interface PaymentGatewayInterface
{
    // Stable identifier of the provider (eg. "stripe", "revolut"), what the payment-gateway config holds and what the webhook route carries.
    public function getSlug(): string;

    // Whether the keys this provider needs are set, test mode included - a gateway that cannot charge anything must say so rather than fail at checkout time.
    public function isConfigured(): bool;

    // Opens a checkout with the provider: where to send the customer, and what that provider calls the checkout by.
    public function createCheckout(CheckoutRequest $request): CheckoutSession;

    // Reads a provider notification, signature verified, and returns the payment it confirms.
    /**
     * @return PaymentNotification|null null when the event is authentic but is not a completed payment, the only case the site acts on
     *
     * @throws \c975L\PaymentBundle\Exception\InvalidNotificationException when the payload or its signature does not check out
     */
    public function readNotification(Request $request): ?PaymentNotification;

    // The provider's own back-office page for a transaction, so a paid order links to what charged it; null when the provider offers none.
    public function getTransactionUrl(string $transactionId): ?string;

    // CSP hosts the browser is redirected to for paying, added to "form-action" by CheckoutCspSubscriber or the redirect is blocked
    /** @return string[] empty when the provider charges without ever navigating away, which needs nothing of the site */
    public function getCheckoutDomains(): array;
}
