<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Service;

interface ShippingRateResolverInterface
{
    // Shipping cents for $weight grams to $country, null (not zero) when the grid has no answer, reported by health check
    /**
     * @param string|null $country ISO 3166-1 alpha-2, as the order carries it - null before the address is given
     * @param int         $weight  grams, the articles added up, zero on a basket nothing was weighed for - the
     *                             packaging is not counted here and never will be, a tier written for the parcel
     *                             the carrier weighs holding it already
     */
    public function resolve(?string $country, int $weight): ?int;

    // Refused by the grid for an unnamed country or a parcel too heavy for every tier, never if no grid or tier
    public function exceeds(?string $country, int $weight): bool;

    // Whether the grid posts to this country: always with no grid written at all or no country given yet, otherwise only through a zone naming it or a catch-all
    public function shipsTo(?string $country): bool;

    // Lowest non-zero grid price stated as delivery start, zero only if all free, null if no tier
    public function cheapest(): ?int;
}
