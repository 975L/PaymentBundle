<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// What a provider's event says of a subscription: how it stands now, and the period it just charged when the event is a payment
final readonly class SubscriptionNotification
{
    public function __construct(
        public SubscriptionState $state,
        public ?SubscriptionCharge $charge = null,
        public bool $paymentFailed = false,
    ) {
    }
}
