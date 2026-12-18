<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// A store reviewing each product before selling it, Apple's: once written, the products are sent to that review
interface StoreReviewInterface
{
    // Sends to the store's review those of these products it has not reviewed yet
    /**
     * @param list<string> $productIds
     *
     * @return string|null what was sent or what they wait for, null when none has anything to be sent
     */
    public function submitForReview(array $productIds): ?string;
}
