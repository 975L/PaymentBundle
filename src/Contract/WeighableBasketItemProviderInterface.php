<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// Optional weight-aware provider, since carriers price by weight and zone and only the seller knows article weights
interface WeighableBasketItemProviderInterface
{
    // Line shipping weight in whole grams with quantity, null when nothing to weigh or unweighted, old orders lacking the key
    /** @param array<string, mixed> $itemData one entry as toBasketData() built it */
    public function getWeight(array $itemData): ?int;
}
