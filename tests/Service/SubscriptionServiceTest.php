<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Service;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Contract\ChangeableSubscriptionGatewayInterface;
use c975L\PaymentBundle\Contract\CheckoutSession;
use c975L\PaymentBundle\Contract\InAppStoreInterface;
use c975L\PaymentBundle\Contract\PostponableSubscriptionGatewayInterface;
use c975L\PaymentBundle\Contract\ReturnAwareSubscriptionGatewayInterface;
use c975L\PaymentBundle\Contract\SubscriptionChangeRequest;
use c975L\PaymentBundle\Contract\SubscriptionCharge;
use c975L\PaymentBundle\Contract\SubscriptionCheckoutRequest;
use c975L\PaymentBundle\Contract\SubscriptionGatewayInterface;
use c975L\PaymentBundle\Contract\SubscriptionNotification;
use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Contract\SubscriptionOfferProviderInterface;
use c975L\PaymentBundle\Contract\SubscriptionPeriod;
use c975L\PaymentBundle\Contract\SubscriptionState;
use c975L\PaymentBundle\Email\ShopNotifierInterface;
use c975L\PaymentBundle\Email\SubscriptionEmailSender;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Enum\SubscriptionStatus;
use c975L\PaymentBundle\Event\SubscriptionConfirmedEvent;
use c975L\PaymentBundle\Event\SubscriptionOpeningEvent;
use c975L\PaymentBundle\Exception\PaymentUnavailableException;
use c975L\PaymentBundle\Registry\InAppStoreRegistry;
use c975L\PaymentBundle\Registry\PaymentGatewayRegistry;
use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;
use c975L\PaymentBundle\Repository\SubscriptionRepository;
use c975L\PaymentBundle\Service\BasketService;
use c975L\PaymentBundle\Service\PaymentTestModeInterface;
use c975L\PaymentBundle\Service\SubscriptionService;
use c975L\PaymentBundle\Service\WithdrawalPeriod;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

