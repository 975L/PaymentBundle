<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Event;

use c975L\PaymentBundle\Entity\Subscription;

// Dispatched in the row's transaction on provider confirmation; a throw retries, and it recurs after unpaid so check done work
final readonly class SubscriptionConfirmedEvent
{
    /** @param array<string, string> $metadata what the checkout was opened with, the site's own entries included (see SubscriptionService::subscribe()) */
    public function __construct(
        public Subscription $subscription,
        public array $metadata,
    ) {
    }
}
