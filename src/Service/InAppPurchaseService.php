<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Service;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Contract\InAppProductProviderInterface;
use c975L\PaymentBundle\Contract\InAppTransaction;
use c975L\PaymentBundle\Contract\StoreConsumptionInterface;
use c975L\PaymentBundle\Email\ShopNotifierInterface;
use c975L\PaymentBundle\Entity\StorePurchase;
use c975L\PaymentBundle\Enum\PaymentEvent;
use c975L\PaymentBundle\Exception\InvalidNotificationException;
use c975L\PaymentBundle\Exception\PaymentUnavailableException;
use c975L\PaymentBundle\Registry\InAppProductProviderRegistry;
use c975L\PaymentBundle\Registry\InAppStoreRegistry;
use c975L\PaymentBundle\Repository\StorePurchaseRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

// The one path a store purchase takes: verified with the store, matched to its holder, recorded, delivered by the site's provider, acknowledged - and taken back the same way on a refund
class InAppPurchaseService implements InAppPurchaseServiceInterface
{
    public function __construct(
        private readonly InAppStoreRegistry $storeRegistry,
        private readonly InAppProductProviderRegistry $providerRegistry,
        private readonly StorePurchaseRepository $purchaseRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly ConfigServiceInterface $configService,
        #[Autowire(param: 'kernel.secret')]
        private readonly string $secret,
        private readonly ShopNotifierInterface $shopNotifier,
    ) {
    }

