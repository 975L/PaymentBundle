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

// What a site asks to open what a subscription sells: read from the rows this bundle keeps in step with the provider, never from the provider while a page renders
interface SubscriptionCheckerInterface
{
    // Whether the member holds a running subscription to that offer for themselves, a test one or one paying for a reference (see countFor()) never counting
    public function isSubscribed(?UserInterface $user, string $offer): bool;

    // The offers the member holds a running subscription to for themselves, not for a reference
    /** @return list<string> */
    public function activeOffers(?UserInterface $user): array;

    // How many running subscriptions to that offer pay for a reference (see SubscriptionService::subscribe()), whichever member took them out, a test one never counting
    public function countFor(string $offer, string $reference): int;
}
