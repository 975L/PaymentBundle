<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// Optional richer offer details (free, contents, highlighted) read by SubscriptionCards, else every non-repeatable offer is drawn
interface SubscriptionCardProviderInterface
{
    // The cards side by side, from the lowest offer to the highest, each replacing the others
    /** @return iterable<SubscriptionCard> */
    public function getSubscriptionCards(): iterable;
}
