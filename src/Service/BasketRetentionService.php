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
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Repository\BasketRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

// Legally set basket lifetimes as constants rather than settings, deliberately with no interface to extend
class BasketRetentionService
{
    // Time an open checkout holds a code amount, about the provider's payable window (Stripe 24 hours), then reclaimable
    public const int CLAIM_HOURS = 24;

    // What "payment-share-validity" reads as when it holds no number of days: the value it ships with
    public const int SHARE_VALIDITY_DAYS = 7;

    // A basket nobody validated: no obligation holds it, only the visitor who may come back to it (see BasketRecoverySubscriber, whose recovery cookie lives exactly this long)
    public const int UNVALIDATED_DAYS = 14;

    // An order validated but never paid: not a sale, so nothing to keep - but the coordinates are filled in by then, which is precisely why it must not be kept
    public const int ABANDONED_DAYS = 30;

    // The legal warranty of conformity has run out: the order is still kept, but it has stopped being current business and leaves the back-office active list
    public const int ARCHIVE_YEARS = 2;

    // The accounting obligation of article L123-22 of the Code de commerce, counted from the close of the accounting year (see BasketRepository::findExpired)
    public const int RETENTION_YEARS = 10;

    private const int BATCH_SIZE = 20;

    public function __construct(
        private readonly BasketRepository $basketRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly BasketCodeService $basketCodeService,
        private readonly ConfigServiceInterface $configService,
    ) {
    }

    // The whole nightly pass, in the order that leaves each step the least to do.
    /** @return array<string, int> what each step took away, keyed by step */
    public function run(): array
    {
        return [
            'released' => $this->releaseStaleClaims(),
            'unvalidated' => $this->deleteUnvalidated(),
            'abandoned' => $this->deleteAbandoned(),
            'archived' => $this->archiveDelivered(),
            'expired' => $this->deleteExpired(),
        ];
    }

    // Gives back the code amounts of the checkouts given up on and of the shared links run out, which are written with the order they free (see BasketRepository::findStaleClaims())
    public function releaseStaleClaims(): int
    {
        $baskets = $this->basketRepository->findStaleClaims(self::CLAIM_HOURS, $this->shareValidityDays());
        array_walk($baskets, $this->basketCodeService->release(...));
        $this->entityManager->flush();

        return \count($baskets);
    }

    // How long the checkout told the customer a shared order is held for (see Basket/Validation.html.twig)
    private function shareValidityDays(): int
    {
        $days = $this->configService->hasParameter('payment-share-validity') ? (int) $this->configService->get('payment-share-validity') : 0;

        return $days > 0 ? $days : self::SHARE_VALIDITY_DAYS;
    }

    // Baskets nobody ever validated
    public function deleteUnvalidated(): int
    {
        return $this->delete($this->basketRepository->findUnvalidated(self::UNVALIDATED_DAYS));
    }

    // Purges validated unpaid orders after logging figures without personal data, as lost webhooks look the same as unpaid
    public function deleteAbandoned(): int
    {
        $baskets = $this->basketRepository->findAbandoned(self::ABANDONED_DAYS);
        array_walk($baskets, $this->logAbandoned(...));
        array_walk($baskets, $this->basketCodeService->release(...));

        return $this->delete($baskets);
    }

    // Deletes unvalidated baskets of a deleted account at once, validated ones waiting 30 days for possible payments
    public function deleteUnpaidOf(UserInterface $user): int
    {
        return $this->delete($this->basketRepository->findOpenByUser($user));
    }

    // Orders whose ten years are up
    public function deleteExpired(): int
    {
        return $this->delete($this->basketRepository->findExpired(self::RETENTION_YEARS));
    }

    // Archives orders no longer current by date, not status, so BasketStatus::SETTLED checks still recognise them
    public function archiveDelivered(): int
    {
        $count = 0;
        $now = new \DateTimeImmutable();

        foreach ($this->basketRepository->findToArchive(self::ARCHIVE_YEARS) as $basket) {
            $basket->setArchived($now);
            ++$count;

            if (0 === $count % self::BATCH_SIZE) {
                $this->entityManager->flush();
            }
        }

        $this->entityManager->flush();

        return $count;
    }

    // The figures of an order about to go, and no personal data at all
    private function logAbandoned(Basket $basket): void
    {
        $payment = $basket->getPayment();
        $this->logger->warning('Abandoned order removed', [
            'number' => $basket->getNumber(),
            'total' => $basket->getTotal(),
            'payable' => $basket->getPayable(),
            'currency' => $basket->getCurrency(),
            'gateway' => $payment?->getGateway(),
            'gatewayReference' => $payment?->getGatewayReference(),
            'transactionId' => $payment?->getTransactionId(),
        ]);
    }

    // Removes baskets and their payments, the OneToOne having no cascade and leaving personal data behind otherwise
    /** @param Basket[] $baskets */
    private function delete(array $baskets): int
    {
        $count = 0;

        foreach ($baskets as $basket) {
            $payment = $basket->getPayment();
            $basket->setPayment(null);
            $this->entityManager->remove($basket);

            if (null !== $payment) {
                $this->entityManager->remove($payment);
            }

            ++$count;

            // Flushed by batches rather than one by one, but never cleared: the entities still to go were loaded before, and clearing the manager would detach them - which is what an ORM refuses to remove
            if (0 === $count % self::BATCH_SIZE) {
                $this->entityManager->flush();
            }
        }

        $this->entityManager->flush();

        return $count;
    }
}
