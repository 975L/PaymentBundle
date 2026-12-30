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
use c975L\PaymentBundle\Enum\PaymentEvent;
use c975L\PaymentBundle\Exception\InvalidNotificationException;

// Decides from the payload alone if a Revolut order is paid, shared by webhook and return paths so they cannot disagree
final class RevolutOrderReader
{
    // Reads an order as the Merchant API answers it and returns the payment it confirms.
    /**
     * @param array<string, mixed> $order
     *
     * @return PaymentNotification|null null when the order is authentic but does not say the money arrived, the only case the site acts on
     *
     * @throws InvalidNotificationException when the order says it is paid but carries none of what the site records of it
     */
    public function read(array $order): ?PaymentNotification
    {
        // Only "completed" means money arrived, "authorised" or "processing" would ship against money maybe never received
        if ('completed' !== ($order['state'] ?? null)) {
            return null;
        }

        // Only money-in orders settle baskets, refunds and chargebacks being orders of their own, read by readRefund()
        if (!\in_array($order['type'] ?? 'payment', ['payment', 'payment_request'], true)) {
            return null;
        }

        $basketId = $this->basketId($order);
        $orderId = $this->orderId($order);

        return new PaymentNotification(
            $basketId,
            RevolutGateway::SLUG,
            $orderId,
            $this->readPaymentMethod($order),
            $this->readAmount($order),
        );
    }

    // Returns the running refunded total of the original order, BasketRefundService deciding whether it is the whole order
    /**
     * @param array<string, mixed> $order      the original payment order, as the Merchant API answers it
     * @param bool                 $replayable whether a total still at zero may yet catch up, which RevolutGateway decides from the refund's date
     *
     * @return PaymentNotification|null null when the order counts nothing refunded and a replay would change nothing
     *
     * @throws InvalidNotificationException when the order carries no id to find the basket back with, or no refund yet while it may still come
     */
    public function readRefund(array $order, bool $replayable = true): ?PaymentNotification
    {
        // Out-of-order events may show nothing refunded yet, so the event is refused for Revolut to replay while that can still happen
        $refunded = (int) ($order['refunded_amount'] ?? 0);
        if ($refunded <= 0) {
            if ($replayable) {
                throw new InvalidNotificationException('The refunded order says nothing was refunded yet');
            }

            return null;
        }

        return new PaymentNotification(null, RevolutGateway::SLUG, $this->orderId($order), null, $refunded, PaymentEvent::Refunded);
    }

    // Reads a dispute and returns the chargeback it settles when the shop lost it, the basket being found back from the payment order it was raised against
    /**
     * @param array<string, mixed> $dispute as the Merchant API answers it
     *
     * @return PaymentNotification|null null for a dispute not lost, which takes nothing back
     *
     * @throws InvalidNotificationException when a lost dispute names no order
     */
    public function readDispute(array $dispute): ?PaymentNotification
    {
        if ('lost' !== ($dispute['state'] ?? null)) {
            return null;
        }

        $orderId = $dispute['payment']['order_id'] ?? null;
        if (!is_string($orderId) || '' === $orderId) {
            throw new InvalidNotificationException('Order id is missing from the lost dispute');
        }

        return new PaymentNotification(null, RevolutGateway::SLUG, $orderId, null, isset($dispute['amount']) ? (int) $dispute['amount'] : null, PaymentEvent::ChargebackLost);
    }

    // Revolut returns only the merchant reference, holding the basket, under different keys in the API and the webhook
    private function basketId(array $order): string
    {
        $basketId = $order['merchant_order_ext_ref'] ?? $order['merchant_order_data']['reference'] ?? null;
        if (null === $basketId || '' === (string) $basketId) {
            throw new InvalidNotificationException('Basket ID is missing from the merchant reference');
        }

        return (string) $basketId;
    }

    // The order id is what the back-office records of the payment, Revolut charging an order rather than naming a charge of its own
    private function orderId(array $order): string
    {
        $orderId = $order['id'] ?? null;
        if (!is_string($orderId) || '' === $orderId) {
            throw new InvalidNotificationException('Order id is missing from the order');
        }

        return $orderId;
    }

    // Method of the one successful payment among all attempts, null when none went through
    private function readPaymentMethod(array $order): ?string
    {
        foreach ($order['payments'] ?? [] as $payment) {
            if ('completed' === ($payment['state'] ?? null)) {
                $type = $payment['payment_method']['type'] ?? null;

                return is_string($type) ? $type : null;
            }
        }

        return null;
    }

    // Amount read at the root or under "order_amount" depending on api version, as checkout matches it before delivering
    private function readAmount(array $order): ?int
    {
        $amount = $order['amount'] ?? $order['order_amount']['value'] ?? null;

        return is_numeric($amount) ? (int) $amount : null;
    }
}
