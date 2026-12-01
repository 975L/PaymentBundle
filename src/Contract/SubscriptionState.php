<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// A subscription as its provider holds it, read from the provider itself rather than from an event: events replay and come out of order, the subscription as it stands does not. $metadata is what SubscriptionCheckoutRequest gave it; $periodEnd is a timestamp
final readonly class SubscriptionState
{
    /** @param array<string, string> $metadata */
    public function __construct(
        public string $gateway,
        public string $subscriptionId,
        public string $customerId,
        public string $status,
        public ?int $periodEnd,
        public bool $cancelAtPeriodEnd,
        public array $metadata,
    ) {
    }
}
