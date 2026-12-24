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
use c975L\PaymentBundle\Contract\SubscriptionCardProviderInterface;
use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;
use c975L\PaymentBundle\Repository\SubscriptionRepository;
use Symfony\Contracts\Translation\TranslatorInterface;

// The offers a page compares: the site's own cards, or the offers on sale as they are declared
class SubscriptionCards implements SubscriptionCardsInterface
{
    /** @param iterable<SubscriptionCardProviderInterface> $providers */
    public function __construct(
        private readonly iterable $providers,
        private readonly SubscriptionOfferRegistry $offerRegistry,
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly TranslatorInterface $translator,
    ) {
    }

    // Read at each call, the cards being written in the language of the moment
    public function all(): array
    {
        // Nothing to subscribe to, so not even a free card
        if ($this->offerRegistry->isEmpty()) {
            return [];
        }

        $cards = [];
        foreach ($this->providers as $provider) {
            $cards = [...$cards, ...$provider->getSubscriptionCards()];
        }

        return $cards ?: $this->offersOnSale();
    }

    // An offer withdrawn from sale still runs for whoever holds it, so it counts, where one sold beside the cards does not. One waiting for its start counts too, not to be sold twice
    public function current(?UserInterface $user, ?string $reference = null): ?Subscription
    {
        $ranks = array_flip(array_map(static fn (SubscriptionCard $card): string => $card->offer->id ?? '', $this->all()));
        $running = array_filter(
            $this->held($user, $reference),
            fn (Subscription $subscription): bool => $subscription->isHeld() && (isset($ranks[$subscription->getOffer()]) || null === $this->offerRegistry->get($subscription->getOffer())),
        );
        usort($running, static fn (Subscription $one, Subscription $other): int => ($ranks[$other->getOffer()] ?? -1) <=> ($ranks[$one->getOffer()] ?? -1));

        return $running[0] ?? null;
    }

    // Every subscription taken out for the reference, or by the member for themselves
    /** @return list<Subscription> */
    private function held(?UserInterface $user, ?string $reference): array
    {
        if (null !== $reference) {
            return $this->subscriptionRepository->findAllByReference($reference);
        }

        return null === $user ? [] : array_values(array_filter(
            $this->subscriptionRepository->findByUser($user),
            static fn (Subscription $subscription): bool => null === $subscription->getReference(),
        ));
    }

    // One card per offer, its description as its pitch
    /** @return list<SubscriptionCard> */
    private function offersOnSale(): array
    {
        $locale = $this->translator->getLocale();
        $offers = array_filter($this->offerRegistry->all(), static fn (SubscriptionOffer $offer): bool => !$offer->repeatable);

        return array_values(array_map(
            static fn (SubscriptionOffer $offer): SubscriptionCard => new SubscriptionCard($offer->id, $offer->name($locale), $offer, $offer->descriptions[$locale] ?? ''),
            $offers,
        ));
    }
}
