<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// The Apple subscription group several offers replacing one another share (see SubscriptionOffer::$storeGroup): a member holds one subscription of a group at a time, and moves up at once or down at the renewal by the rank of each, 1 for the offer opening the most. $names, keyed by locale, is what Apple shows above them all, the same on every offer of the group
final readonly class StoreSubscriptionGroup
{
    /** @param array<string, string> $names */
    public function __construct(
        public string $id,
        public array $names,
        public int $rank = 1,
    ) {
        // Written the same way as an offer id, both giving the reference name Apple finds the group by
        if (1 !== preg_match(SubscriptionOffer::ID_PATTERN, $id)) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a store group id', $id));
        }

        if ($rank < 1) {
            throw new \InvalidArgumentException(sprintf('The rank of an offer in the store group "%s" starts at 1', $id));
        }
    }
}
