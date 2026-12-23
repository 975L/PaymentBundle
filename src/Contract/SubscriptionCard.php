<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// One card of the "payment_subscription_offers" block, its texts already in the reader's language: an offer sold, or none for what the site gives for free
final readonly class SubscriptionCard
{
    /** @param list<string> $features what the offer holds, one line each */
    public function __construct(
        // Ends the card's css class, the offer's id serving well
        public string $id,
        public string $name,
        public ?SubscriptionOffer $offer = null,
        public string $pitch = '',
        public array $features = [],
        // The name of the offer this one holds everything of, told above its own lines
        public ?string $includes = null,
        public bool $featured = false,
    ) {
    }

    // The periods sold, none for a free card
    /** @return array<string, SubscriptionPrice> */
    public function prices(): array
    {
        return $this->offer?->prices() ?? [];
    }
}
