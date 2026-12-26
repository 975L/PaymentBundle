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

// What a running subscription becomes, in terms no provider owns: $amount is what a period costs from now on, in cents, VAT included; $metadata is written over the subscription's, so every later event names the new offer; $chargeAt is the day of the next charge for one whose time is already paid, nothing being charged now, null to charge the difference at once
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
