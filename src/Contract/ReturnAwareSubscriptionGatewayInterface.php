<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

use Symfony\Component\HttpFoundation\Request;

// Implemented, on top of SubscriptionGatewayInterface, by a provider able to confirm a subscription when the member comes back to the site, as ReturnAwareGatewayInterface does for a basket. Optional: a provider without it is confirmed by its webhook alone, a moment later
interface ReturnAwareSubscriptionGatewayInterface extends SubscriptionGatewayInterface
{
    // Reads the subscription the member comes back from, asked to the provider itself: the url only tells which checkout to look up and proves nothing, whose subscription it is being the caller's to check
    /** @return SubscriptionNotification|null null when the url names no checkout, or one not completed */
    public function readSubscriptionReturn(Request $request): ?SubscriptionNotification;
}
