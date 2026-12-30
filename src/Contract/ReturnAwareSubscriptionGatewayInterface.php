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

// Optional gateway confirmation of a subscription on return, else only the webhook confirms it
interface ReturnAwareSubscriptionGatewayInterface extends SubscriptionGatewayInterface
{
    // Reads the subscription the member comes back from, asked to the provider itself: the url only tells which checkout to look up and proves nothing, whose subscription it is being the caller's to check
    /** @return SubscriptionNotification|null null when the url names no checkout, or one not completed */
    public function readSubscriptionReturn(Request $request): ?SubscriptionNotification;
}
