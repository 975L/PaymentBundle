<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// Implemented by an application or a bundle selling subscriptions: it lists what can be subscribed to, and reads whether a member is subscribed through SubscriptionCheckerInterface. Collected by SubscriptionOfferRegistry; a site implementing none sees nothing of subscriptions (menu, account section, terms of sale)
interface SubscriptionOfferProviderInterface
{
    // The offers on sale, each id unique across the site
    /** @return iterable<SubscriptionOffer> */
    public function getSubscriptionOffers(): iterable;
}
