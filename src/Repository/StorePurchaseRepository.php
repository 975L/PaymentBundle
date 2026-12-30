<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Repository;

use c975L\PaymentBundle\Entity\StorePurchase;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StorePurchase>
 */
class StorePurchaseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StorePurchase::class);
    }

    public function findOneByTransaction(string $store, string $transactionId): ?StorePurchase
    {
        return $this->findOneBy(['store' => $store, 'transactionId' => $transactionId]);
    }

    // Re-counts a refund-reversed purchase in one conditional statement, then re-reads, so stale requests overwrite nothing
    public function restore(StorePurchase $purchase): void
    {
        $this->getEntityManager()
            ->createQuery('UPDATE ' . StorePurchase::class . ' p SET p.isRefunded = false, p.refunded = NULL, p.delivered = NULL WHERE p.id = :id AND p.isRefunded = true')
            ->setParameter('id', $purchase->getId())
            ->execute();

        $this->getEntityManager()->refresh($purchase);
    }

    // Marks refunded and reports if this call did it, so only one notification takes back the goods
    public function claimRefund(StorePurchase $purchase): bool
    {
        $updated = $this->getEntityManager()
            ->createQuery('UPDATE ' . StorePurchase::class . ' p SET p.isRefunded = true, p.refunded = :now WHERE p.id = :id AND p.isRefunded = false')
            ->setParameter('now', new \DateTimeImmutable())
            ->setParameter('id', $purchase->getId())
            ->execute();

        $this->getEntityManager()->refresh($purchase);

        return 1 === $updated;
    }

    // Dates delivery once, so concurrent verifications of a proof deliver once (InAppPurchaseService)
    public function claimDelivery(StorePurchase $purchase): bool
    {
        $updated = $this->getEntityManager()
            ->createQuery('UPDATE ' . StorePurchase::class . ' p SET p.delivered = :now WHERE p.id = :id AND p.delivered IS NULL AND p.isRefunded = false')
            ->setParameter('now', new \DateTimeImmutable())
            ->setParameter('id', $purchase->getId())
            ->execute();

        return 1 === $updated;
    }
}
