<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

use c975L\PaymentBundle\Enum\SubscriptionInterval;

// Changed subscription: $amount per period in cents with VAT, $metadata overwritten, $chargeAt next charge or null to charge now
final readonly class SubscriptionChangeRequest
{
    /** @param array<string, string> $metadata */
    public function __construct(
        public string $currency,
        public string $name,
        public int $amount,
        public SubscriptionInterval $interval,
        public array $metadata,
        public ?int $chargeAt = null,
    ) {
    }
}
