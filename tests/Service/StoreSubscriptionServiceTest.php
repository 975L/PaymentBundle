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
use c975L\PaymentBundle\Contract\InAppStoreInterface;
use c975L\PaymentBundle\Contract\StoreSubscriptionInterface;
use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Contract\SubscriptionOfferProviderInterface;
use c975L\PaymentBundle\Contract\SubscriptionState;
use c975L\PaymentBundle\Email\ShopNotifierInterface;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Enum\SubscriptionStatus;
use c975L\PaymentBundle\Exception\InvalidNotificationException;
use c975L\PaymentBundle\Exception\PaymentUnavailableException;
use c975L\PaymentBundle\Registry\InAppProductProviderRegistry;
use c975L\PaymentBundle\Registry\InAppStoreRegistry;
use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;
use c975L\PaymentBundle\Repository\StorePurchaseRepository;
use c975L\PaymentBundle\Repository\SubscriptionRepository;
use c975L\PaymentBundle\Service\InAppPurchaseService;
use c975L\PaymentBundle\Service\StoreSubscriptionService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

// A subscription bought in the app: kept for the member who bought it, as the store holds it, and never an order
class StoreSubscriptionServiceTest extends TestCase
{
    /** @var array<string, Subscription> */
    private array $rows = [];
    private int $acknowledged = 0;

    /** @var list<string> */
    private array $told = [];

    public function testAVerifiedSubscriptionIsKeptForTheMemberAndAcknowledged(): void
    {
        $service = $this->service($this->state('u1'));

        $this->assertTrue($service->verify('google', $this->user(1), 'u1', ['purchaseToken' => 'tok']));
        $row = $this->rows['token.1'];
        $this->assertSame(['google', 'item-1', SubscriptionInterval::Month, 900, 'EUR', SubscriptionStatus::Active, 1], [$row->getGateway(), $row->getOffer(), $row->getInterval(), $row->getAmount(), $row->getCurrency(), $row->getStatus(), $row->getUser()?->getId()]);
        $this->assertSame(1, $this->acknowledged);
    }

    // Told once, a restore and a renewal notified after the end of the period being no new subscription
    public function testTheShopIsToldOnceOfASubscription(): void
    {
        $state = $this->state('u1');
        $service = $this->service($state);
        $service->verify('google', $this->user(1), 'u1', ['purchaseToken' => 'tok']);
        $service->verify('google', $this->user(1), 'u1', ['purchaseToken' => 'tok']);
        $this->rows['token.1']->sync(SubscriptionStatus::Active, new \DateTimeImmutable('-1 hour'), false);
        $service->applyNotification($state);

        $this->assertSame(['token.1'], $this->told);
    }

    // One still pending opens nothing: the shop is told once it is paid
    public function testTheShopIsToldOfAPendingSubscriptionOncePaid(): void
    {
        $this->service($this->state('u1', status: 'incomplete'))->verify('google', $this->user(1), 'u1', ['purchaseToken' => 'tok']);
        $this->assertSame([], $this->told);

        $this->service()->applyNotification($this->state('u1'));
        $this->assertSame(['token.1'], $this->told);
    }

    // The store's test space is said to the shop, nothing being charged there
    public function testTheShopIsToldATestSubscriptionIsOne(): void
    {
        $this->service($this->state('u1', environment: 'sandbox'), 'u1')->verify('google', $this->user(1), 'u1', ['purchaseToken' => 'tok']);

        $this->assertSame(['token.1 test'], $this->told);
    }

    public function testASubscriptionTakenOutUnderAnotherAccountIsRefused(): void
    {
        $this->expectException(InvalidNotificationException::class);

        $this->service($this->state('u2'))->verify('google', $this->user(1), 'u1', ['purchaseToken' => 'tok']);
    }

