<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// One paid subscription period recorded as an invoiced order, $reference seen once, $transactionId for refunds, amount in cents
final readonly class SubscriptionCharge
{
    public function __construct(
        public string $reference,
        public string $transactionId,
        public int $amount,
        public string $currency,
        public ?int $periodStart,
        public ?int $periodEnd,
        public ?string $paymentMethod = null,
    ) {
    }
}
