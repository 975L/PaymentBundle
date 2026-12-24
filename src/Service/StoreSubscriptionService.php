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
use c975L\PaymentBundle\Contract\StoreSubscriptionInterface;
use c975L\PaymentBundle\Contract\StoreSubscriptionProduct;
use c975L\PaymentBundle\Contract\SubscriptionState;
use c975L\PaymentBundle\Email\ShopNotifierInterface;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\SubscriptionStatus;
use c975L\PaymentBundle\Exception\InvalidNotificationException;
use c975L\PaymentBundle\Exception\PaymentUnavailableException;
use c975L\PaymentBundle\Registry\InAppStoreRegistry;
use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;
use c975L\PaymentBundle\Repository\SubscriptionRepository;
use c975L\PaymentBundle\Security\SubscriptionReference;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Lock\LockFactory;

// The site's subscription offers sold in its app: each period a product of the stores (see StoreSubscriptionProduct), the subscription bought kept as a Subscription row of the store's slug, which SubscriptionCheckerInterface reads like any other. The store being the merchant of record, no order, invoice nor e-mail to the member comes from here, the shop alone being told of a new one, and stopping one happens in the store alone
class StoreSubscriptionService
{
    // The currency a product's price is set in, the stores deriving the others
    private const string CURRENCY = 'EUR';

    public function __construct(
        private readonly InAppStoreRegistry $storeRegistry,
        private readonly SubscriptionOfferRegistry $offerRegistry,
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly InAppPurchaseService $purchaseService,
        private readonly EntityManagerInterface $entityManager,
        private readonly LockFactory $lockFactory,
        private readonly ShopNotifierInterface $shopNotifier,
    ) {
    }

    // Every period of every offer on sale, as the stores sell them
    /** @return list<StoreSubscriptionProduct> */
    public function products(): array
    {
        return array_merge(...array_values(array_map(StoreSubscriptionProduct::of(...), $this->offerRegistry->all())));
    }

    // The product a store id names, null for one no offer sells
    public function product(string $productId): ?StoreSubscriptionProduct
    {
        return array_find($this->products(), static fn (StoreSubscriptionProduct $product): bool => $product->productId === $productId);
    }

    // The token the app buys under: the holder's own or, for a subscription paying for a reference (a family, a workspace...), one tying both, so a proof never opens another reference than the one it was bought for
    /** @throws \InvalidArgumentException when the reference is malformed */
    public function accountToken(string $holder, ?string $reference = null): string
    {
        if (null === $reference) {
            return $this->purchaseService->accountToken($holder);
        }
        if (!SubscriptionReference::isValid($reference)) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a subscription reference', $reference));
        }

