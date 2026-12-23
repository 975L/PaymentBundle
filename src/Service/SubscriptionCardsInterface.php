<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Service;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\PaymentBundle\Contract\SubscriptionCard;
use c975L\PaymentBundle\Entity\Subscription;

// What the "payment_subscription_offers" block draws, and which of its offers is running
interface SubscriptionCardsInterface
{
    // The cards the site declares, else one per offer on sale that is not repeatable
    /** @return list<SubscriptionCard> */
    public function all(): array;

    // The subscription running among the cards for a thing of the site, whoever pays it, or for the member when no reference is given: the highest card first, null when there is none
    public function current(?UserInterface $user, ?string $reference = null): ?Subscription;
}