    // The same proof sent by another member never hands them the subscription
    public function testAnotherMembersSubscriptionIsNotHandedOver(): void
    {
        $this->rows['token.1'] = new Subscription('google', 'token.1', 'uuid', 'item-1', SubscriptionInterval::Month, 900, 'EUR')->setUser($this->user(2));

        $this->assertFalse($this->service($this->state('u1'))->verify('google', $this->user(1), 'u1', ['purchaseToken' => 'tok']));
        $this->assertSame(2, $this->rows['token.1']->getUser()?->getId());
    }

    // A test subscription is kept only for a holder the shop named, the store's reviewer above all
    public function testASandboxSubscriptionIsKeptOnlyForANamedHolder(): void
    {
        $this->assertFalse($this->service($this->state('u1', environment: 'sandbox'))->verify('google', $this->user(1), 'u1', ['purchaseToken' => 'tok']));
        $this->assertSame([], $this->rows);

        $this->assertTrue($this->service($this->state('u1', environment: 'sandbox'), sandboxHolders: 'u1')->verify('google', $this->user(1), 'u1', ['purchaseToken' => 'tok']));
        $this->assertFalse($this->rows['token.1']->isTestMode());
    }

    // A product no offer sells, a one-off product above all, is never kept as a subscription
    public function testAProductNoOfferSellsIsRefused(): void
    {
        $this->expectException(InvalidNotificationException::class);

        $this->service($this->state('u1', product: 'lab.or_401'))->verify('google', $this->user(1), 'u1', ['purchaseToken' => 'tok']);
    }

    public function testAStoreSellingNoSubscriptionCannotVerify(): void
    {
        $this->expectException(PaymentUnavailableException::class);

        $this->service($this->state('u1'))->verify('amazon', $this->user(1), 'u1', []);
    }

    // A switch of period inside the store keeps the subscription, its period and amount following; a later price change leaves its amount alone
    public function testANotificationWritesTheStoresStateOverTheRow(): void
    {
        $this->rows['token.1'] = new Subscription('google', 'token.1', 'uuid', 'item-1', SubscriptionInterval::Month, 900, 'EUR')->setUser($this->user(1));

        $this->service()->applyNotification($this->state('u1', product: 'sub.item_1.year', status: 'canceled'));

        $this->assertSame([SubscriptionInterval::Year, 9000, SubscriptionStatus::Canceled], [$this->rows['token.1']->getInterval(), $this->rows['token.1']->getAmount(), $this->rows['token.1']->getStatus()]);
    }

    // An offer withdrawn from sale leaves its store subscribers' rows following the store, which still charges them
    public function testANotificationOfAnOfferNoLongerSoldStillWritesItsRow(): void
    {
        $this->rows['token.1'] = new Subscription('google', 'token.1', 'uuid', 'item-2', SubscriptionInterval::Month, 900, 'EUR')->setUser($this->user(1));

        $this->service()->applyNotification($this->state('u1', product: 'sub.item_2.month', status: 'canceled'));

        $this->assertSame(['item-2', SubscriptionStatus::Canceled], [$this->rows['token.1']->getOffer(), $this->rows['token.1']->getStatus()]);
    }

    // A notification ahead of the app's verification creates nothing: the verification reads it from the store
    public function testANotificationOfAnUnknownSubscriptionCreatesNothing(): void
    {
        $this->service()->applyNotification($this->state('u1'));

        $this->assertSame([], $this->rows);
    }

    // Google's new token naming the one it replaced: the replaced row stops opening anything
    public function testAReplacedSubscriptionStopsOpening(): void
    {
        $this->rows['token.0'] = new Subscription('google', 'token.0', 'uuid', 'item-1', SubscriptionInterval::Month, 900, 'EUR')->setUser($user = $this->user(1))->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+10 days'), false);

        $this->service($this->state('u1', replaces: 'token.0'))->verify('google', $user, 'u1', ['purchaseToken' => 'tok']);

        $this->assertFalse($this->rows['token.0']->grantsAccess());
    }