        return $this->purchaseService->accountToken($holder . '|' . $reference);
    }

    // Verifies a subscription the app reports with its store and keeps its row for the member, paying for the reference it was bought for if any - again on a restore, harmlessly. Whether it opens what it sells now
    /**
     * @param array<string, mixed> $proof what the app sends (see StoreSubscriptionInterface::verifySubscription())
     *
     * @throws PaymentUnavailableException  when the store is unknown, sells no subscription, holds no key or cannot be reached
     * @throws InvalidNotificationException when the proof does not check out, was bought under another account or for another reference, or sells nothing here
     * @throws \InvalidArgumentException    when the reference is malformed
     */
    public function verify(string $store, UserInterface $user, string $holder, array $proof, ?string $reference = null, ?string $referenceLabel = null): bool
    {
        $accountToken = $this->accountToken($holder, $reference);
        $subscriptionStore = $this->store($store);
        $state = $subscriptionStore->verifySubscription($proof);
        if (($state->metadata['account_token'] ?? '') !== $accountToken) {
            throw new InvalidNotificationException('The subscription was taken out under another account');
        }
        // A test subscription costs nothing: kept only for a holder the shop named, its review account above all
        if ('production' !== ($state->metadata['environment'] ?? 'production') && !$this->purchaseService->isSandboxHolder($holder)) {
            return false;
        }

        $subscription = $this->write($state, $user, $reference, $referenceLabel);
        if (null === $subscription || !$subscription->grantsAccess()) {
            return false;
        }
        // Acknowledged once it opens something: a payment still pending is left for its own notification
        $subscriptionStore->acknowledgeSubscription($state);

        return true;
    }

    // What a store notification says of a subscription, written over its row; one the app never reported is left for its verification, which reads it from the store, unless it replaces a member's, bought again in the store itself. Acknowledged once it opens something, the app being nowhere to do it
    public function applyNotification(SubscriptionState $state): void
    {
        $subscription = $this->write($state, null);
        $store = $this->storeRegistry->has($state->gateway) ? $this->storeRegistry->get($state->gateway) : null;
        if (true === $subscription?->grantsAccess() && $store instanceof StoreSubscriptionInterface) {
            $store->acknowledgeSubscription($state);
        }
    }

    // The store's page where the member stops or changes a subscription, null for one taken out on the site
    public function manageUrl(Subscription $subscription): ?string
    {
        $store = $this->storeRegistry->has($subscription->getGateway()) ? $this->storeRegistry->get($subscription->getGateway()) : null;

        return $store instanceof StoreSubscriptionInterface ? $store->manageUrl(StoreSubscriptionProduct::idFor($subscription->getOffer(), $subscription->getInterval())) : null;
    }

    // The row of the subscription, created for the member on its first verification, its period and state written as the store holds them; null when it is not theirs (see claim()) or, from a notification, is unknown. A row whose offer is no longer on sale keeps following the store, which still charges it. Held under the lock SubscriptionService takes, so a notification and a verification never write at once, the shop being told once it is released
    private function write(SubscriptionState $state, ?UserInterface $user, ?string $reference = null, ?string $referenceLabel = null): ?Subscription
    {
        $product = $this->product($state->metadata['product'] ?? '');
        $lock = $this->lockFactory->createLock('payment-subscription-' . $state->gateway . '-' . $state->subscriptionId);
        $lock->acquire(true);

        try {
            $subscription = $this->subscriptionRepository->findOneByGatewayId($state->gateway, $state->subscriptionId);
            if (null !== $subscription && !$this->claim($subscription, $state, $user, $reference, $referenceLabel)) {
                return null;
            }
            if (null === $subscription) {
                $subscription = $this->create($state, $user, $product, $reference, $referenceLabel);
                if (null === $subscription) {
                    return null;
                }
            }

            // Read off the status and not the access: a renewal notified once the period is over is no new subscription
            $wasRunning = $subscription->getStatus()->grantsAccess();
            if (null !== $product) {
                $subscription->changePlan($product->offer, $product->interval, $product->price);
            }
            $subscription->sync(SubscriptionStatus::fromGateway($state->status), null !== $state->periodEnd ? new \DateTimeImmutable('@' . $state->periodEnd)->setTimezone(new \DateTimeZone(date_default_timezone_get())) : $subscription->getPeriodEnd(), $state->cancelAtPeriodEnd);
            $this->endReplaced($state, $subscription);
            $this->entityManager->flush();
        } finally {
            $lock->release();
        }

        if (!$wasRunning && $subscription->grantsAccess()) {
            $this->shopNotifier->subscriptionTaken($subscription, 'production' !== ($state->metadata['environment'] ?? 'production'));
        }

        return $subscription;
    }

    // Whether the row is for who verifies it. Apple keeps the same subscription when it is bought again for another member or reference: the token it now runs under, already checked against theirs, hands them the row, a notification of it being left for that verification
    private function claim(Subscription $subscription, SubscriptionState $state, ?UserInterface $user, ?string $reference, ?string $referenceLabel): bool
    {
        $known = $subscription->getGatewayCustomerId();
        $isSameToken = $known === $state->customerId;
        if (null === $user) {
            return $isSameToken || '' === $known || '' === $state->customerId;
        }
        if ($subscription->getUser()?->getId() === $user->getId() && $subscription->getReference() === $reference) {
            return true;
        }
        if ($isSameToken) {
            return false;
        }

        $subscription->reassign($state->customerId, $user, $reference, self::label($referenceLabel));

        return true;
    }

    // The name of a reference, cut to its column
    private static function label(?string $referenceLabel): ?string
    {
        return null !== $referenceLabel ? mb_substr($referenceLabel, 0, 120) : null;
    }

    // A new row for the member verifying it or, from a notification, the member and the reference of the row it replaces, of a product an offer sells; null for nobody known, the verification reading it from the store
    private function create(SubscriptionState $state, ?UserInterface $user, ?StoreSubscriptionProduct $product, ?string $reference, ?string $referenceLabel): ?Subscription
    {
        if (null === $user) {
            $replaced = $this->replaced($state);
            [$user, $reference, $referenceLabel] = [$replaced?->getUser(), $replaced?->getReference(), $replaced?->getReferenceLabel()];
        }
        if (null === $user) {
            return null;
        }
        if (null === $product) {
            throw new InvalidNotificationException(sprintf('Nothing here sells "%s"', $state->metadata['product'] ?? ''));
        }

        $subscription = new Subscription($state->gateway, $state->subscriptionId, $state->customerId, $product->offer, $product->interval, $product->price, self::CURRENCY)
            ->setUser($user)
            ->setReference($reference)
            ->setReferenceLabel(self::label($referenceLabel));
        $this->entityManager->persist($subscription);

        return $subscription;
    }

    // A Google subscription bought again or switched comes under a new token naming the one it replaced, whose row stops opening anything
    private function endReplaced(SubscriptionState $state, Subscription $subscription): void
    {
        $replaced = $this->replaced($state);
        if (null !== $replaced && $replaced !== $subscription && $replaced->getUser() === $subscription->getUser()) {
            $replaced->sync(SubscriptionStatus::Canceled, $replaced->getPeriodEnd(), true);
        }
    }

    // The row a new Google token replaces, if any
    private function replaced(SubscriptionState $state): ?Subscription
    {
        return '' !== ($state->metadata['replaces'] ?? '') ? $this->subscriptionRepository->findOneByGatewayId($state->gateway, $state->metadata['replaces']) : null;
    }

    // The store a subscription is verified with, able to and holding its keys
    private function store(string $slug): StoreSubscriptionInterface
    {
        $store = $this->storeRegistry->has($slug) ? $this->storeRegistry->get($slug) : null;
        if (!$store instanceof StoreSubscriptionInterface || !$store->isConfigured()) {
            throw new PaymentUnavailableException(sprintf('The store "%s" cannot verify subscriptions', $slug));
        }

        return $store;
    }
}
