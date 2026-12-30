<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// Implemented by subscription sellers to list offers, collected by SubscriptionOfferRegistry, else subscriptions are hidden
interface SubscriptionOfferProviderInterface
{
    // The offers on sale, each id unique across the site
    /** @return iterable<SubscriptionOffer> */
    public function getSubscriptionOffers(): iterable;
}
