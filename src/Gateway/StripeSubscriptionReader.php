<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Gateway;

use c975L\PaymentBundle\Contract\StripeSubscriptionItem;
use c975L\PaymentBundle\Contract\SubscriptionCharge;
use c975L\PaymentBundle\Contract\SubscriptionState;
use c975L\PaymentBundle\Exception\InvalidNotificationException;

// Turns what Stripe holds of a subscription and of an invoice it paid into the bundle's own value objects. Read through ArrayAccess, as StripeSessionReader reads a session: the objects come from Stripe's API, retrieved rather than taken from the event, whose shape follows the endpoint's API version and not the SDK's
class StripeSubscriptionReader
{
    // The subscription an event is about, null for an event that concerns none
    /** @param array<string, mixed>|\ArrayAccess<string, mixed> $object the event's data object */
    public function subscriptionIdOf(string $type, array | \ArrayAccess $object): ?string
    {
        $id = match (true) {
            'checkout.session.completed' === $type => 'subscription' === ($object['mode'] ?? null) ? $object['subscription'] ?? null : null,
            str_starts_with($type, 'customer.subscription.') => $object['id'] ?? null,
            // Under "parent" since the API of 2025-03-31, at the top on an endpoint still on an older version
            str_starts_with($type, 'invoice.') => $object['parent']['subscription_details']['subscription'] ?? $object['subscription'] ?? null,
            default => null,
        };

        // An expanded relation comes as the object itself
        if (\is_array($id) || $id instanceof \ArrayAccess) {
            $id = $id['id'] ?? null;
        }

        return \is_string($id) && '' !== $id ? $id : null;
    }

    /** @param array<string, mixed>|\ArrayAccess<string, mixed> $subscription */
    public function state(array | \ArrayAccess $subscription): SubscriptionState
    {
        $customer = $subscription['customer'] ?? null;
        if (\is_array($customer) || $customer instanceof \ArrayAccess) {
            $customer = $customer['id'] ?? null;
        }

        if (!\is_string($customer) || '' === $customer) {
            throw new InvalidNotificationException('Subscription names no customer');
        }

        return new SubscriptionState(
            StripeGateway::SLUG,
            (string) $subscription['id'],
            $customer,
            (string) ($subscription['status'] ?? 'incomplete'),
            $this->periodEnd($subscription),
            $this->cancelsAtPeriodEnd($subscription),
            $this->metadata($subscription['metadata'] ?? []),
        );
    }

    // The period an invoice paid, null for an invoice paid nothing on, such as the zero one of a free trial
    /**
     * @param array<string, mixed>|\ArrayAccess<string, mixed> $invoice retrieved with its "payments" expanded
     */
    public function charge(array | \ArrayAccess $invoice): ?SubscriptionCharge
    {
        $amount = (int) ($invoice['amount_paid'] ?? 0);
        if ($amount <= 0) {
            return null;
        }

        $transactionId = $this->paymentIntent($invoice);
        if (null === $transactionId) {
            throw new InvalidNotificationException('Paid invoice names no payment intent');
        }

        $period = $this->furthestPeriod($invoice);

        return new SubscriptionCharge(
            (string) $invoice['id'],
            $transactionId,
            $amount,
            strtoupper((string) ($invoice['currency'] ?? '')),
            isset($period['start']) ? (int) $period['start'] : null,
            isset($period['end']) ? (int) $period['end'] : null,
            'card',
        );
    }

    // The item a subscription bills, with the product and the period length it is on: the subscriptions taken out here hold one
    /** @param array<string, mixed>|\ArrayAccess<string, mixed> $subscription */
    public function item(array | \ArrayAccess $subscription): StripeSubscriptionItem
    {
        $item = $subscription['items']['data'][0] ?? null;
        $product = $item['price']['product'] ?? null;
        if (\is_array($product) || $product instanceof \ArrayAccess) {
            $product = $product['id'] ?? null;
        }

        if (!isset($item['id']) || !\is_string($product)) {
            throw new InvalidNotificationException('Subscription bills no item');
        }

        return new StripeSubscriptionItem((string) $item['id'], $product, (string) ($item['price']['recurring']['interval'] ?? ''));
    }

    // What a previewed change charges now: everything when it starts a new period, else its prorations alone, the lines of the next renewal left out. Negative for a credit
    /** @param array<string, mixed>|\ArrayAccess<string, mixed> $invoice */
    public function changeAmount(array | \ArrayAccess $invoice, bool $startsPeriod): int
    {
        $amount = 0;
        foreach ($invoice['lines']['data'] ?? [] as $line) {
            $proration = $line['parent']['subscription_item_details']['proration'] ?? $line['proration'] ?? false;
            $amount += $startsPeriod || true === $proration ? (int) ($line['amount'] ?? 0) : 0;
        }

        return $amount;
    }

    // The period paid: the line running furthest, a change of offer listing first the time given back on the former one
    /** @return array<string, mixed>|\ArrayAccess<string, mixed>|null */
    private function furthestPeriod(array | \ArrayAccess $invoice): array | \ArrayAccess | null
    {
        $furthest = null;
        foreach ($invoice['lines']['data'] ?? [] as $line) {
            $period = $line['period'] ?? null;
            if (null !== $period && ($period['end'] ?? 0) > ($furthest['end'] ?? 0)) {
                $furthest = $period;
            }
        }

        return $furthest;
    }

    // The end of the period paid, carried by the subscription's item since the API of 2025-03-31
    private function periodEnd(array | \ArrayAccess $subscription): ?int
    {
        $end = $subscription['items']['data'][0]['current_period_end'] ?? null;

        return null !== $end ? (int) $end : null;
    }

    // A cancellation set to the end of the period, whichever of the two fields Stripe sets it with
    private function cancelsAtPeriodEnd(array | \ArrayAccess $subscription): bool
    {
        return true === ($subscription['cancel_at_period_end'] ?? false) || null !== ($subscription['cancel_at'] ?? null);
    }

    // The payment intent that took the money, which a refund or a dispute names: through the invoice's payments since the API of 2025-03-31
    private function paymentIntent(array | \ArrayAccess $invoice): ?string
    {
        foreach ($invoice['payments']['data'] ?? [] as $payment) {
            $intent = $payment['payment']['payment_intent'] ?? null;
            if (\is_array($intent) || $intent instanceof \ArrayAccess) {
                $intent = $intent['id'] ?? null;
            }

            if (\is_string($intent) && '' !== $intent && 'paid' === ($payment['status'] ?? 'paid')) {
                return $intent;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed>|\ArrayAccess<string, mixed>|iterable<string, mixed> $metadata
     *
     * @return array<string, string>
     */
    private function metadata(mixed $metadata): array
    {
        // A StripeObject is no iterable, its keys come out of toArray()
        if (\is_object($metadata) && method_exists($metadata, 'toArray')) {
            $metadata = $metadata->toArray();
        }

        $values = [];
        foreach (\is_iterable($metadata) ? $metadata : [] as $key => $value) {
            $values[(string) $key] = (string) $value;
        }

        return $values;
    }
}
