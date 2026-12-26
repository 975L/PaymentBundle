<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Twig;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\PaymentBundle\Contract\SubscriptionCard;
use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Service\StoreSubscriptionService;
use c975L\PaymentBundle\Service\SubscriptionCardsInterface;
use c975L\PaymentBundle\Service\SubscriptionService;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

// What a page may say about subscriptions: a legal text announces them only once an offer is on sale and a provider can charge it, a member's page sends to the store one taken out there
class SubscriptionExtension
{
    public function __construct(
        private readonly SubscriptionService $subscriptionService,
        private readonly StoreSubscriptionService $storeSubscriptionService,
        private readonly SubscriptionCardsInterface $cards,
    ) {
    }

    // An amount in cents without its decimals when they are zeros: "36 €", yet "7,50 €"
    #[AsTwigFilter('payment_short_price')]
    public function shortPrice(int $cents, string $currency): string
    {
        $formatter = new \NumberFormatter(\Locale::getDefault(), \NumberFormatter::CURRENCY);
        if (0 === $cents % 100) {
            $formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, 0);
        }

        return (string) $formatter->formatCurrency($cents / 100, $currency);
    }

    // The store's page where a subscription taken out in the app is stopped or changed, null for one of the site
    #[AsTwigFunction('payment_subscription_store_url')]
    public function storeUrl(Subscription $subscription): ?string
    {
        return $this->storeSubscriptionService->manageUrl($subscription);
    }

    // Whether moving to that offer waits for the days already paid to run out, the page saying the day in place of the button
    #[AsTwigFunction('payment_subscription_waits_for_paid_days')]
    public function waitsForPaidDays(Subscription $subscription, SubscriptionOffer $offer): bool
    {
        return $this->subscriptionService->waitsForPaidDays($subscription, $offer);
    }

    // Whether the site sells a subscription it can charge
    #[AsTwigFunction('payment_sells_subscriptions')]
    public function sells(): bool
    {
        return $this->subscriptionService->isAvailable();
    }

    // The offers side by side, as the site tells them
    /** @return list<SubscriptionCard> */
    #[AsTwigFunction('payment_subscription_cards')]
    public function cards(): array
    {
        return $this->cards->all();
    }

    // The one of them running for a reference, or for the member without one
    #[AsTwigFunction('payment_subscription_current')]
    public function current(?UserInterface $user, ?string $reference = null): ?Subscription
    {
        return $this->cards->current($user, $reference);
    }
}
