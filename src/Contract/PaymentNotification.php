<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

use c975L\PaymentBundle\Enum\PaymentEvent;

// Payment, refund or chargeback as recorded: $amount in cents or null, $basketId null on refund, found from $transactionId
final readonly class PaymentNotification
{
    public function __construct(
        public ?string $basketId,
        public string $gateway,
        public ?string $transactionId = null,
        public ?string $paymentMethod = null,
        public ?int $amount = null,
        public PaymentEvent $event = PaymentEvent::Paid,
    ) {
    }
}