    // Bought again from Google Play once expired, outside the app: the new token's row goes to the member of the one it replaces, and is acknowledged here, no app being there to do it
    public function testASubscriptionBoughtAgainInTheStoreGoesToItsMember(): void
    {
        $this->rows['token.0'] = new Subscription('google', 'token.0', 'uuid', 'item-1', SubscriptionInterval::Month, 900, 'EUR')->setUser($this->user(1))->sync(SubscriptionStatus::Canceled, new \DateTimeImmutable('-1 day'), true);

        $this->service()->applyNotification($this->state('u1', replaces: 'token.0'));

        $this->assertSame([1, true], [$this->rows['token.1']->getUser()?->getId(), $this->rows['token.1']->grantsAccess()]);
        $this->assertSame(1, $this->acknowledged);
    }

    // A payment still pending opens nothing and is not acknowledged: Google would take it as delivered
    public function testAPendingSubscriptionIsNotAcknowledged(): void
    {
        $this->assertFalse($this->service($this->state('u1', status: 'incomplete'))->verify('google', $this->user(1), 'u1', ['purchaseToken' => 'tok']));
        $this->assertSame(0, $this->acknowledged);
    }

    // Paid for a reference: the row carries it, and the same proof sent again on a restore finds it
    public function testASubscriptionIsKeptForTheReferenceItWasBoughtFor(): void
    {
        $service = $this->service($this->state('u1', reference: 'catalog-1'));

        $this->assertTrue($service->verify('google', $this->user(1), 'u1', ['purchaseToken' => 'tok'], 'catalog-1', str_repeat('a', 130)));
        $this->assertTrue($service->verify('google', $this->user(1), 'u1', ['purchaseToken' => 'tok'], 'catalog-1', 'Renamed'));
        $this->assertCount(1, $this->rows);
        $this->assertSame(['catalog-1', str_repeat('a', 120)], [$this->rows['token.1']->getReference(), $this->rows['token.1']->getReferenceLabel()]);
    }

    // The token ties the reference: the proof opens no other one, nor the member's own access
    public function testAProofOpensNoOtherReference(): void
    {
        $service = $this->service($this->state('u1', reference: 'catalog-1'));

        foreach (['catalog-2', null] as $reference) {
            try {
                $service->verify('google', $this->user(1), 'u1', ['purchaseToken' => 'tok'], $reference);
                $this->fail('A proof opened another reference');
            } catch (InvalidNotificationException) {
                $this->assertSame([], $this->rows);
            }
        }
    }

    // Apple keeps the same subscription when it is bought again for another reference or by another member: a notification of it waits, the verification moves the row
    public function testASubscriptionBoughtAgainFollowsItsToken(): void
    {
        $this->rows['token.1'] = new Subscription('google', 'token.1', 'uuid', 'item-1', SubscriptionInterval::Month, 900, 'EUR')->setUser($this->user(1))->setReference('catalog-1')->setReferenceLabel('Catalog');
        $row = $this->rows['token.1'];
        $service = $this->service($this->state('u2', reference: 'catalog-2', customerId: 'uuid-2'));

        $service->applyNotification($this->state('u2', reference: 'catalog-2', customerId: 'uuid-2'));
        $this->assertSame(['catalog-1', false], [$row->getReference(), $row->grantsAccess()]);

        $this->assertTrue($service->verify('google', $this->user(2), 'u2', ['purchaseToken' => 'tok'], 'catalog-2', 'Second'));
        $this->assertSame([2, 'catalog-2', 'Second', 'uuid-2'], [$row->getUser()?->getId(), $row->getReference(), $row->getReferenceLabel(), $row->getGatewayCustomerId()]);
        $this->assertCount(1, $this->rows);
    }

