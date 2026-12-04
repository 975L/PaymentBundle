<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Repository;

use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Enum\BasketStatus;
use c975L\PaymentBundle\Repository\BasketRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\User\UserInterface;

// The orders read by address rather than by account, which is what a review is checked against (see ShopBundle's ProductReviewVerifier)
class BasketRepositoryTest extends TestCase
{
    private string $dql = '';

    /**
     * @var array<string, mixed>
     */
    private array $parameters = [];

    // An order that never completed is not a purchase: showing one as such would have a review vouched for by a checkout the visitor walked out of
    public function testFindPaidByEmailReadsThePaidAndShippedOrdersAlone(): void
    {
        $this->createRepository()->findPaidByEmail('marie@example.org');

        $this->assertStringContainsString('b.status IN (:statuses)', $this->dql);
        $this->assertSame(BasketStatus::SETTLED, $this->parameters['statuses']);
    }

    // An address typed with a capital at the checkout and without one on a review form is the same address, and the comparison says so on both sides
    public function testFindPaidByEmailComparesTheAddressInLowerCaseOnBothSides(): void
    {
        $this->createRepository()->findPaidByEmail('  Marie@Example.ORG  ');

        $this->assertStringContainsString('LOWER(b.email) = :email', $this->dql);
        $this->assertSame('marie@example.org', $this->parameters['email']);
    }

    // Newest first, like the orders the customer area lists
    public function testFindPaidByEmailReturnsTheNewestOrdersFirst(): void
    {
        $this->createRepository()->findPaidByEmail('marie@example.org');

        $this->assertStringContainsString('ORDER BY b.creation DESC', $this->dql);
    }

    // No address, no order: a query on an empty string would read every order placed without one
    public function testAnEmptyAddressRunsNoQueryAtAll(): void
    {
        $this->assertSame([], $this->createRepository()->findPaidByEmail('   '));
        $this->assertSame('', $this->dql);
    }

    // An order the provider charged is money on the books: the purge that removes checkouts given up on does not touch it
    public function testTheAbandonedQueryLeavesTheChargedOrdersOut(): void
    {
        $this->createRepository()->findAbandoned(30);

        $this->assertStringContainsString('p.id IS NULL OR p.isFinished = false', $this->dql);
    }

    // The author statement reads the real orders delivered in its month, by their invoice day, whatever paid them - a provider or a gift card covering it all - and never a rehearsal
    public function testTheInvoicedQueryReadsTheRealOrdersOfTheMonth(): void
    {
        $this->createRepository()->findInvoicedBetween(new \DateTimeImmutable('2026-11-01'), new \DateTimeImmutable('2026-12-01'));

        $this->assertStringContainsString('b.testMode = false', $this->dql);
        $this->assertStringContainsString('b.invoiceDate >= :start AND b.invoiceDate < :end', $this->dql);
        $this->assertStringNotContainsString('b.payment', $this->dql);
        $this->assertSame(BasketStatus::RECORDED, $this->parameters['statuses']);
    }

    // Nor is its customer reminded to pay it
    public function testTheReminderQueryLeavesTheChargedOrdersOut(): void
    {
        $this->createRepository()->findToRemind(3, 0);

        $this->assertStringContainsString('p.id IS NULL OR p.isFinished = false', $this->dql);
    }

    // A checkout given up on stops holding its card after a day, and a shared order once its link has run out, read each on its own date
    public function testTheStaleClaimQueryReadsASharedOrderOnItsLinkAndLeavesTheChargedOut(): void
    {
        $this->createRepository()->findStaleClaims(24, 7);

        $this->assertStringContainsString('b.discountClaimed = true', $this->dql);
        $this->assertStringContainsString('(b.shareToken IS NULL AND b.modification < :date) OR (b.shareToken IS NOT NULL AND b.modification < :sharedDate)', $this->dql);
        $this->assertStringContainsString('p.id IS NULL OR p.isFinished = false', $this->dql);
        $this->assertEqualsWithDelta(new \DateTimeImmutable('-24 hours')->getTimestamp(), $this->parameters['date']->getTimestamp(), 5);
        $this->assertEqualsWithDelta(new \DateTimeImmutable('-7 days')->getTimestamp(), $this->parameters['sharedDate']->getTimestamp(), 5);
    }

