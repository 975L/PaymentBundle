<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// One period of a subscription paid, which the site records as a paid order of its own, invoiced like any other (see BasketService::recordSubscriptionCharge()). $reference is the provider's invoice id, met once; $transactionId is what a refund or a dispute names, so the order is found back from it. Amount in cents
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