// A subscription's row kept in step with the provider, each period paid recorded as an order, and what a site reads of it
class SubscriptionServiceTest extends TestCase
{
    // The first event of a subscription taken out here writes its row from the checkout's metadata, waiver included
    public function testTheFirstEventWritesTheRow(): void
    {
        $persisted = [];
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });

        $this->service(entityManager: $entityManager)->apply(new SubscriptionNotification($this->state('active')));

        $this->assertCount(1, $persisted);
        $subscription = $persisted[0];
        $this->assertInstanceOf(Subscription::class, $subscription);
        $this->assertSame('item-1', $subscription->getOffer());
        $this->assertSame(SubscriptionInterval::Year, $subscription->getInterval());
        $this->assertSame(9000, $subscription->getAmount());
        $this->assertSame(SubscriptionStatus::Active, $subscription->getStatus());
        $this->assertSame('item-1@example.test', $subscription->getEmail());
        $this->assertNotNull($subscription->getWithdrawalWaived());
        $this->assertFalse($subscription->isTestMode());
    }

    // A subscription taken out elsewhere names no offer of this site, and is left alone
    public function testASubscriptionOfNoOfferIsLeftAlone(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');

        $this->service(entityManager: $entityManager)->apply(new SubscriptionNotification($this->state('active', ['offer' => 'item-2'])));
    }

    // On a Stripe account several sites share, the subscription another site opened is left alone
    public function testAnotherSitesSubscriptionIsLeftAlone(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');

        $this->service(entityManager: $entityManager)->apply(new SubscriptionNotification($this->state('active', ['site' => 'https://item-2.example.test'])));
    }

    // A period paid becomes an order, priced at what was charged with the offer's VAT
    public function testAPeriodPaidIsRecordedAsAnOrder(): void
    {
        $subscription = new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Year, 9000, 'EUR');
        $repository = $this->createStub(SubscriptionRepository::class);
        $repository->method('findOneByGatewayId')->willReturn($subscription);

        $basketService = $this->createMock(BasketService::class);
        $basketService->expects($this->once())->method('recordSubscriptionCharge')->with(
            $subscription,
            $this->isInstanceOf(SubscriptionCharge::class),
            $this->callback(static fn (SubscriptionPeriod $period): bool => 9000 === $period->amount && 20.0 === $period->vatRate && 'Item' === $period->name),
        );

        $this->service(repository: $repository, basketService: $basketService)->apply(new SubscriptionNotification(
            $this->state('active'),
            new SubscriptionCharge('in_1', 'pi_1', 9000, 'EUR', 1700000000, 1731536000),
        ));
    }

    // A subscription ending tells its member, once
    public function testAnEndTellsTheMember(): void
    {
        $subscription = new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Year, 9000, 'EUR')
            ->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+1 month'), false);
        $repository = $this->createStub(SubscriptionRepository::class);
        $repository->method('findOneByGatewayId')->willReturn($subscription);

        $emailSender = $this->createMock(SubscriptionEmailSender::class);
        $emailSender->expects($this->once())->method('canceled');

        $service = $this->service(repository: $repository, emailSender: $emailSender);
        $service->apply(new SubscriptionNotification($this->state('canceled')));
        // Replayed: already ended, nothing more is sent
        $service->apply(new SubscriptionNotification($this->state('canceled')));
    }

    // What a site reads: the offers of the running, non-test subscriptions the member holds for themselves, nothing for a visitor
    public function testTheOffersAMemberHolds(): void
    {
        $user = $this->createStub(UserInterface::class);
        $user->method('getId')->willReturn(1);
        $repository = $this->createStub(SubscriptionRepository::class);
        $repository->method('findByUser')->willReturn([
            new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Year, 9000, 'EUR')->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+1 month'), false),
            new Subscription('stripe', 'sub_2', 'cus_1', 'item-2', SubscriptionInterval::Month, 900, 'EUR')->sync(SubscriptionStatus::Canceled, new \DateTimeImmutable('-1 day'), false),
            new Subscription('stripe', 'sub_3', 'cus_1', 'item-3', SubscriptionInterval::Month, 900, 'EUR', true)->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+1 month'), false),
            new Subscription('stripe', 'sub_4', 'cus_1', 'item-4', SubscriptionInterval::Month, 900, 'EUR')->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+1 month'), false)->setReference('catalog-1'),
        ]);

        $service = $this->service(repository: $repository);

        $this->assertSame(['item-1'], $service->activeOffers($user));
        $this->assertTrue($service->isSubscribed($user, 'item-1'));
        $this->assertFalse($service->isSubscribed($user, 'item-2'));
        $this->assertFalse($service->isSubscribed($user, 'item-4'));
        $this->assertSame([], $service->activeOffers(null));
    }

    // A member paying a running subscription, even for a reference, has one; a canceled, ended or test one doesn't count
    public function testWhetherAMemberPaysARunningSubscription(): void
    {
        $user = $this->createStub(UserInterface::class);
        $ended = [
            new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Month, 900, 'EUR')->sync(SubscriptionStatus::Canceled, new \DateTimeImmutable('-1 day'), false),
            new Subscription('stripe', 'sub_2', 'cus_1', 'item-1', SubscriptionInterval::Month, 900, 'EUR', true)->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+1 month'), false),
        ];
        $running = new Subscription('stripe', 'sub_3', 'cus_1', 'item-4', SubscriptionInterval::Month, 900, 'EUR')->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+1 month'), false)->setReference('catalog-1');
        $repository = $this->createStub(SubscriptionRepository::class);
        $repository->method('findByUser')->willReturn($ended, [...$ended, $running]);
        $service = $this->service(repository: $repository);

        $this->assertFalse($service->hasRunning($user));
        $this->assertTrue($service->hasRunning($user));
    }

    // A period not sold, or an offer already held, opens no checkout
    public function testSubscribingRefusesWhatIsNotSold(): void
    {
        $user = $this->createStub(UserInterface::class);
        $user->method('getId')->willReturn(1);

        $this->expectException(\InvalidArgumentException::class);

        $this->service()->subscribe($user, 'item-1@example.test', 'item-2', SubscriptionInterval::Month, 'fr', 'https://example.test/ok', 'https://example.test/back');
    }

    // A subscription taken out for a thing of the site keeps that thing and its name from the checkout's metadata
    public function testTheFirstEventWritesTheReference(): void
    {
        $persisted = [];
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });

        $this->service(entityManager: $entityManager)->apply(new SubscriptionNotification($this->state('active', ['reference' => 'catalog-1', 'reference_label' => 'Catalog'])));

        $this->assertInstanceOf(Subscription::class, $persisted[0]);
        $this->assertSame('catalog-1', $persisted[0]->getReference());
        $this->assertSame('Catalog', $persisted[0]->getReferenceLabel());
    }

    // Only the running, non-test subscriptions of a reference count, whoever pays them
    public function testCountForReadsTheRunningOnesOfAReference(): void
    {
        $repository = $this->createStub(SubscriptionRepository::class);
        $repository->method('findByReference')->willReturnCallback(static fn (string $offer, string $reference): array => 'catalog-1' === $reference ? [
            new Subscription('stripe', 'sub_1', 'cus_1', $offer, SubscriptionInterval::Month, 200, 'EUR')->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+1 month'), false),
            new Subscription('stripe', 'sub_2', 'cus_2', $offer, SubscriptionInterval::Month, 200, 'EUR')->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+1 month'), false),
            new Subscription('stripe', 'sub_3', 'cus_1', $offer, SubscriptionInterval::Month, 200, 'EUR', true)->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+1 month'), false),
            new Subscription('stripe', 'sub_4', 'cus_1', $offer, SubscriptionInterval::Month, 200, 'EUR')->sync(SubscriptionStatus::Canceled, new \DateTimeImmutable('-1 day'), false),
        ] : []);

        $service = $this->service(repository: $repository);

        $this->assertSame(2, $service->countFor('item-3', 'catalog-1'));
        $this->assertSame(0, $service->countFor('item-3', 'catalog-2'));
    }

    // A thing already paid for opens no second checkout of the same offer, whoever asks
    public function testAReferenceAlreadyPaidRefusesASecondSubscription(): void
    {
        $repository = $this->createStub(SubscriptionRepository::class);
        $repository->method('findByReference')->willReturn([
            new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Month, 900, 'EUR')->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+1 month'), false)->setReference('catalog-1'),
        ]);

        $this->expectException(\InvalidArgumentException::class);

        $this->service(repository: $repository, gateway: $this->checkoutGateway())->subscribe($this->member(), 'item-1@example.test', 'item-1', SubscriptionInterval::Month, 'fr', 'https://example.test/ok', 'https://example.test/back', 'catalog-1', 'Catalog');
    }

    // A repeatable offer is taken out again for the same thing, the reference and its name carried to the provider
    public function testARepeatableOfferIsTakenOutAgainForAReference(): void
    {
        $repository = $this->createStub(SubscriptionRepository::class);
        $repository->method('findByReference')->willReturn([
            new Subscription('stripe', 'sub_1', 'cus_1', 'item-3', SubscriptionInterval::Month, 200, 'EUR')->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+1 month'), false),
        ]);
        $requests = [];
        $gateway = $this->checkoutGateway($requests);

        $url = $this->service(repository: $repository, gateway: $gateway)->subscribe($this->member(), 'item-1@example.test', 'item-3', SubscriptionInterval::Month, 'fr', 'https://example.test/ok', 'https://example.test/back', 'catalog-1', 'Catalog');

        $this->assertSame('https://example.test/checkout', $url);
        $this->assertSame('catalog-1', $requests[0]->metadata['reference']);
        $this->assertSame('Catalog', $requests[0]->metadata['reference_label']);
    }

    // A reference the provider's metadata could not carry as it is opens no checkout
    public function testAMalformedReferenceIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->service(gateway: $this->checkoutGateway())->subscribe($this->member(), 'item-1@example.test', 'item-3', SubscriptionInterval::Month, 'fr', 'https://example.test/ok', 'https://example.test/back', '../catalog');
    }

    // A signed-in member
    private function member(): UserInterface
    {
        $user = $this->createStub(UserInterface::class);
        $user->method('getId')->willReturn(1);

        return $user;
    }

    // A provider opening a checkout, the requests it was given kept
    /** @param list<SubscriptionCheckoutRequest> $requests */
    private function checkoutGateway(array &$requests = []): SubscriptionGatewayInterface
    {
        $gateway = $this->createStub(SubscriptionGatewayInterface::class);
        $gateway->method('getSlug')->willReturn('stripe');
        $gateway->method('isConfigured')->willReturn(true);
        $gateway->method('createSubscriptionCheckout')->willReturnCallback(static function (SubscriptionCheckoutRequest $request) use (&$requests): CheckoutSession {
            $requests[] = $request;

            return new CheckoutSession('https://example.test/checkout');
        });

        return $gateway;
    }

    // An account deleted ends its subscriptions at once at the provider
    public function testAnAccountDeletedEndsItsSubscriptions(): void
    {
        $subscription = new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Year, 9000, 'EUR');
        $repository = $this->createStub(SubscriptionRepository::class);
        $repository->method('findNotCanceledOf')->willReturn([$subscription]);

        $gateway = $this->createMock(SubscriptionGatewayInterface::class);
        $gateway->method('getSlug')->willReturn('stripe');
        $gateway->expects($this->once())->method('cancelSubscription')->with('sub_1', false)->willReturn($this->state('canceled'));

        $this->service(repository: $repository, gateway: $gateway)->cancelAllOf($this->createStub(UserInterface::class));

        $this->assertSame(SubscriptionStatus::Canceled, $subscription->getStatus());
    }

    // A subscription taken out in a store is stopped there by the member: an account deleted only forgets its address, no provider being asked
    public function testAnAccountDeletedLeavesAStoreSubscriptionToTheStore(): void
    {
        $subscription = new Subscription('apple', '1000', 'token', 'item-1', SubscriptionInterval::Year, 9000, 'EUR')->setEmail('item-1@example.test');
        $repository = $this->createStub(SubscriptionRepository::class);
        $repository->method('findNotCanceledOf')->willReturn([$subscription]);
        $gateway = $this->createMock(SubscriptionGatewayInterface::class);
        $gateway->method('getSlug')->willReturn('stripe');
        $gateway->expects($this->never())->method('cancelSubscription');

        $this->service(repository: $repository, gateway: $gateway, stores: [$this->store('apple')])->cancelAllOf($this->createStub(UserInterface::class));

        $this->assertNull($subscription->getEmail());
    }

    // A store reminds its own subscribers of a renewal: no notice goes from here
    public function testAStoreSubscriptionGetsNoRenewalNotice(): void
    {
        $subscription = new Subscription('google', 'token.1', 'token', 'item-1', SubscriptionInterval::Year, 9000, 'EUR')->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+20 days'), false);
        $repository = $this->createStub(SubscriptionRepository::class);
        $repository->method('findToNotifyRenewal')->willReturn([$subscription]);
        $emailSender = $this->createMock(SubscriptionEmailSender::class);
        $emailSender->expects($this->never())->method('renewalNotice');

        $this->assertSame(0, $this->service(repository: $repository, emailSender: $emailSender, stores: [$this->store('google')])->notifyRenewals(new \DateTimeImmutable()));
    }

    private function store(string $slug): InAppStoreInterface
    {
        $store = $this->createStub(InAppStoreInterface::class);
        $store->method('getSlug')->willReturn($slug);

        return $store;
    }

    // A renewal notice sent stamps the period it was sent for and is flushed at once; one that did not leave is tried again next pass
    public function testARenewalNoticeSentIsStampedOncePerPeriod(): void
    {
        $periodEnd = new \DateTimeImmutable('+20 days');
        $sent = new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Year, 9000, 'EUR')->sync(SubscriptionStatus::Active, $periodEnd, false);
        $failed = new Subscription('stripe', 'sub_2', 'cus_1', 'item-1', SubscriptionInterval::Year, 9000, 'EUR')->sync(SubscriptionStatus::Active, $periodEnd, false);
        // Asked six weeks ahead, inside the one to three months art. L 215-1 allows whatever day the pass runs
        $repository = $this->createMock(SubscriptionRepository::class);
        $repository->expects($this->once())->method('findToNotifyRenewal')->with($this->isInstanceOf(\DateTimeImmutable::class), 45)->willReturn([$sent, $failed]);

        $emailSender = $this->createStub(SubscriptionEmailSender::class);
        $emailSender->method('renewalNotice')->willReturnCallback(static fn (Subscription $subscription): bool => $subscription === $sent);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');

        $this->assertSame(1, $this->service(repository: $repository, emailSender: $emailSender, entityManager: $entityManager)->notifyRenewals(new \DateTimeImmutable()));
        $this->assertSame($periodEnd, $sent->getRenewalNotified());
        $this->assertNull($failed->getRenewalNotified());
    }

    // Subscriptions are on sale once an offer is declared and a provider able to charge one holds its keys
    public function testSubscriptionsAreAvailableWithAnOfferAndAProviderSetUp(): void
    {
        $gateway = $this->createStub(SubscriptionGatewayInterface::class);
        $gateway->method('getSlug')->willReturn('stripe');
        $gateway->method('isConfigured')->willReturn(true);

        $this->assertTrue($this->service(gateway: $gateway)->isAvailable());
        $this->assertFalse($this->service()->isAvailable());
    }

    // Moved to another offer, the row follows what the provider answered: offer, period, price, renewal and the waiver given again
    public function testAChangeOfOfferIsWrittenOverTheRow(): void
    {
        $requests = [];
        $subscription = $this->running();

        $this->service(gateway: $this->changingGateway($requests))->change($subscription, 'item-5', SubscriptionInterval::Month);

        $this->assertSame(1500, $requests[0]->amount);
        $this->assertSame('EUR', $requests[0]->currency);
        $this->assertSame(['offer' => 'item-5', 'interval' => 'month', 'amount' => '1500'], $requests[0]->metadata);
        $this->assertSame('item-5', $subscription->getOffer());
        $this->assertSame(SubscriptionInterval::Month, $subscription->getInterval());
        $this->assertSame(1500, $subscription->getAmount());
        $this->assertNotNull($subscription->getWithdrawalWaived());
    }

    // The same offer by another period is a change too
    public function testThePeriodAloneMayChange(): void
    {
        $subscription = $this->running();

        $this->service(gateway: $this->changingGateway())->change($subscription, 'item-1', SubscriptionInterval::Month);

        $this->assertSame('item-1', $subscription->getOffer());
        $this->assertSame(900, $subscription->getAmount());
    }

    // The amount shown before is the provider's, nothing being moved for it
    public function testAPreviewMovesNothing(): void
    {
        $subscription = $this->running();

        $this->assertSame(600, $this->service(gateway: $this->changingGateway())->previewChange($subscription, 'item-5', SubscriptionInterval::Month));
        $this->assertSame('item-1', $subscription->getOffer());
    }

    // Refused before the provider is asked: an unknown offer, a period not sold, a repeatable offer, the plan it is on
    #[DataProvider('refusedChanges')]
    public function testAChangeNotSoldIsRefused(string $offer, SubscriptionInterval $interval): void
    {
        $gateway = $this->createMock(ChangeableSubscriptionGatewayInterface::class);
        $gateway->method('getSlug')->willReturn('stripe');
        $gateway->expects($this->never())->method('changeSubscription');

        $this->expectException(\InvalidArgumentException::class);
        $this->service(gateway: $gateway)->change($this->running(), $offer, $interval);
    }

    /** @return iterable<string, array{string, SubscriptionInterval}> */
    public static function refusedChanges(): iterable
    {
        yield 'unknown offer' => ['item-9', SubscriptionInterval::Month];
        yield 'period not sold' => ['item-5', SubscriptionInterval::Year];
        yield 'repeatable offer' => ['item-3', SubscriptionInterval::Month];
        yield 'the plan it is on' => ['item-1', SubscriptionInterval::Year];
    }

    // A subscription that ended is taken out anew, not moved
    public function testAnEndedSubscriptionIsNotMoved(): void
    {
        $subscription = $this->running()->sync(SubscriptionStatus::Canceled, new \DateTimeImmutable('-1 day'), false);

        $this->expectException(\InvalidArgumentException::class);
        $this->service(gateway: $this->changingGateway())->change($subscription, 'item-5', SubscriptionInterval::Month);
    }

    // A renewal left unpaid is not credited toward another offer
    public function testAPastDueSubscriptionIsNotMoved(): void
    {
        $subscription = $this->running()->sync(SubscriptionStatus::PastDue, new \DateTimeImmutable('+1 month'), false);

        $this->expectException(\InvalidArgumentException::class);
        $this->service(gateway: $this->changingGateway())->change($subscription, 'item-5', SubscriptionInterval::Month);
    }

    // An offer another subscription opens already for the same thing would be paid twice
    public function testAnOfferHeldAlreadyForTheSameThingIsRefused(): void
    {
        $held = new Subscription('stripe', 'sub_2', 'cus_2', 'item-5', SubscriptionInterval::Month, 1500, 'EUR')
            ->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+1 month'), false)->setReference('catalog-1');
        $repository = $this->createStub(SubscriptionRepository::class);
        $repository->method('findByReference')->willReturn([$held]);

        $this->expectException(\InvalidArgumentException::class);
        $this->service(repository: $repository, gateway: $this->changingGateway())->change($this->running()->setReference('catalog-1'), 'item-5', SubscriptionInterval::Month);
    }

    // A provider charging on a cadence without moving a subscription says so
    public function testAProviderMovingNoneIsUnavailable(): void
    {
        $this->expectException(PaymentUnavailableException::class);
        $this->service(gateway: $this->checkoutGateway())->previewChange($this->running(), 'item-5', SubscriptionInterval::Month);
    }

    // The notification of a change arriving first moves the row as well
    public function testANotificationCarriesTheChange(): void
    {
        $subscription = $this->running();
        $repository = $this->createStub(SubscriptionRepository::class);
        $repository->method('findOneByGatewayId')->willReturn($subscription);

        $this->service(repository: $repository)->apply(new SubscriptionNotification($this->state('active', ['offer' => 'item-5', 'interval' => 'month', 'amount' => '1500'])));

        $this->assertSame('item-5', $subscription->getOffer());
        $this->assertSame(1500, $subscription->getAmount());
    }

    // The waiver ticked charges at once; left unticked, the start is put off past the 14 days. The site's own metadata travels along, never over the bundle's
    public function testTheStartIsPutOffWithoutTheWaiver(): void
    {
        $requests = [];
        $service = $this->service(gateway: $this->checkoutGateway($requests));
        foreach ([true, false] as $startNow) {
            $service->subscribe($this->member(), 'item-1@example.test', 'item-1', SubscriptionInterval::Year, 'fr', 'https://example.test/ok', 'https://example.test/back', startNow: $startNow, metadata: ['catalog' => 'one', 'offer' => 'item-9']);
        }
        [$now, $later] = $requests;

        $this->assertNull($now->startsAt);
        $this->assertSame('', $now->metadata['starts_at']);
        $this->assertNotSame('', $now->metadata['withdrawal_waived']);

        $this->assertNotNull($later->startsAt);
        $this->assertGreaterThan(new \DateTimeImmutable('+14 days'), $later->startsAt);
        $this->assertSame((string) $later->startsAt->getTimestamp(), $later->metadata['starts_at']);
        $this->assertSame('', $later->metadata['withdrawal_waived']);
        $this->assertSame('one', $later->metadata['catalog']);
        $this->assertSame('item-1', $later->metadata['offer']);
    }

    // One waiting for its start is not taken out a second time, though it opens nothing yet
    public function testAWaitingSubscriptionIsNotTakenOutTwice(): void
    {
        $waiting = $this->waiting();
        $repository = $this->createStub(SubscriptionRepository::class);
        $repository->method('findByUser')->willReturn([$waiting]);
        $service = $this->service(repository: $repository, gateway: $this->checkoutGateway());

        $this->assertFalse($service->isSubscribed($this->member(), 'item-1'));
        $this->assertSame([], $service->activeOffers($this->member()));
        $this->assertTrue($service->hasRunning($this->member()));

        $this->expectException(\InvalidArgumentException::class);
        $service->subscribe($this->member(), 'item-1@example.test', 'item-1', SubscriptionInterval::Year, 'fr', 'https://example.test/ok', 'https://example.test/back');
    }

    // A change is charged at once, which one waiting for its start has not agreed to
    public function testAWaitingSubscriptionIsNotMoved(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service(gateway: $this->changingGateway())->change($this->waiting(), 'item-5', SubscriptionInterval::Month);
    }

    // Given up before its start, it ends at once and its member is told, a double click asking nothing more
    public function testAWaitingSubscriptionIsCanceledAtOnce(): void
    {
        $gateway = $this->createMock(SubscriptionGatewayInterface::class);
        $gateway->method('getSlug')->willReturn('stripe');
        $gateway->expects($this->once())->method('cancelSubscription')->with('sub_1', false)->willReturn($this->state('canceled'));
        $emailSender = $this->createMock(SubscriptionEmailSender::class);
        $emailSender->expects($this->once())->method('canceled');
        $subscription = $this->waiting();

        $service = $this->service(emailSender: $emailSender, gateway: $gateway);
        $service->cancel($subscription);
        $service->cancel($subscription);

        $this->assertSame(SubscriptionStatus::Canceled, $subscription->getStatus());
    }

    // A running one keeps the period paid, its end told when it comes
    public function testARunningSubscriptionStopsAtTheEndOfItsPeriod(): void
    {
        $gateway = $this->createMock(SubscriptionGatewayInterface::class);
        $gateway->method('getSlug')->willReturn('stripe');
        $gateway->expects($this->once())->method('cancelSubscription')->with('sub_1', true)->willReturn($this->state('active'));
        $emailSender = $this->createMock(SubscriptionEmailSender::class);
        $emailSender->expects($this->never())->method('canceled');

        $this->service(emailSender: $emailSender, gateway: $gateway)->cancel($this->running());
    }

    // The site is told once of a subscription confirmed, with what it gave at checkout, and the member of a start put off
    public function testAConfirmationIsToldOnce(): void
    {
        $persisted = null;
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted = $entity;
        });
        $repository = $this->createStub(SubscriptionRepository::class);
        $repository->method('findOneByGatewayId')->willReturnCallback(static function () use (&$persisted): ?Subscription {
            return $persisted;
        });
        $emailSender = $this->createMock(SubscriptionEmailSender::class);
        $emailSender->expects($this->once())->method('deferred');
        $shopNotifier = $this->createMock(ShopNotifierInterface::class);
        $shopNotifier->expects($this->once())->method('subscriptionTaken');
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->expects($this->once())->method('dispatch')
            ->with($this->callback(static fn (object $event): bool => $event instanceof SubscriptionConfirmedEvent && 'one' === $event->metadata['catalog'] && $event->subscription->isWaiting()))
            ->willReturnArgument(0);

        $service = $this->service(repository: $repository, emailSender: $emailSender, entityManager: $entityManager, eventDispatcher: $dispatcher, shopNotifier: $shopNotifier);
        $notification = new SubscriptionNotification($this->state('active', ['catalog' => 'one', 'withdrawal_waived' => '', 'starts_at' => (string) (time() + 86400)]));
        $service->apply(new SubscriptionNotification($this->state('incomplete', ['withdrawal_waived' => '', 'starts_at' => (string) (time() + 86400)])));
        $service->apply($notification);
        $service->apply($notification);
    }

    // What the site creates failing, nothing is kept and the provider is left to send it again
    public function testAFailingListenerRollsTheConfirmationBack(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('beginTransaction');
        $entityManager->expects($this->once())->method('rollback');
        $entityManager->expects($this->never())->method('commit');
        $dispatcher = $this->createStub(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willThrowException(new \RuntimeException('down'));

        $this->expectException(\RuntimeException::class);
        $this->service(entityManager: $entityManager, eventDispatcher: $dispatcher)->apply(new SubscriptionNotification($this->state('active')));
    }

    // Back from the checkout, a member's own subscription is written at once, another's never
    #[TestWith(['1', 1])]
    #[TestWith(['2', 0])]
    #[TestWith(['', 0])]
    public function testAReturnConfirmsTheMembersOwnSubscription(string $holder, int $written): void
    {
        $gateway = $this->createStub(ReturnAwareSubscriptionGatewayInterface::class);
        $gateway->method('getSlug')->willReturn('stripe');
        $gateway->method('isConfigured')->willReturn(true);
        $gateway->method('readSubscriptionReturn')->willReturn(new SubscriptionNotification($this->state('active', ['user' => $holder])));
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->exactly($written))->method('persist');

        $this->service(entityManager: $entityManager, gateway: $gateway)->confirmReturn(new Request(), $this->member());
    }

    // The provider out of reach, the member still gets their page and the webhook confirms
    public function testAReturnTheProviderFailsIsLeftToTheWebhook(): void
    {
        $gateway = $this->createStub(ReturnAwareSubscriptionGatewayInterface::class);
        $gateway->method('getSlug')->willReturn('stripe');
        $gateway->method('isConfigured')->willReturn(true);
        $gateway->method('readSubscriptionReturn')->willThrowException(new \RuntimeException('down'));
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');

        $this->service(entityManager: $entityManager, gateway: $gateway)->confirmReturn(new Request(), $this->member());
    }

    // Days given stack on the provider's own date, the row following and the reference kept beside those already counted
    public function testDaysGivenPutTheNextChargeOff(): void
    {
        $calls = [];
        $subscription = $this->running();
        $end = time() + 30 * 86400;

        $this->assertTrue($this->service(gateway: $this->postponingGateway($calls, $end, 'item-1'))->postpone($subscription, 30, 'item-2'));

        $this->assertSame([[$end + 30 * 86400, ['postponed' => 'item-1,item-2']]], $calls);
        $this->assertSame($end + 30 * 86400, $subscription->getPeriodEnd()?->getTimestamp());
        $this->assertSame(SubscriptionStatus::Trialing, $subscription->getStatus());
    }

    // The same reference sent again counts once, and still answers that it is done
    public function testTheSameReferenceCountsOnce(): void
    {
        $calls = [];

        $this->assertTrue($this->service(gateway: $this->postponingGateway($calls, time() + 86400, 'item-1,item-2'))->postpone($this->running(), 30, 'item-2'));
        $this->assertSame([], $calls);
    }

    // Days taken back never charge before tomorrow
    public function testDaysTakenBackStopAtTomorrow(): void
    {
        $calls = [];

        $this->service(gateway: $this->postponingGateway($calls, time() + 10 * 86400))->postpone($this->running(), -30, 'item-1');

        $this->assertEqualsWithDelta(time() + 86400, $calls[0][0], 5);
    }

    // Further than the provider accepts, or no longer run by it, the days wait: false, and nothing is asked
    #[TestWith(['active', 700])]
    #[TestWith(['past_due', 30])]
    #[TestWith(['canceled', 30])]
    public function testWhatCannotBePutOffIsLeftAlone(string $status, int $days): void
    {
        $calls = [];

        $this->assertFalse($this->service(gateway: $this->postponingGateway($calls, time() + 30 * 86400, status: $status))->postpone($this->running(), $days, 'item-1'));
        $this->assertSame([], $calls);
    }

    // The metadata full, the oldest references leave first and the new one is kept
    public function testTheOldestReferencesLeaveAFullMetadata(): void
    {
        $calls = [];
        $references = array_map(static fn (int $number): string => sprintf('202612-AB-%05d', $number), range(1, 31));

        $this->service(gateway: $this->postponingGateway($calls, time() + 86400, implode(',', $references)))->postpone($this->running(), 1, '202612-AB-99999');

        $kept = $calls[0][1]['postponed'];
        $this->assertLessThanOrEqual(500, \strlen($kept));
        $this->assertStringEndsWith(',202612-AB-99999', $kept);
        $this->assertStringNotContainsString('202612-AB-00001', $kept);
    }

    // A reference is written in a list the provider keeps: one breaking it is refused
    public function testDaysOfAMalformedReferenceAreRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service()->postpone($this->running(), 30, 'item-1,item-2');
    }

    // Neither a store nor a provider unable to, nor a subscription waiting, ended or behind on its payment
    public function testOnlyARunningSubscriptionIsPostponable(): void
    {
        $calls = [];
        $service = $this->service(gateway: $this->postponingGateway($calls, time()));
        $store = new Subscription('apple', '1000', 'token', 'item-1', SubscriptionInterval::Year, 9000, 'EUR')->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+1 month'), false);

        $this->assertTrue($service->isPostponable($this->running()));
        $this->assertTrue($service->isPostponable($this->paidAhead()));
        $this->assertFalse($service->isPostponable($store));
        $this->assertFalse($service->isPostponable($this->waiting()));
        $this->assertFalse($service->isPostponable($this->running()->sync(SubscriptionStatus::PastDue, new \DateTimeImmutable('+1 month'), false)));
        $this->assertFalse($service->isPostponable($this->running()->sync(SubscriptionStatus::Canceled, new \DateTimeImmutable('+1 month'), false)));
        $this->assertFalse($this->service(gateway: $this->changingGateway())->isPostponable($this->running()));
    }

    // Days taken back bring the start and the first charge forward, the member being written the new day unless they stopped it
    #[TestWith([false])]
    #[TestWith([true])]
    public function testAStartIsBroughtForward(bool $stopped): void
    {
        $calls = [];
        $subscription = $this->waitingForPaidTime();
        $target = new \DateTimeImmutable('+40 days');
        $emailSender = $this->createMock(SubscriptionEmailSender::class);
        $emailSender->expects($this->exactly($stopped ? 0 : 1))->method('deferred')->with($subscription);

        $this->assertTrue($this->service(emailSender: $emailSender, gateway: $this->waitingGateway($calls, time() + 100 * 86400, stopped: $stopped))->bringForward($subscription, $target));

        $this->assertSame([[$target->getTimestamp(), ['starts_at' => (string) $target->getTimestamp()]]], $calls);
        $this->assertSame($target->getTimestamp(), $subscription->getStartsAt()?->getTimestamp());
        $this->assertSame($target->getTimestamp(), $subscription->getPeriodEnd()?->getTimestamp());
    }

    // Never before tomorrow, nor before the end of a right of withdrawal the member kept
    public function testAStartIsNeverBroughtForwardTooEarly(): void
    {
        $calls = [];
        $gateway = $this->waitingGateway($calls, time() + 100 * 86400);

        $this->service(gateway: $gateway)->bringForward($this->waitingForPaidTime(), new \DateTimeImmutable('-1 day'));
        $kept = $this->waitingForPaidTime()->setWithdrawalWaived(null);
        $this->service(gateway: $gateway)->bringForward($kept, new \DateTimeImmutable('+2 days'));

        $this->assertEqualsWithDelta(time() + 86400, $calls[0][0], 5);
        $this->assertSame(WithdrawalPeriod::endOf($kept->getCreation())->getTimestamp(), $calls[1][0]);
    }

    // Asked for a day no earlier, or starting within the day, it stays where it is and nobody is written to
    #[TestWith([10, '+10 days'])]
    #[TestWith([10, '+20 days'])]
    #[TestWith([0.25, '-1 day'])]
    public function testAStartIsNeverPutOffByBringingItForward(float $days, string $target): void
    {
        $calls = [];
        $emailSender = $this->createMock(SubscriptionEmailSender::class);
        $emailSender->expects($this->never())->method('deferred');

        $this->assertTrue($this->service(emailSender: $emailSender, gateway: $this->waitingGateway($calls, time() + (int) ($days * 86400)))->bringForward($this->waitingForPaidTime(), new \DateTimeImmutable($target)));
        $this->assertSame([], $calls);
    }

    // Moved at the provider by a call whose transaction was undone here, the row follows it on the next try, started since or not
    #[TestWith(['trialing', 40])]
    #[TestWith(['active', -1])]
    public function testARowLeftBehindFollowsTheProvider(string $status, int $days): void
    {
        $calls = [];
        $start = time() + $days * 86400;
        $subscription = $this->waitingForPaidTime();

        $this->assertTrue($this->service(gateway: $this->waitingGateway($calls, 'active' === $status ? time() + 364 * 86400 : $start, $status, $start))->bringForward($subscription, new \DateTimeImmutable('+40 days')));

        $this->assertSame([], $calls);
        $this->assertSame($start, $subscription->getStartsAt()?->getTimestamp());
    }

    // A start put off by the right of withdrawal alone, a subscription ended or started, a provider unable to: nothing is asked
    public function testOnlyAStartWaitingForPaidTimeIsBroughtForward(): void
    {
        $calls = [];
        $target = new \DateTimeImmutable('+2 days');

        foreach (['active', 'canceled'] as $status) {
            $this->assertFalse($this->service(gateway: $this->waitingGateway($calls, time() + 100 * 86400, $status))->bringForward($this->waitingForPaidTime(), $target));
        }
        $this->assertFalse($this->service(gateway: $this->waitingGateway($calls, time() + 100 * 86400))->bringForward($this->running(), $target));
        $this->assertFalse($this->service(gateway: $this->changingGateway())->bringForward($this->waitingForPaidTime(), $target));
        $this->assertSame([], $calls);
    }

    // Time paid ahead moves to a dearer offer at its worth, twice the price halving the days, and nothing is charged
    public function testPaidDaysFollowToADearerOffer(): void
    {
        $requests = [];
        $subscription = $this->paidAhead();
        $service = $this->service(gateway: $this->changingGateway($requests));

        $this->assertSame(0, $service->previewChange($subscription, 'item-5', SubscriptionInterval::Month));
        $this->assertEqualsWithDelta(time() + 50 * 86400, $service->changeDate($subscription, 'item-5', SubscriptionInterval::Month)?->getTimestamp(), 5);

        $service->change($subscription, 'item-5', SubscriptionInterval::Month);
        $this->assertEqualsWithDelta(time() + 50 * 86400, $requests[0]->chargeAt, 5);
    }

    // Another period of the same offer keeps the day of the next charge
    public function testAnotherPeriodKeepsThePaidDays(): void
    {
        $subscription = $this->paidAhead();

        $this->assertEquals($subscription->getPeriodEnd()?->getTimestamp(), $this->service()->changeDate($subscription, 'item-1', SubscriptionInterval::Month)?->getTimestamp());
    }

    // A cheaper offer waits for the days paid to run out, and only for them
    public function testACheaperOfferWaitsForThePaidDays(): void
    {
        $dearer = new Subscription('stripe', 'sub_1', 'cus_1', 'item-5', SubscriptionInterval::Month, 1500, 'EUR');
        $item = new SubscriptionOffer('item-1', ['fr' => 'Item'], 900, 9000);
        $service = $this->service();

        $this->assertFalse($service->waitsForPaidDays($dearer->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+1 month'), false), $item));
        $this->assertNull($service->changeDate($dearer, 'item-1', SubscriptionInterval::Year));
        $this->assertTrue($service->waitsForPaidDays($dearer->sync(SubscriptionStatus::Trialing, new \DateTimeImmutable('+1 month'), false), $item));

        $this->expectException(\InvalidArgumentException::class);
        $service->changeDate($dearer, 'item-1', SubscriptionInterval::Year);
    }

    // Time the site already sold puts the first charge off to its end, whether the waiver is ticked or not, the withdrawal period winning when it ends later and the provider's 48 hours being kept
    #[TestWith([true, 100, 100])]
    #[TestWith([false, 100, 100])]
    #[TestWith([true, 1, 2])]
    public function testTimeAlreadySoldPutsTheStartOff(bool $startNow, int $sold, int $expected): void
    {
        $request = $this->opened($startNow, static fn (SubscriptionOpeningEvent $event) => $event->startAt(new \DateTimeImmutable('+' . $sold . ' days')));

        $this->assertTrue($request->prepaid);
        $this->assertEqualsWithDelta(time() + $expected * 86400, $request->startsAt?->getTimestamp(), 2 * 3600);
        $this->assertSame((string) $request->startsAt?->getTimestamp(), $request->metadata['starts_at']);
    }

    // Ending before the withdrawal period, or already over, it changes nothing
    #[TestWith([false, 5])]
    #[TestWith([true, -5])]
    public function testTimeEndingSoonerChangesNothing(bool $startNow, int $days): void
    {
        $request = $this->opened($startNow, static fn (SubscriptionOpeningEvent $event) => $event->startAt(new \DateTimeImmutable($days . ' days')));

        $this->assertFalse($request->prepaid);
        $this->assertSame($startNow, null === $request->startsAt);
    }

    // The latest of the days asked for wins
    public function testTheLatestStartWins(): void
    {
        $request = $this->opened(true, static function (SubscriptionOpeningEvent $event): void {
            $event->startAt(new \DateTimeImmutable('+90 days'));
            $event->startAt(new \DateTimeImmutable('+30 days'));
        });

        $this->assertGreaterThan(new \DateTimeImmutable('+89 days'), $request->startsAt);
    }

    // The checkout opened while a site listens to its opening
    private function opened(bool $startNow, \Closure $listener): SubscriptionCheckoutRequest
    {
        $requests = [];
        $dispatcher = $this->createStub(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnCallback(static function (object $event) use ($listener): object {
            if ($event instanceof SubscriptionOpeningEvent) {
                $listener($event);
            }

            return $event;
        });
        $this->service(gateway: $this->checkoutGateway($requests), eventDispatcher: $dispatcher)->subscribe($this->member(), 'item-1@example.test', 'item-1', SubscriptionInterval::Year, 'fr', 'https://example.test/ok', 'https://example.test/back', startNow: $startNow);

        return $requests[0];
    }

    // A subscription to "item-1" whose next charge was put off a hundred days away
    private function paidAhead(): Subscription
    {
        return $this->running()->sync(SubscriptionStatus::Trialing, new \DateTimeImmutable('+100 days'), false);
    }

    // A provider putting charges off, its subscription ending on $end, each day asked for kept with its metadata
    /**
     * @param list<array{int, array<string, string>}> $calls
     * @param array<string, string>                   $metadata
     */
    private function postponingGateway(array &$calls, int $end, string $postponed = '', string $status = 'active', array $metadata = [], bool $stopped = false): PostponableSubscriptionGatewayInterface
    {
        $metadata += ['postponed' => $postponed] + $this->state($status)->metadata;
        $gateway = $this->createStub(PostponableSubscriptionGatewayInterface::class);
        $gateway->method('getSlug')->willReturn('stripe');
        $gateway->method('readSubscription')->willReturn(new SubscriptionState('stripe', 'sub_1', 'cus_1', $status, $end, $stopped, $metadata));
        $gateway->method('postponeSubscription')->willReturnCallback(static function (string $id, int $chargeAt, array $sent) use (&$calls, $metadata, $stopped): SubscriptionState {
            $calls[] = [$chargeAt, $sent];

            return new SubscriptionState('stripe', 'sub_1', 'cus_1', 'trialing', $chargeAt, $stopped, $sent + $metadata);
        });

        return $gateway;
    }

    // The provider of a start put off by paid time, its metadata naming the day
    /** @param list<array{int, array<string, string>}> $calls */
    private function waitingGateway(array &$calls, int $end, string $status = 'trialing', ?int $start = null, bool $stopped = false): PostponableSubscriptionGatewayInterface
    {
        return $this->postponingGateway($calls, $end, status: $status, metadata: ['starts_at' => (string) ($start ?? $end)], stopped: $stopped);
    }

    // A yearly subscription to "item-1" starting when the time paid ahead ends, its right of withdrawal waived
    private function waitingForPaidTime(): Subscription
    {
        $start = new \DateTimeImmutable('+100 days');

        return $this->running()->sync(SubscriptionStatus::Trialing, $start, false)->setStartsAt($start)->setWithdrawalWaived(new \DateTimeImmutable());
    }

    // A yearly subscription to "item-1" whose member kept their right of withdrawal
    private function waiting(): Subscription
    {
        $start = new \DateTimeImmutable('+14 days');

        return $this->running()->sync(SubscriptionStatus::Active, $start, false)->setStartsAt($start);
    }

    // A running yearly subscription to "item-1"
    private function running(): Subscription
    {
        return new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Year, 9000, 'EUR')
            ->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+1 month'), false);
    }

    // A provider moving subscriptions, answering the metadata it was sent and keeping each request
    /** @param list<SubscriptionChangeRequest> $requests */
    private function changingGateway(array &$requests = []): ChangeableSubscriptionGatewayInterface
    {
        $gateway = $this->createStub(ChangeableSubscriptionGatewayInterface::class);
        $gateway->method('getSlug')->willReturn('stripe');
        $gateway->method('previewSubscriptionChange')->willReturn(600);
        $gateway->method('changeSubscription')->willReturnCallback(function (string $id, SubscriptionChangeRequest $request) use (&$requests): SubscriptionState {
            $requests[] = $request;

            return $this->state('active', $request->metadata);
        });

        return $gateway;
    }

    /** @param array<string, string> $metadata */
    private function state(string $status, array $metadata = []): SubscriptionState
    {
        return new SubscriptionState('stripe', 'sub_1', 'cus_1', $status, time() + 86400, false, $metadata + [
            'offer' => 'item-1',
            'interval' => 'year',
            'user' => '',
            'email' => 'item-1@example.test',
            'locale' => 'fr',
            'withdrawal_waived' => (string) time(),
            'test' => '0',
        ]);
    }

    /** @param list<InAppStoreInterface> $stores */
    private function service(
        ?SubscriptionRepository $repository = null,
        ?BasketService $basketService = null,
        ?SubscriptionEmailSender $emailSender = null,
        ?EntityManagerInterface $entityManager = null,
        ?SubscriptionGatewayInterface $gateway = null,
        array $stores = [],
        ?EventDispatcherInterface $eventDispatcher = null,
        ?ShopNotifierInterface $shopNotifier = null,
    ): SubscriptionService {
        $offers = $this->createStub(SubscriptionOfferProviderInterface::class);
        $offers->method('getSubscriptionOffers')->willReturn([new SubscriptionOffer('item-1', ['fr' => 'Item'], 900, 9000, 20.0), new SubscriptionOffer('item-5', ['fr' => 'Item 5'], 1500, null, 20.0), new SubscriptionOffer('item-3', ['fr' => 'Item'], 200, null, 20.0, [], true)]);

        $config = $this->createStub(ConfigServiceInterface::class);
        $config->method('get')->willReturn('EUR');

        return new SubscriptionService(
            $repository ?? $this->createStub(SubscriptionRepository::class),
            new SubscriptionOfferRegistry([$offers]),
            new PaymentGatewayRegistry(null !== $gateway ? [$gateway] : [], $config),
            $this->createStub(PaymentTestModeInterface::class),
            $basketService ?? $this->createStub(BasketService::class),
            $emailSender ?? $this->createStub(SubscriptionEmailSender::class),
            $entityManager ?? $this->createStub(EntityManagerInterface::class),
            new LockFactory(new InMemoryStore()),
            new NullLogger(),
            $config,
            new InAppStoreRegistry($stores),
            $eventDispatcher ?? $this->createStub(EventDispatcherInterface::class),
            $shopNotifier ?? $this->createStub(ShopNotifierInterface::class),
        );
    }
}