    /**
     * The three conditions that keep an order out of the reminders.
     *
     * Read here rather than trusted to the defaults that happen to satisfy them: a query dropping the
     * opposition would write to somebody who asked to hear no more, and one dropping the service flag would
     * start dunning the clients a shopkeeper wrote a payment link for and is chasing themselves.
     */
    public function testTheOppositionTheAddressAndThePaymentLinksAllGateTheReminders(): void
    {
        $this->createRepository()->findToRemind(1, 0);

        $this->assertStringContainsString('b.reminderOptOutAt IS NULL', $this->dql);
        $this->assertStringContainsString('b.contentflags != :service', $this->dql);
        $this->assertStringContainsString('b.email IS NOT NULL', $this->dql);
        // A rehearsal order is never sent to be paid live
        $this->assertStringContainsString('b.testMode = false', $this->dql);
        $this->assertSame(BasketStatus::Validated, $this->parameters['status']);
        $this->assertSame(Basket::CONTENT_FLAG_SERVICE, $this->parameters['service']);
    }

    // An order with nothing to pay carries no payment row at all (see BasketService::paid()), so reading it as unpaid would report every free order there ever was
    public function testTheIntegrityQueryLeavesTheOrdersWithNothingToPayOut(): void
    {
        $this->createRepository()->findDeliveredWithoutFinishedPayment(new \DateTimeImmutable('-12 months'));

        $this->assertStringContainsString('b.total + b.shipping - b.discountAmount > 0', $this->dql);
        $this->assertStringContainsString('p.id IS NULL OR p.isFinished = false', $this->dql);
        $this->assertSame(BasketStatus::RECORDED, $this->parameters['delivered']);
    }

    // "eur" and "EUR" are one and the same currency, and a check reporting them as two would report every order of a shop storing them differently on each side
    public function testTheAmountQueryComparesTheCurrencyWhateverItsCase(): void
    {
        $this->createRepository()->findWithPaymentAmountMismatch(new \DateTimeImmutable('-12 months'));

        $this->assertStringContainsString('LOWER(p.currency) <> LOWER(b.currency)', $this->dql);
        $this->assertStringContainsString('p.isFinished = true', $this->dql);
    }

    // Only an order actually paid for a business prefills the next basket: an abandoned one would hand back details the buyer never confirmed
    public function testTheLastBusinessOrderIsTheNewestPaidOneWithACompany(): void
    {
        $this->createRepository()->findLastBusinessByUser($this->createStub(UserInterface::class));

        $this->assertStringContainsString('b.company IS NOT NULL', $this->dql);
        $this->assertStringContainsString('ORDER BY b.creation DESC', $this->dql);
        $this->assertSame(BasketStatus::SETTLED, $this->parameters['statuses']);
    }

    // Payable is what a customer can still be charged for: an archived order is out of current business and no longer one of them
    public function testThePayableQueryReadsTheOpenBasketsAndLeavesTheArchivedOut(): void
    {
        $this->createRepository()->findPayable();

        $this->assertStringContainsString('b.archived IS NULL', $this->dql);
        $this->assertSame(BasketStatus::OPEN, $this->parameters['open']);
    }

    /**
     * Every query behind the integrity check leaves the test orders out.
     *
     * A shop trying its checkout out writes orders nobody settles, delivers or invoices, and each one of them
     * would be reported as a defect - the dashboard filling up with the shopkeeper's own trials until the one
     * order that is genuinely wrong is no longer visible among them.
     */
    public function testEveryIntegrityQueryLeavesTheTestOrdersOut(): void
    {
        $since = new \DateTimeImmutable('-12 months');
        $queries = [
            fn () => $this->createRepository()->findDeliveredWithoutFinishedPayment($since),
            fn () => $this->createRepository()->findWithPaymentAmountMismatch($since),
            fn () => $this->createRepository()->findDeliveredWithoutNumber($since),
            fn () => $this->createRepository()->findOrdersSince($since),
            fn () => $this->createRepository()->findPayable(),
        ];

        foreach ($queries as $query) {
            $this->dql = '';
            $query();

            $this->assertStringContainsString('b.testMode = false', $this->dql);
        }
    }

    // The query the repository builds is read back through the DQL the entity manager is handed, the rest of it being Doctrine's own
    private function createRepository(): BasketRepository
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getClassMetadata')->willReturnMap([
            [Basket::class, new ClassMetadata(Basket::class)],
        ]);
        $entityManager->method('createQueryBuilder')->willReturnCallback(fn (): QueryBuilder => new QueryBuilder($entityManager));
        $entityManager->method('createQuery')->willReturnCallback(function (string $dql): Query {
            $this->dql = $dql;

            $query = $this->createStub(Query::class);
            $query->method('setParameters')->willReturnCallback(function (mixed $parameters) use (&$query): Query {
                foreach ($parameters as $parameter) {
                    $this->parameters[$parameter->getName()] = $parameter->getValue();
                }

                return $query;
            });
            $query->method('setFirstResult')->willReturnSelf();
            $query->method('setMaxResults')->willReturnSelf();
            $query->method('getResult')->willReturn([]);

            return $query;
        });

        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturnMap([
            [Basket::class, $entityManager],
        ]);

        return new BasketRepository($registry);
    }
}
