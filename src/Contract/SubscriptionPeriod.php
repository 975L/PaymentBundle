<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// One period of a subscription as the order recording its payment holds it (see SubscriptionItemProvider). Not an entity: the basket line is the only trace a period needs. Amount in cents, VAT included; dates are the period the payment covers, null when the provider did not say
final readonly class SubscriptionPeriod
{
    // The line every basket entry of this kind is filed under, one period per order
    public const int ID = 1;

    public function __construct(
        public string $offer,
        public string $name,
        public int $amount,
        public float $vatRate,
        public string $currency,
        public ?\DateTimeImmutable $start = null,
        public ?\DateTimeImmutable $end = null,
    ) {
    }
}
