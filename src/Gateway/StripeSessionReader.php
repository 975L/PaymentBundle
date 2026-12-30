<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Gateway;

use c975L\PaymentBundle\Contract\PaymentNotification;
use c975L\PaymentBundle\Exception\InvalidNotificationException;

// Decides from payload alone if a Checkout Session is paid, shared by webhook and return paths so they cannot disagree
final class StripeSessionReader
{
    // Reads a Checkout Session and returns the payment it confirms.
    /**
     * @param array<string, mixed>|\ArrayAccess<string, mixed> $session as Stripe sends it, read through ArrayAccess: the webhook carries a bare StripeObject, whose shape is known to Stripe alone
     *
     * @return PaymentNotification|null null when the session is authentic but does not say the money arrived, the only case the site acts on
     *
     * @throws InvalidNotificationException when the session says it is paid but carries none of what the site records of it
     */
    public function read(array | \ArrayAccess $session): ?PaymentNotification
    {
        // "completed" is not "paid": asynchronous methods (SEPA, transfer) complete before money arrives, whatever the checkout
        if ('paid' !== ($session['payment_status'] ?? null)) {
            return null;
        }

        $basketId = $this->basketId($session);
        $transactionId = $this->transactionId($session);

        return new PaymentNotification(
            $basketId,
            StripeGateway::SLUG,
            $transactionId,
            $this->paymentMethod($session),
            isset($session['amount_total']) ? (int) $session['amount_total'] : null,
        );
    }

    // The basket the session was opened for, which Stripe hands back in the metadata it was given
    private function basketId(array | \ArrayAccess $session): string
    {
        $basketId = $session['metadata']['basket_id'] ?? null;
        if (null === $basketId || '' === (string) $basketId) {
            throw new InvalidNotificationException('Basket ID is missing from metadata');
        }

        return (string) $basketId;
    }

    // A paid session names the payment intent that carries the charge, which is what the back-office links to
    private function transactionId(array | \ArrayAccess $session): string
    {
        $transactionId = $session['payment_intent'] ?? null;
        if (!is_string($transactionId) || '' === $transactionId) {
            throw new InvalidNotificationException('Payment intent is missing from the paid session');
        }

        return $transactionId;
    }

    // The methods the checkout was opened with, the session carrying the same list the payment intent does - reading it here spares a second call to Stripe on every payment
    private function paymentMethod(array | \ArrayAccess $session): ?string
    {
        $paymentMethodTypes = $session['payment_method_types'] ?? null;

        return is_iterable($paymentMethodTypes) ? ((array) $paymentMethodTypes)[0] ?? null : null;
    }
}
