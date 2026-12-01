<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Registry;

use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Contract\SubscriptionOfferProviderInterface;

// Every offer the installed providers sell, by id - empty on a site that sells no subscription, which is what keeps its menu, account page and terms of sale as they were
class SubscriptionOfferRegistry
{
    /** @var array<string, SubscriptionOffer>|null */
    private ?array $offers = null;

    /** @param iterable<SubscriptionOfferProviderInterface> $providers */
    public function __construct(private readonly iterable $providers)
    {
    }

    /** @return array<string, SubscriptionOffer> */
    public function all(): array
    {
        if (null === $this->offers) {
            $this->offers = [];
            foreach ($this->providers as $provider) {
                foreach ($provider->getSubscriptionOffers() as $offer) {
                    $this->offers[$offer->id] = $offer;
                }
            }
        }

        return $this->offers;
    }

    public function get(string $id): ?SubscriptionOffer
    {
        return $this->all()[$id] ?? null;
    }

    // Whether anything installed sells a subscription
    public function isEmpty(): bool
    {
        return [] === $this->all();
    }
}