    // Derived from the holder and the site's secret rather than stored: the same holder always buys under the same token, and nobody can work out another's
    public function accountToken(string $holder): string
    {
        $hex = substr(hash_hmac('sha256', $holder, $this->secret), 0, 32);
        $hex[12] = '8';
        $hex[16] = dechex(8 | (hexdec($hex[16]) & 3));

        return implode('-', [substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20)]);
    }

    public function verify(string $store, string $holder, array $proof): bool
    {
        if (!$this->storeRegistry->has($store) || !$this->storeRegistry->get($store)->isConfigured()) {
            throw new PaymentUnavailableException(sprintf('The store "%s" cannot verify purchases', $store));
        }

        $transaction = $this->storeRegistry->get($store)->verifyPurchase($proof);
        if (null === $transaction || PaymentEvent::Paid !== $transaction->event) {
            return false;
        }
        if ($transaction->accountToken !== $this->accountToken($holder)) {
            throw new InvalidNotificationException('The purchase was made under another account');
        }
        // A test purchase costs nothing and a sandbox account is all it takes: nothing is recorded, delivered nor acknowledged for it
        if ('production' !== $transaction->environment && !$this->isSandboxHolder($holder)) {
            return false;
        }
        $provider = $this->providerRegistry->forProduct($transaction->productId) ?? throw new InvalidNotificationException(sprintf('Nothing here sells "%s"', $transaction->productId));

        $purchase = $this->purchaseRepository->findOneByTransaction($store, $transaction->transactionId);
        if (null !== $purchase && $purchase->getHolder() !== $holder) {
            return false;
        }

        // Recorded before delivering, so a delivery or an acknowledgement failing leaves a row that a retry or a refund finds back; a refunded row the store calls paid again is a refund it reversed
        if (null === $purchase) {
            $purchase = new StorePurchase($store, $transaction->transactionId, $transaction->productId, $holder, $transaction->environment);
            try {
                $this->entityManager->persist($purchase);
                $this->entityManager->flush();
            } catch (UniqueConstraintViolationException) {
                // The same purchase recorded meanwhile by a concurrent request, which delivers it
                return true;
            }
        } elseif ($purchase->isRefunded()) {
            $this->purchaseRepository->restore($purchase);
        }

        // Delivered once per transaction, the date on the row telling a retry from a replay: a restore asks for nothing more than the acknowledgement that may still be missing
        if ($this->deliverOnce($purchase, $provider)) {
            $this->shopNotifier->storePurchase($purchase);
        }

        $this->settle($store, $transaction, $provider);

        return true;
    }

    // Tells the store the purchase was delivered: used up where the store sells it again on that word only, acknowledged otherwise
    private function settle(string $store, InAppTransaction $transaction, InAppProductProviderInterface $provider): void
    {
        $inAppStore = $this->storeRegistry->get($store);
        if ($inAppStore instanceof StoreConsumptionInterface && $this->isConsumable($provider, $transaction->productId)) {
            $inAppStore->consume($transaction);

            return;
        }

        $inAppStore->acknowledge($transaction);
    }

    // Whether the site sells the product to be bought again, one it no longer lists being kept for good
    private function isConsumable(InAppProductProviderInterface $provider, string $productId): bool
    {
        foreach ($provider->getProducts() as $product) {
            if ($productId === $product->productId) {
                return $product->consumable;
            }
        }

        return false;
    }

    // Delivers a purchase once: the row dated and the product given in one transaction, so a concurrent request waits on the row and finds it delivered, and a delivery that fails or a process that dies leaves it undated for the retry. Whether this call delivered it
    private function deliverOnce(StorePurchase $purchase, InAppProductProviderInterface $provider): bool
    {
        if ($purchase->isDelivered()) {
            return false;
        }
        $delivered = $this->claimed(
            fn (): bool => $this->purchaseRepository->claimDelivery($purchase),
            static fn () => $provider->deliver($purchase->getHolder(), $purchase->getProductId(), $purchase->getStore()),
        );

        // The entity told what the row now says
        if ($delivered) {
            $purchase->markDelivered();
        }

        return $delivered;
    }

    // Takes a purchase back once, the row marked and the product revoked in one transaction: a notification sent twice revokes once, one that fails is left for the store to send again, and a purchase never delivered has nothing to take back
    private function refundOnce(StorePurchase $purchase, ?InAppProductProviderInterface $provider): void
    {
        $this->claimed(
            fn (): bool => $this->purchaseRepository->claimRefund($purchase),
            function () use ($purchase, $provider): void {
                if ($purchase->isDelivered()) {
                    $provider?->revoke($purchase->getHolder(), $purchase->getProductId(), $purchase->getStore());
                    $this->entityManager->flush();
                }
            },
        );
    }

    // Runs what a claim on the row allows, both in one transaction, a failure giving the claim back. Whether this call took the claim
    /**
     * @param callable(): bool $claim
     * @param callable(): void $action
     */
    private function claimed(callable $claim, callable $action): bool
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            if (!$claim()) {
                $connection->rollBack();

                return false;
            }
            $action();
            $connection->commit();
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw $exception;
        }

        return true;
    }

    // Whether the shop named this holder as one who may buy in a store's test space: the review account it hands Apple, its own testers. Nobody by default (see the "payment-store-sandbox-holders" setting). A holder naming what they buy for after a "|" ("u1|order-7") is known in full or by the part before it
    public function isSandboxHolder(string $holder): bool
    {
        $holders = array_map(trim(...), explode(',', (string) $this->configService->get('payment-store-sandbox-holders')));
        $owner = explode('|', $holder, 2)[0];

        return '' !== $owner && [] !== array_intersect([$holder, $owner], $holders);
    }

    // A refund names the transaction only: the holder and the product are the ones recorded when it was delivered. A paid one is a refund the store reversed, giving back what it took
    public function applyNotification(InAppTransaction $transaction): void
    {
        $purchase = $this->purchaseRepository->findOneByTransaction($transaction->store, $transaction->transactionId);
        $isReversal = PaymentEvent::Paid === $transaction->event;
        if (null === $purchase || $purchase->isRefunded() !== $isReversal) {
            return;
        }

        $provider = $this->providerRegistry->forProduct($purchase->getProductId());
        if ($isReversal) {
            $this->purchaseRepository->restore($purchase);
            // No provider sells it any more: left undelivered, for the next proof to find once one does
            if (null !== $provider) {
                $this->deliverOnce($purchase, $provider);
            }

            return;
        }

        $this->refundOnce($purchase, $provider);
    }
}
