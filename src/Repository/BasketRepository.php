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

    /**
     * Moves one basket from "validated" to "paid", and says whether this call is the one that moved it.
     *
     * The provider's webhook and the customer's own return confirm the same payment within the same second: both
     * read a "validated" basket and both would deliver it. Written as a single conditional statement so the
     * database, not the two racing workers, decides which one delivers - reading the status and writing it back
     * from PHP leaves exactly the window this closes.
     */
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

    // Moves one basket back from "paid" to "validated", which is how a retry finds an order whose delivery did not go through (see BasketService::paid()). On the connection: a flush that failed has closed the manager, and this has to run then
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

    // Takes that marker back, and says whether this call is the one that took it: what is given back is given back once (see BasketCodeService::release()). Only off an order still open, the nightly pass having read as given up on an order the payment has delivered since. A delivery refused by its code gets its marker back from the rollback
    public function markCodeReleased(Basket $basket): bool
    {
        return 1 === (int) $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE payment_basket SET discount_claimed = 0 WHERE id = :id AND discount_claimed = 1 AND status IN (:new, :validated)',
            ['id' => $basket->getId(), 'new' => BasketStatus::New->value, 'validated' => BasketStatus::Validated->value]
        );
    }

    // Moves one settled order to "refunded" in a single conditional statement like claimPaid(), and says whether this call moved it - a replayed refund then neither redates it nor deactivates the cards twice. An order charged and never delivered goes the same way from where it stands: the shop's answer to one it cannot deliver is to hand the money back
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

    /**
     * The paid orders with something still to post, oldest first.
     *
     * Both flags, because a shop and a campaign both ship: a product order and a crowdfunding counterpart go in
     * the same postbag and are picked from the same list. Each flag is paired with its own "shipped" date and
     * never with the other's: an order of products alone carries no counterpart to post, so its counterpart date
     * stays null for ever and reading the two together would put that order back on every sheet, for ever.
     *
     * @return list<Basket>
     */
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

    /**
     * The baskets the nightly purge takes away.
     *
     * Read on the last change and not on the creation: a basket is kept alive by the visitor coming back to it,
     * and one filled again yesterday is a shopper still shopping, whatever day it was opened.
     */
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

    /**
     * The basket a returning visitor's recovery cookie names, or nothing.
     *
     * Only one still open: an order - validated, paid, shipped - is no longer a basket, and handing one back as
     * the current basket would have the customer go on adding to something already being charged for.
     */
    public function findRecoverable(string $token): ?Basket
    {
        return $this->findOneBy(['recoveryToken' => $token, 'status' => BasketStatus::New]);
    }

    /**
     * The basket that user left open, newest first, for when their session names none.
     *
     * A customer who logs in on their phone after filling a basket on their laptop finds it there: the row
     * carries their id, which outlives any session or cookie of theirs.
     */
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

    // The orders of that user still handing over what was bought, paid or shipped only (an unfinished checkout is no order, a refunded one gives nothing any more), newest first, the latest few when a limit is given
    /** @return Basket[] */
    public function findPaidByUser(UserInterface $user, ?int $limit = null): array
    {
        return $this->findByUserAndStatuses($user, BasketStatus::SETTLED, $limit);
    }

    // The real orders delivered from one moment up to another, refunded ones included, by the day of their invoice - drawn at delivery for a paid order as for one a gift card covered in full, never in test mode: what an author statement counts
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

    /**
     * The orders placed under that address, paid or shipped only, newest first.
     *
     * By address and not by account, unlike findPaidByUser() above: a shop takes orders from visitors who never
     * opened one, and the address is the only thing those orders and the person who left a review have in common
     * (see ShopBundle's ProductReviewVerifier). Compared in lower case on both sides, an address typed with a
     * capital at the checkout and without one on a review form being the same address.
     *
     * @return Basket[]
     */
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

    // Hands the orders left under that address to the account that just proved it owns it, and says how many - only for a proved address (see BasketAccountLinkSubscriber), orders only with the refunded ones included, in one statement since it runs on every login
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

    // Whether that buyer already paid for one given item, matched on the account or the address as the finders do - a refunded order answers no, a partial refund leaves it paid and an order paid in test mode never counts; a page gating several assets keeps the answer for the request
    public function hasPaidFor(UserInterface | string $buyer, string $kind, int | string $itemId): bool
    {
        $baskets = $buyer instanceof UserInterface ? $this->findPaidByUser($buyer) : $this->findPaidByEmail($buyer);

        return array_any($baskets, static fn (Basket $basket): bool => !$basket->isTestMode() && $basket->holdsItem($kind, $itemId));
    }

    /**
     * The baskets a visitor filled in and validated but never paid, untouched long enough to be given up on.
     *
     * Read on the last change like the unvalidated ones, and not on the creation: a customer still coming back
     * to their order is not somebody who abandoned it, whatever day they first opened it.
     *
     * An order the provider did charge is left out: it is not abandoned but undelivered, and the record of that money.
     *
     * @return Basket[]
     */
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

    /**
     * The abandoned baskets due for their next reminder, i.e. the ones that have had exactly that many already.
     *
     * The opposition is read here and not left to the caller: a customer who has asked to hear no more about
     * their order is one this query must never hand back, whichever reminder is being sent.
     *
     * Payment links are left out for the same reason: nobody walked out of a checkout there, the order having
     * been written in the back-office by the shopkeeper - who is chasing their own client themselves, and in
     * their own words rather than in a reminder that tells them they validated something.
     *
     * @return Basket[]
     */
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

    // The checkouts given up on that still hold the amount of their code, for the nightly pass to give back (see BasketRetentionService::releaseStaleClaims()): a card would otherwise read empty for the thirty days of findAbandoned(). A shared order waits for its link's validity instead of a day, a payer following it later claiming afresh (see BasketService::payShared())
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

    /**
     * The orders whose accounting obligation has run out and which nothing keeps any more.
     *
     * The ten years run from the close of the accounting year and not from the order itself, so the cut is the
     * first of January of that year: reading it off the order date would take an order away several months early.
     *
     * @return Basket[]
     */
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

    /**
     * The orders the shop was paid a different amount for than the one they add up to.
     *
     * The comparison is made twice on purpose: the database narrows it down, and the caller settles it on
     * Basket::getPayable() itself - the floor that method applies to a negative payable has no equivalent in DQL,
     * and what a payment row must match is what the checkout charged, not an expression recopied here.
     *
     * Test orders are left out: they are charged against the provider's sandbox and nothing keeps their two rows
     * in step once the trial is over.
     *
     * @return list<Basket>
     */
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

    /**
     * The delivered orders carrying no invoice number, which the accounting sequence has no way of showing.
     *
     * The number is minted when the order is validated, so one missing on a delivered order means it was written
     * around the checkout - by a fixture, an import or a hand-made row - and no invoice can ever be drawn for it.
     *
     * Test orders are left out: no invoice is ever drawn for them.
     *
     * @return list<Basket>
     */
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

    /**
     * The orders placed since that date, newest first, for whoever has to read their lines again.
     *
     * Test orders excluded, this being read by the integrity check alone: an order placed to try the checkout out
     * is not one whose lines have to add up.
     *
     * @return list<Basket>
     */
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

    /**
     * The baskets and the orders still awaiting payment, newest first - everything a customer can still be charged for.
     *
     * Test baskets excluded, this being read by the integrity check alone: nobody is ever charged for one.
     *
     * @return list<Basket>
     */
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
