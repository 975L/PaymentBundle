<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Repository;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Enum\SubscriptionStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Subscription>
 */
class SubscriptionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Subscription::class);
    }

    public function findOneByGatewayId(string $gateway, string $subscriptionId): ?Subscription
    {
        return $this->findOneBy(['gateway' => $gateway, 'gatewaySubscriptionId' => $subscriptionId]);
    }

    // A member's subscriptions, the latest first
    /** @return list<Subscription> */
    public function findByUser(UserInterface $user): array
    {
        return $this->findBy(['user' => $user], ['creation' => 'DESC']);
    }

    // The subscriptions to an offer taken out for a reference, whatever their state
    /** @return list<Subscription> */
    public function findByReference(string $offer, string $reference): array
    {
        return $this->findBy(['offer' => $offer, 'reference' => $reference]);
    }

    // Every subscription taken out for a reference, whatever its offer and its state
    /** @return list<Subscription> */
    public function findAllByReference(string $reference): array
    {
        return $this->findBy(['reference' => $reference]);
    }

    // A member's subscriptions still standing at the provider, which an account deletion ends
    /** @return list<Subscription> */
    public function findNotCanceledOf(UserInterface $user): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.user = :user')
            ->andWhere('s.status != :canceled')
            ->setParameter('user', $user)
            ->setParameter('canceled', SubscriptionStatus::Canceled)
            ->getQuery()
            ->getResult();
    }

    // The yearly subscriptions renewing within $days and not yet told so for that period, one waiting for its start renewing nothing
    /** @return list<Subscription> */
    public function findToNotifyRenewal(\DateTimeImmutable $now, int $days): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.interval = :year')
            ->andWhere('s.status IN (:running)')
            ->andWhere('s.cancelAtPeriodEnd = false')
            ->andWhere('s.testMode = false')
            ->andWhere('s.periodEnd > :now AND s.periodEnd <= :limit')
            ->andWhere('s.startsAt IS NULL OR s.startsAt <= :now')
            ->andWhere('s.renewalNotified IS NULL OR s.renewalNotified != s.periodEnd')
            ->setParameter('year', SubscriptionInterval::Year)
            ->setParameter('running', [SubscriptionStatus::Active, SubscriptionStatus::Trialing])
            ->setParameter('now', $now)
            ->setParameter('limit', $now->modify('+' . $days . ' days'))
            ->getQuery()
            ->getResult();
    }
}
