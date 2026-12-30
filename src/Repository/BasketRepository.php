<?php

/*
 * (c) 2025: 975L <contact@975l.com>
 * (c) 2025: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Repository;

use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Enum\BasketStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * @extends ServiceEntityRepository<Basket>
 */
class BasketRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Basket::class);
    }

    // Atomically moves "validated" to "paid" in one conditional statement, so webhook and return cannot both deliver
    public function claimPaid(Basket $basket): bool
    {
        $updated = $this->getEntityManager()
            ->createQuery('UPDATE ' . Basket::class . ' b SET b.status = :paid, b.modification = :now WHERE b.id = :id AND b.status = :validated')
            ->setParameter('paid', BasketStatus::Paid)
            ->setParameter('now', new \DateTimeImmutable())
            ->setParameter('id', $basket->getId())
            ->setParameter('validated', BasketStatus::Validated)
            ->execute();

        return 1 === $updated;
    }

    // Moves "paid" back to "validated" for a delivery retry, on the connection since a failed flush closes the manager
    public function releasePaid(Basket $basket): void
    {
        $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE payment_basket SET status = :validated WHERE id = :id AND status = :paid',
            ['id' => $basket->getId(), 'validated' => BasketStatus::Validated->value, 'paid' => BasketStatus::Paid->value]
        );
    }

    // Takes the marker saying this basket holds its code's amount, and says whether this call is the one that took it: the same request sent twice debits once (see BasketCodeService::claim())
    public function markCodeClaimed(Basket $basket): bool
    {
        return 1 === (int) $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE payment_basket SET discount_claimed = 1 WHERE id = :id AND discount_claimed = 0',
            ['id' => $basket->getId()]
        );
    }

    // Releases the code claim once, only on open orders, the nightly pass possibly seeing an order delivered since
    public function markCodeReleased(Basket $basket): bool
    {
        return 1 === (int) $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE payment_basket SET discount_claimed = 0 WHERE id = :id AND discount_claimed = 1 AND status IN (:new, :validated)',
            ['id' => $basket->getId(), 'new' => BasketStatus::New->value, 'validated' => BasketStatus::Validated->value]
        );
    }

    // Atomically moves a settled order to "refunded" so replays do nothing, charged but undelivered ones included
    public function claimRefunded(Basket $basket, int $amount): bool
    {
        $updated = $this->getEntityManager()
            ->createQuery('UPDATE ' . Basket::class . ' b SET b.status = :refunded, b.refundedAt = :now, b.refundedAmount = :amount, b.modification = :now WHERE b.id = :id AND b.status IN (:settled)')
            ->setParameter('refunded', BasketStatus::Refunded)
            ->setParameter('now', new \DateTimeImmutable())
            ->setParameter('amount', $amount)
            ->setParameter('id', $basket->getId())
            ->setParameter('settled', $basket->isChargedUndelivered() ? [BasketStatus::Validated] : BasketStatus::SETTLED)
            ->execute();

        return 1 === $updated;
    }

    // How many orders were charged and not delivered since that date, a shop's own test orders left out (see PaymentAlertProvider)
    public function countChargedUndeliveredSince(\DateTimeInterface $since): int
    {
        return (int) $this->createQueryBuilder('b')
            ->select('COUNT(b.id)')
            ->innerJoin('b.payment', 'p')
            ->andWhere('b.status = :validated')
            ->andWhere('p.isFinished = true')
            ->andWhere('p.modification >= :since')
            ->andWhere('b.testMode = false')
            ->setParameter('validated', BasketStatus::Validated)
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
    }

    // How many orders were refunded in part since that date and still hand over what they sold, the shopkeeper being the one to say whether they should (see PaymentAlertProvider)
    public function countPartiallyRefundedSince(\DateTimeInterface $since): int
    {
        return (int) $this->createQueryBuilder('b')
            ->select('COUNT(b.id)')
            ->andWhere('b.status IN (:settled)')
            ->andWhere('b.refundedAmount > 0')
            ->andWhere('b.refundedAt >= :since')
            ->andWhere('b.testMode = false')
            ->setParameter('settled', BasketStatus::SETTLED)
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
    }

    // Paid orders left to ship, oldest first, each of product and counterpart flags paired only with its own shipped date
    /** @return list<Basket> */
    public function findAwaitingShipping(int $limit = 200): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.status = :paid')
            ->andWhere('(BIT_AND(b.contentflags, :physical) > 0 AND b.itemsShipped IS NULL)
                OR (BIT_AND(b.contentflags, :counterparts) > 0 AND b.counterpartsShipped IS NULL)')
            ->setParameter('paid', BasketStatus::Paid)
            ->setParameter('physical', Basket::CONTENT_FLAG_PHYSICAL)
            ->setParameter('counterparts', Basket::CONTENT_FLAG_CF_SHIPPING)
            ->orderBy('b.creation', \SortDirection::Ascending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    // Baskets for nightly purge, by last change not creation, since a returning shopper keeps theirs alive
    public function findUnvalidated(int $days)
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.status = :status')
            ->andWhere('b.modification < :date')
            ->setParameter('status', BasketStatus::New)
            ->setParameter('date', new \DateTimeImmutable('-' . $days . ' days'))
            ->getQuery()
            ->getResult();
    }

    // Open basket named by the recovery cookie, or none, orders never being handed back as current basket
    public function findRecoverable(string $token): ?Basket
    {
        return $this->findOneBy(['recoveryToken' => $token, 'status' => BasketStatus::New]);
    }

    // Newest open basket of a user with no session basket, so it follows them across devices
    public function findLastOpenByUser(UserInterface $user): ?Basket
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.user = :user')
            ->andWhere('b.status = :status')
            ->setParameter('user', $user)
            ->setParameter('status', BasketStatus::New)
            ->orderBy('b.modification', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    // Every basket of that user never validated, which the deletion of their account takes away at once (see BasketRetentionService::deleteUnpaidOf)
    /** @return Basket[] */
    public function findOpenByUser(UserInterface $user): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.user = :user')
            ->andWhere('b.status = :status')
            ->setParameter('user', $user)
            ->setParameter('status', BasketStatus::New)
            ->getQuery()
            ->getResult();
    }

    // The last order that user paid for on behalf of a business, whose invoice details prefill the next basket
    public function findLastBusinessByUser(UserInterface $user): ?Basket
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.user = :user')
            ->andWhere('b.company IS NOT NULL')
            ->andWhere('b.status IN (:statuses)')
            ->setParameter('user', $user)
            ->setParameter('statuses', BasketStatus::SETTLED)
            ->orderBy('b.creation', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    // Paid or shipped orders of a user still giving access, newest first, optionally limited
    /** @return Basket[] */
    public function findPaidByUser(UserInterface $user, ?int $limit = null): array
    {
        return $this->findByUserAndStatuses($user, BasketStatus::SETTLED, $limit);
    }

    // Real delivered orders over a period by invoice date, refunded included, never test mode, for author statements
    /** @return list<Basket> */
    public function findInvoicedBetween(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.status IN (:statuses)')
            ->andWhere('b.testMode = false')
            ->andWhere('b.invoiceDate >= :start AND b.invoiceDate < :end')
            ->setParameter('statuses', BasketStatus::RECORDED)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->orderBy('b.invoiceDate')
            ->getQuery()
            ->getResult();
    }

    // The orders of that user the customer area lists, refunded ones included so the customer still sees what was handed back and when, newest first, the latest few when a limit is given
    /** @return Basket[] */
    public function findOrdersByUser(UserInterface $user, ?int $limit = null): array
    {
        return $this->findByUserAndStatuses($user, BasketStatus::RECORDED, $limit);
    }

    // Paid or shipped orders by address, lower-cased, since guests have only that (ProductReviewVerifier)
    /** @return Basket[] */
    public function findPaidByEmail(string $email): array
    {
        $email = strtolower(trim($email));

        if ('' === $email) {
            return [];
        }

        return $this->createQueryBuilder('b')
            ->andWhere('LOWER(b.email) = :email')
            ->andWhere('b.status IN (:statuses)')
            ->setParameter('email', $email)
            ->setParameter('statuses', BasketStatus::SETTLED)
            ->orderBy('b.creation', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    // Assigns orders under a proven address to the account (BasketAccountLinkSubscriber), refunded included, in one statement
    public function attachOrphansTo(UserInterface $user, string $email): int
    {
        $email = strtolower(trim($email));

        if ('' === $email) {
            return 0;
        }

        return (int) $this->createQueryBuilder('b')
            ->update()
            ->set('b.user', ':user')
            ->andWhere('b.user IS NULL')
            ->andWhere('LOWER(b.email) = :email')
            ->andWhere('b.status IN (:statuses)')
            ->setParameter('user', $user)
            ->setParameter('email', $email)
            ->setParameter('statuses', BasketStatus::RECORDED)
            ->getQuery()
            ->execute();
    }

    // Whether the buyer paid for an item by account or address, refunded no, partial yes, test never, cacheable per request
    public function hasPaidFor(UserInterface | string $buyer, string $kind, int | string $itemId): bool
    {
        $baskets = $buyer instanceof UserInterface ? $this->findPaidByUser($buyer) : $this->findPaidByEmail($buyer);

        return array_any($baskets, static fn (Basket $basket): bool => !$basket->isTestMode() && $basket->holdsItem($kind, $itemId));
    }

    // Validated unpaid baskets untouched long enough, by last change, excluding charged ones kept as record of money
    /** @return Basket[] */
    public function findAbandoned(int $days): array
    {
        return $this->createQueryBuilder('b')
            ->leftJoin('b.payment', 'p')
            ->andWhere('b.status = :status')
            ->andWhere('b.modification < :date')
            ->andWhere('p.id IS NULL OR p.isFinished = false')
            ->setParameter('status', BasketStatus::Validated)
            ->setParameter('date', new \DateTimeImmutable('-' . $days . ' days'))
            ->getQuery()
            ->getResult();
    }

    // Abandoned baskets due for next reminder, excluding opted-out customers and admin payment links
    /** @return Basket[] */
    public function findToRemind(int $days, int $alreadySent): array
    {
        return $this->createQueryBuilder('b')
            ->leftJoin('b.payment', 'p')
            ->andWhere('b.status = :status')
            // Charged and not delivered is the shop's to settle: nobody is asked to pay it again
            ->andWhere('p.id IS NULL OR p.isFinished = false')
            ->andWhere('b.reminderOptOutAt IS NULL')
            ->andWhere('b.contentflags != :service')
            ->andWhere('b.email IS NOT NULL')
            ->andWhere('b.remindersSent = :sent')
            ->andWhere('b.modification < :date')
            // Reminders only go out while the shop charges for real (see BasketReminderService::send()): a rehearsal order is never sent to be paid live
            ->andWhere('b.testMode = false')
            ->setParameter('status', BasketStatus::Validated)
            ->setParameter('service', Basket::CONTENT_FLAG_SERVICE)
            ->setParameter('sent', $alreadySent)
            ->setParameter('date', new \DateTimeImmutable('-' . $days . ' days'))
            ->getQuery()
            ->getResult();
    }

    // Abandoned checkouts still holding a code amount for nightly release, shared orders waiting for link validity (payShared())
    /** @return Basket[] */
    public function findStaleClaims(int $hours, int $sharedDays): array
    {
        return $this->createQueryBuilder('b')
            ->leftJoin('b.payment', 'p')
            ->andWhere('b.status = :status')
            ->andWhere('b.discountClaimed = true')
            ->andWhere('(b.shareToken IS NULL AND b.modification < :date) OR (b.shareToken IS NOT NULL AND b.modification < :sharedDate)')
            ->andWhere('p.id IS NULL OR p.isFinished = false')
            ->setParameter('status', BasketStatus::Validated)
            ->setParameter('date', new \DateTimeImmutable('-' . $hours . ' hours'))
            ->setParameter('sharedDate', new \DateTimeImmutable('-' . $sharedDays . ' days'))
            ->getQuery()
            ->getResult();
    }

    // The orders that have stopped being current business, read on the creation date - a refunded one archived like any other, the books keeping it for as long as the sale
    /** @return Basket[] */
    public function findToArchive(int $years): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.status IN (:statuses)')
            ->andWhere('b.archived IS NULL')
            ->andWhere('b.creation < :date')
            ->setParameter('statuses', BasketStatus::RECORDED)
            ->setParameter('date', new \DateTimeImmutable('-' . $years . ' years'))
            ->getQuery()
            ->getResult();
    }

    // Orders past the ten-year accounting obligation, counted from the close of the accounting year, so cut on 1 January
    /** @return Basket[] */
    public function findExpired(int $years): array
    {
        $year = (int) new \DateTimeImmutable()->format('Y') - $years;

        return $this->createQueryBuilder('b')
            ->andWhere('b.creation < :date')
            ->setParameter('date', new \DateTimeImmutable($year . '-01-01'))
            ->getQuery()
            ->getResult();
    }

    // The orders delivered although their payment was never confirmed, which nothing else says - those with nothing to pay and the test orders left out, the refunded ones read too since they were paid first
    /** @return list<Basket> */
    public function findDeliveredWithoutFinishedPayment(\DateTimeInterface $since, int $limit = 50): array
    {
        return $this->createQueryBuilder('b')
            ->leftJoin('b.payment', 'p')
            ->andWhere('b.status IN (:delivered)')
            ->andWhere('b.creation >= :since')
            ->andWhere('b.total + b.shipping - b.discountAmount > 0')
            ->andWhere('p.id IS NULL OR p.isFinished = false')
            ->andWhere('b.testMode = false')
            ->setParameter('delivered', BasketStatus::RECORDED)
            ->setParameter('since', $since)
            ->orderBy('b.creation', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    // Orders paid a different amount, narrowed by query and settled by Basket::getPayable(), test orders excluded
    /** @return list<Basket> */
    public function findWithPaymentAmountMismatch(\DateTimeInterface $since, int $limit = 50): array
    {
        return $this->createQueryBuilder('b')
            ->innerJoin('b.payment', 'p')
            ->andWhere('p.isFinished = true')
            ->andWhere('b.creation >= :since')
            ->andWhere('p.amount <> b.total + b.shipping - b.discountAmount OR LOWER(p.currency) <> LOWER(b.currency)')
            ->andWhere('b.testMode = false')
            ->setParameter('since', $since)
            ->orderBy('b.creation', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    // Delivered orders without invoice number, meaning written around checkout (fixture, import), test orders excluded
    /** @return list<Basket> */
    public function findDeliveredWithoutNumber(\DateTimeInterface $since, int $limit = 50): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.status IN (:delivered)')
            ->andWhere('b.creation >= :since')
            ->andWhere('b.number IS NULL')
            ->andWhere('b.testMode = false')
            ->setParameter('delivered', BasketStatus::RECORDED)
            ->setParameter('since', $since)
            ->orderBy('b.creation', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    // Orders since a date, newest first, for the integrity check, test orders excluded
    /** @return list<Basket> */
    public function findOrdersSince(\DateTimeInterface $since, int $limit = 500): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.status IN (:delivered)')
            ->andWhere('b.creation >= :since')
            ->andWhere('b.testMode = false')
            ->setParameter('delivered', BasketStatus::RECORDED)
            ->setParameter('since', $since)
            ->orderBy('b.creation', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    // Baskets and orders still chargeable, newest first, test ones excluded for the integrity check
    /** @return list<Basket> */
    public function findPayable(int $limit = 200): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.status IN (:open)')
            ->andWhere('b.archived IS NULL')
            ->andWhere('b.testMode = false')
            ->setParameter('open', BasketStatus::OPEN)
            ->orderBy('b.modification', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param list<BasketStatus> $statuses
     *
     * @return Basket[]
     */
    private function findByUserAndStatuses(UserInterface $user, array $statuses, ?int $limit): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.user = :user')
            ->andWhere('b.status IN (:statuses)')
            ->setParameter('user', $user)
            ->setParameter('statuses', $statuses)
            ->orderBy('b.creation', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