    public function testAMalformedReferenceIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->service()->accountToken('u1', 'catalog 1|2');
    }

    // A notification names no reference: it still writes the row paying for one, and a subscription bought again in the store keeps paying for the same
    public function testANotificationKeepsTheReference(): void
    {
        $this->rows['token.0'] = new Subscription('google', 'token.0', 'uuid', 'item-1', SubscriptionInterval::Month, 900, 'EUR')->setUser($this->user(1))->setReference('catalog-1')->setReferenceLabel('Catalog');
        $service = $this->service();

        $service->applyNotification($this->state('u1', replaces: 'token.0'));
        $service->applyNotification($this->state('u1', status: 'canceled'));

        $row = $this->rows['token.1'];
        $this->assertSame(['catalog-1', 'Catalog', SubscriptionStatus::Canceled], [$row->getReference(), $row->getReferenceLabel(), $row->getStatus()]);
    }

    // The products are every period of every offer, a store id read back to its period
    public function testTheProductsAreEveryPeriodOfEveryOffer(): void
    {
        $service = $this->service();

        $this->assertSame(['sub.item_1.month', 'sub.item_1.year'], array_column(array_map(static fn ($product): array => (array) $product, $service->products()), 'productId'));
        $this->assertSame(SubscriptionInterval::Year, $service->product('sub.item_1.year')?->interval);
        $this->assertNull($service->product('sub.item_2.year'));
    }

    // Who still holds a token when its subscription returns: the member, compared by id
    private function user(int $id): UserInterface
    {
        $user = $this->createStub(UserInterface::class);
        $user->method('getId')->willReturn($id);

        return $user;
    }

    private function state(string $holder, string $product = 'sub.item_1.month', string $status = 'active', string $environment = 'production', string $replaces = '', ?string $reference = null, string $customerId = 'uuid'): SubscriptionState
    {
        return new SubscriptionState('google', 'token.1', $customerId, $status, time() + 86400, false, [
            'product' => $product,
            'account_token' => $this->service()->accountToken($holder, $reference),
            'environment' => $environment,
            'replaces' => $replaces,
        ]);
    }

    private function purchaseService(string $sandboxHolders): InAppPurchaseService
    {
        $config = $this->createStub(ConfigServiceInterface::class);
        $config->method('get')->willReturn($sandboxHolders);

        return new InAppPurchaseService(new InAppStoreRegistry([]), new InAppProductProviderRegistry([]), $this->createStub(StorePurchaseRepository::class), $this->createStub(EntityManagerInterface::class), $config, 'secret', $this->createStub(ShopNotifierInterface::class));
    }

    private function service(?SubscriptionState $answer = null, string $sandboxHolders = ''): StoreSubscriptionService
    {
        $store = $this->createStubForIntersectionOfInterfaces([InAppStoreInterface::class, StoreSubscriptionInterface::class]);
        $store->method('getSlug')->willReturn('google');
        $store->method('isConfigured')->willReturn(true);
        $store->method('verifySubscription')->willReturnCallback(static fn (): SubscriptionState => $answer ?? throw new \LogicException('No answer'));
        $store->method('acknowledgeSubscription')->willReturnCallback(function (): void {
            ++$this->acknowledged;
        });

        $offers = $this->createStub(SubscriptionOfferProviderInterface::class);
        $offers->method('getSubscriptionOffers')->willReturn([new SubscriptionOffer('item-1', ['fr' => 'Item'], 900, 9000)]);

        $repository = $this->createStub(SubscriptionRepository::class);
        $repository->method('findOneByGatewayId')->willReturnCallback(fn (string $gateway, string $id): ?Subscription => $this->rows[$id] ?? null);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(function (object $entity): void {
            if ($entity instanceof Subscription) {
                $this->rows[$entity->getGatewaySubscriptionId()] = $entity;
            }
        });

        $shopNotifier = $this->createStub(ShopNotifierInterface::class);
        $shopNotifier->method('subscriptionTaken')->willReturnCallback(function (Subscription $subscription, bool $test): void {
            $this->told[] = $subscription->getGatewaySubscriptionId() . ($test ? ' test' : '');
        });

        return new StoreSubscriptionService(new InAppStoreRegistry([$store]), new SubscriptionOfferRegistry([$offers]), $repository, $this->purchaseService($sandboxHolders), $entityManager, new LockFactory(new InMemoryStore()), $shopNotifier);
    }
}
