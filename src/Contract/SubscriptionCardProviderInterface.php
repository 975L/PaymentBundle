<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// Optional: implemented by a site saying more of its offers than their name and price (a free one, what each holds, the one put forward). Read by SubscriptionCards; with no provider, the block draws every offer on sale that is not repeatable
interface SubscriptionCardProviderInterface
{
    // The cards side by side, from the lowest offer to the highest, each replacing the others
    /** @return iterable<SubscriptionCard> */
    public function getSubscriptionCards(): iterable;
}
