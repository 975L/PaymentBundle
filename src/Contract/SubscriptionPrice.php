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

// One period of an offer as a page compares it, in cents: what is charged, what it comes to a month, and what the year saves on twelve months, the same on both periods of the offer
final readonly class SubscriptionPrice
{
    public function __construct(
        public SubscriptionInterval $interval,
        public int $amount,
        public int $perMonth,
        public int $saving,
        public int $percent,
    ) {
    }
}
