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
use c975L\PaymentBundle\Contract\CheckoutSession;
use c975L\PaymentBundle\Contract\InAppStoreInterface;
use c975L\PaymentBundle\Contract\SubscriptionCharge;
use c975L\PaymentBundle\Contract\SubscriptionCheckoutRequest;
use c975L\PaymentBundle\Contract\SubscriptionGatewayInterface;
use c975L\PaymentBundle\Contract\SubscriptionNotification;
use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Contract\SubscriptionOfferProviderInterface;
use c975L\PaymentBundle\Contract\SubscriptionPeriod;
use c975L\PaymentBundle\Contract\SubscriptionState;
use c975L\PaymentBundle\Email\SubscriptionEmailSender;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Enum\SubscriptionStatus;
use c975L\PaymentBundle\Registry\InAppStoreRegistry;
use c975L\PaymentBundle\Registry\PaymentGatewayRegistry;
use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;
use c975L\PaymentBundle\Repository\SubscriptionRepository;
use c975L\PaymentBundle\Service\BasketService;
use c975L\PaymentBundle\Service\PaymentTestModeInterface;
use c975L\PaymentBundle\Service\SubscriptionService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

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
            new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Month, 900, 'EUR')->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+1 month'), false),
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
    ): SubscriptionService {
        $offers = $this->createStub(SubscriptionOfferProviderInterface::class);
        $offers->method('getSubscriptionOffers')->willReturn([new SubscriptionOffer('item-1', ['fr' => 'Item'], 900, 9000, 20.0), new SubscriptionOffer('item-3', ['fr' => 'Item'], 200, null, 20.0, [], true)]);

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
        );
    }
}
