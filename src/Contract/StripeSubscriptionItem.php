<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// The item a Stripe subscription bills: its id, the product it is priced on and the length of its period, "month" or "year"
final readonly class StripeSubscriptionItem
{
    public function __construct(
        public string $id,
        public string $product,
        public string $interval,
    ) {
    }
}
