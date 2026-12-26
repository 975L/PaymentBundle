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

// One subscription a site sells, as its SubscriptionOfferProviderInterface declares it: what it opens is the site's own business, this bundle only charges for it and says whether it is running (see SubscriptionCheckerInterface). Amounts are in cents, VAT included, null for a period not sold; $names and $descriptions are keyed by locale ("fr", "en", "es")
final readonly class SubscriptionOffer
{
    // What an id may be, carried in the provider's metadata and in a url, so kept to what both take as it is
    public const string ID_PATTERN = '/^[a-z0-9][a-z0-9_-]{0,63}$/';

    /**
     * @param array<string, string> $names
     * @param array<string, string> $descriptions
     */
    public function __construct(
        public string $id,
        public array $names,
        public ?int $monthlyAmount,
        public ?int $yearlyAmount,
        public float $vatRate = 0.0,
        public array $descriptions = [],
        // Taken out several times for the same reference, each one adding a unit (an extra storage tranche...) rather than opening a door once
        public bool $repeatable = false,
        // The Apple group it shares with the offers replacing it, null for a group of its own
        public ?StoreSubscriptionGroup $storeGroup = null,
    ) {
        if (1 !== preg_match(self::ID_PATTERN, $id)) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a subscription offer id', $id));
        }

        // An offer nobody can pay for is a mistake, and a price of zero or less is not a subscription
        if (null === $monthlyAmount && null === $yearlyAmount) {
            throw new \InvalidArgumentException(sprintf('The subscription offer "%s" has no price', $id));
        }

        foreach ([$monthlyAmount, $yearlyAmount] as $amount) {
            if (null !== $amount && $amount <= 0) {
                throw new \InvalidArgumentException(sprintf('The subscription offer "%s" has a price of zero or less', $id));
            }
        }

        if ($vatRate < 0 || $vatRate > 100) {
            throw new \InvalidArgumentException(sprintf('The subscription offer "%s" has a VAT rate out of 0-100', $id));
        }
    }

    // What one period costs, null when that period is not sold
    public function amountFor(SubscriptionInterval $interval): ?int
    {
        return SubscriptionInterval::Month === $interval ? $this->monthlyAmount : $this->yearlyAmount;
    }

    // Each period sold by its value ("month", "year"), with what it comes to a month and what the year saves: the one place this is worked out, whatever draws it
    /** @return array<string, SubscriptionPrice> */
    public function prices(): array
    {
        $twelveMonths = 12 * (int) $this->monthlyAmount;
        $saving = null !== $this->yearlyAmount ? max(0, $twelveMonths - $this->yearlyAmount) : 0;
        $percent = $saving > 0 ? (int) round(100 * $saving / $twelveMonths) : 0;

        $prices = [];
        foreach (SubscriptionInterval::cases() as $interval) {
            $amount = $this->amountFor($interval);
            if (null !== $amount) {
                $perMonth = SubscriptionInterval::Year === $interval ? (int) round($amount / 12) : $amount;
                $prices[$interval->value] = new SubscriptionPrice($interval, $amount, $perMonth, $saving, $percent);
            }
        }

        return $prices;
    }

    // What a year of it is worth, twelve months when none is sold: what two offers are compared by
    public function yearlyValue(): int
    {
        return $this->yearlyAmount ?? 12 * (int) $this->monthlyAmount;
    }

    // Its name in a language, the first one written when that language has none
    public function name(?string $locale): string
    {
        return $this->names[(string) $locale] ?? array_values($this->names)[0] ?? $this->id;
    }
}
