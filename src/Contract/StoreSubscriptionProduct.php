<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

use c975L\PaymentBundle\Enum\SubscriptionInterval;

// One period of a subscription offer as the stores sell it: an auto-renewable product of its own per offer and period, both periods of an offer in one Apple group so a member switches between them without holding both. $price is in cents of euros VAT included, the French price the stores derive the others from, $vatRate the French VAT the site sells it at, the stores applying their own
final readonly class StoreSubscriptionProduct
{
    // What every subscription product id starts with, never a one-off product's (see InAppProduct::idFor())
    public const string PREFIX = 'sub';

    /**
     * @param array<string, string> $names
     * @param array<string, string> $descriptions
     */
    public function __construct(
        public string $productId,
        public string $offer,
        public SubscriptionInterval $interval,
        public int $price,
        public array $names,
        public array $descriptions = [],
        public float $vatRate = 0.0,
    ) {
    }

    // The products of an offer, one per period it is sold by
    /** @return list<self> */
    public static function of(SubscriptionOffer $offer): array
    {
        $products = [];
        foreach (SubscriptionInterval::cases() as $interval) {
            $price = $offer->amountFor($interval);
            if (null !== $price) {
                $products[] = new self(self::idFor($offer->id, $interval), $offer->id, $interval, $price, $offer->names, $offer->descriptions, $offer->vatRate);
            }
        }

        return $products;
    }

    // The store's id of an offer's period, derived and never typed: "family-juniors-kids" by the month gives "sub.family_juniors_kids.month"
    public static function idFor(string $offer, SubscriptionInterval $interval): string
    {
        return InAppProduct::idFor(self::PREFIX, $offer) . '.' . $interval->value;
    }

    // The Apple group an offer's products share, named after the offer
    public function group(): string
    {
        return InAppProduct::idFor(self::PREFIX, $this->offer);
    }
}
