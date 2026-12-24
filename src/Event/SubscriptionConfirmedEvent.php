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

// Dispatched when the provider confirms a subscription taken out on the site, started or waiting for its start, a test one included: what a site creates only once paid is created here. Runs in the transaction writing the row, so a listener that throws has the provider send its notification again; a subscription coming back from unpaid dispatches it again, so a listener checks what it did already
final readonly class SubscriptionConfirmedEvent
{
    /** @param array<string, string> $metadata what the checkout was opened with, the site's own entries included (see SubscriptionService::subscribe()) */
    public function __construct(
        public Subscription $subscription,
        public array $metadata,
    ) {
    }
}
