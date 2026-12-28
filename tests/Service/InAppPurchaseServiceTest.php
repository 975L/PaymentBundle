<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Service;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Contract\InAppProduct;
use c975L\PaymentBundle\Contract\InAppProductProviderInterface;
use c975L\PaymentBundle\Contract\InAppStoreInterface;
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
use c975L\PaymentBundle\Service\InAppPurchaseService;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

// The path of a store purchase: who it is delivered to, how often, and what a refund takes back
class InAppPurchaseServiceTest extends TestCase
{
    /** @var list<string> */
    private array $log = [];

    /** @var list<string> */
    private array $told = [];
    private ?StorePurchase $recorded = null;
    private ?InAppTransaction $answer = null;
    private bool $acknowledgeFails = false;
    private bool $claimLost = false;
    private bool $deliverFails = false;

    // The same holder always buys under the same token, a UUID the stores accept, and two holders never share one
    public function testTheAccountTokenIsAStableUuidPerHolder(): void
    {
        $service = $this->service();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-8[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $service->accountToken('u1'));
        $this->assertSame($service->accountToken('u1'), $service->accountToken('u1'));
        $this->assertNotSame($service->accountToken('u1'), $service->accountToken('u2'));
    }

    public function testAVerifiedPurchaseIsDeliveredAcknowledgedAndRecorded(): void
    {
        $service = $this->service();
        $this->answer = $this->transaction($service->accountToken('u1'));

        $this->assertTrue($service->verify('apple', 'u1', ['transactionId' => '1']));
        $this->assertSame(['deliver u1 back.a apple', 'acknowledge 1'], $this->log);
        $this->assertSame(['u1', 'back.a', 'production'], [$this->recorded?->getHolder(), $this->recorded->getProductId(), $this->recorded->getEnvironment()]);
    }

    // Told once it is delivered, a restore or a request that lost the delivery telling nothing
    public function testTheShopIsToldOnceOfAPurchase(): void
    {
        $service = $this->service();
        $this->answer = $this->transaction($service->accountToken('u1'));
        $service->verify('apple', 'u1', ['transactionId' => '1']);
        $this->assertSame(['back.a'], $this->told);

        $this->service($this->recorded)->verify('apple', 'u1', ['transactionId' => '1']);
        $this->claimLost = true;
        $this->service(new StorePurchase('apple', '1', 'back.a', 'u1'))->verify('apple', 'u1', ['transactionId' => '1']);
        $this->assertSame(['back.a'], $this->told);
    }

    // A proof copied from someone else's phone carries their token, not the caller's
    public function testAPurchaseMadeUnderAnotherAccountIsRefused(): void
    {
        $service = $this->service();
        $this->answer = $this->transaction($service->accountToken('u2'));

        $this->expectException(InvalidNotificationException::class);
        $service->verify('apple', 'u1', ['transactionId' => '1']);
    }

    // A restore runs the same path: the holder gets it again, the row is not written twice
    public function testARestoreDeliversAgainWithoutRecordingTwice(): void
    {
        $service = $this->service(new StorePurchase('apple', '1', 'back.a', 'u1'));
        $this->answer = $this->transaction($service->accountToken('u1'));

        $this->assertTrue($service->verify('apple', 'u1', ['transactionId' => '1']));
        $this->assertContains('deliver u1 back.a apple', $this->log);
        $this->assertNull($this->recorded);
    }

    public function testARefundedPurchaseIsNotDeliveredAgain(): void
    {
        $service = $this->service(new StorePurchase('apple', '1', 'back.a', 'u1')->markRefunded());
        $this->answer = $this->transaction($service->accountToken('u1'), PaymentEvent::Refunded);

        $this->assertFalse($service->verify('apple', 'u1', ['transactionId' => '1']));
        $this->assertSame([], $this->log);
    }

    // The store calling paid a purchase refunded here means the refund was reversed: the holder gets it back on restoring
    public function testARefundReversedIsDeliveredAgainOnARestore(): void
    {
        $purchase = new StorePurchase('apple', '1', 'back.a', 'u1')->markRefunded();
        $service = $this->service($purchase);
        $this->answer = $this->transaction($service->accountToken('u1'));

        $this->assertTrue($service->verify('apple', 'u1', ['transactionId' => '1']));
        $this->assertFalse($purchase->isRefunded());
        $this->assertContains('deliver u1 back.a apple', $this->log);
    }

    // Recorded before delivering: a failing acknowledgement leaves a row a retry or a refund finds back
    public function testAPurchaseIsRecordedEvenWhenTheAcknowledgementFails(): void
    {
        $service = $this->service();
        $this->answer = $this->transaction($service->accountToken('u1'));
        $this->acknowledgeFails = true;

        try {
            $service->verify('apple', 'u1', ['transactionId' => '1']);
            $this->fail('The acknowledgement failure was swallowed');
        } catch (PaymentUnavailableException) {
            $this->assertSame('u1', $this->recorded?->getHolder());
        }
    }

    // Two requests verifying the same purchase at once: the one losing the race delivers nothing and still answers yes
    public function testAPurchaseRecordedMeanwhileIsNotDeliveredTwice(): void
    {
        $service = $this->service(flushFails: true);
        $this->answer = $this->transaction($service->accountToken('u1'));

        $this->assertTrue($service->verify('apple', 'u1', ['transactionId' => '1']));
        $this->assertSame([], $this->log);
    }

    // Two requests verifying a purchase recorded already: the one whose statement did not date the row delivers nothing, and still acknowledges
    public function testAPurchaseClaimedByAConcurrentRequestIsNotDeliveredTwice(): void
    {
        $service = $this->service(new StorePurchase('apple', '1', 'back.a', 'u1'));
        $this->answer = $this->transaction($service->accountToken('u1'));
        $this->claimLost = true;

        $this->assertTrue($service->verify('apple', 'u1', ['transactionId' => '1']));
        $this->assertSame(['rollback', 'acknowledge 1'], $this->log);
    }

    // A delivery that fails rolls its date back off the row, so the retry is the one that delivers
    public function testAFailedDeliveryGivesItsClaimBack(): void
    {
        $purchase = new StorePurchase('apple', '1', 'back.a', 'u1');
        $service = $this->service($purchase);
        $this->answer = $this->transaction($service->accountToken('u1'));
        $this->deliverFails = true;

        try {
            $service->verify('apple', 'u1', ['transactionId' => '1']);
            $this->fail('The delivery failure was swallowed');
        } catch (\RuntimeException) {
            $this->assertSame(['rollback'], $this->log);
            $this->assertFalse($purchase->isDelivered());
        }
    }

    public function testAPendingPurchaseGivesNothingYet(): void
    {
        $this->assertFalse($this->service()->verify('apple', 'u1', ['transactionId' => '1']));
        $this->assertSame([], $this->log);
    }

    public function testAnUnknownStoreCannotVerify(): void
    {
        $this->expectException(PaymentUnavailableException::class);

        $this->service()->verify('amazon', 'u1', []);
    }

    // The refund names the transaction only; the holder and the product are the recorded ones
    public function testARefundRevokesWhatWasDelivered(): void
    {
        $purchase = new StorePurchase('google', 'GPA.1', 'back.a', 'u1')->markDelivered();
        $this->service($purchase)->applyNotification(new InAppTransaction('google', '', 'GPA.1', event: PaymentEvent::Refunded));

        $this->assertTrue($purchase->isRefunded());
        $this->assertSame(['revoke u1 back.a google'], $this->log);
    }

    // A delivery that failed gave nothing: taking a pack back would debit credits the holder never had
    public function testARefundOfAPurchaseNeverDeliveredRevokesNothing(): void
    {
        $purchase = new StorePurchase('google', 'GPA.1', 'back.pack', 'u1');
        $this->service($purchase)->applyNotification(new InAppTransaction('google', '', 'GPA.1', event: PaymentEvent::Refunded));

        $this->assertTrue($purchase->isRefunded());
        $this->assertSame([], $this->log);
    }

    // Two notifications of the same refund at once: the one that lost the claim takes nothing back
    public function testARefundClaimedByAnotherRequestRevokesNothing(): void
    {
        $this->claimLost = true;
        $purchase = new StorePurchase('google', 'GPA.1', 'back.pack', 'u1')->markDelivered();
        $this->service($purchase)->applyNotification(new InAppTransaction('google', '', 'GPA.1', event: PaymentEvent::Refunded));

        $this->assertSame(['rollback'], $this->log);
    }

    public function testARefundOfAnUnknownTransactionChangesNothing(): void
    {
        $this->service()->applyNotification(new InAppTransaction('google', '', 'GPA.9', event: PaymentEvent::Refunded));

        $this->assertSame([], $this->log);
    }

    public function testARefundReversedByTheStoreGivesBackWhatItTook(): void
    {
        $purchase = new StorePurchase('apple', '1', 'back.a', 'u1')->markRefunded();
        $this->service($purchase)->applyNotification(new InAppTransaction('apple', 'back.a', '1'));

        $this->assertFalse($purchase->isRefunded());
        $this->assertSame(['deliver u1 back.a apple'], $this->log);
    }

    // Nobody sells it any more, so nothing was given: the date stays empty for the next proof to deliver it once somebody does
    public function testARefundReversedOnAProductNoLongerSoldIsNotMarkedDelivered(): void
    {
        $purchase = new StorePurchase('apple', '1', 'gone.a', 'u1')->markRefunded();
        $this->service($purchase)->applyNotification(new InAppTransaction('apple', 'gone.a', '1'));

        $this->assertFalse($purchase->isRefunded());
        $this->assertFalse($purchase->isDelivered());
        $this->assertSame([], $this->log);
    }

    public function testAPaidNotificationOfAPurchaseNeverRefundedChangesNothing(): void
    {
        $this->service(new StorePurchase('apple', '1', 'back.a', 'u1'))->applyNotification(new InAppTransaction('apple', 'back.a', '1'));

        $this->assertSame([], $this->log);
    }

    // A test purchase on a live site is free for whoever holds a sandbox account: nothing is recorded, delivered nor acknowledged
    public function testASandboxPurchaseIsRefusedToAHolderTheShopDidNotName(): void
    {
        $service = $this->service();
        $this->answer = $this->transaction($service->accountToken('u1'), environment: 'sandbox');

        $this->assertFalse($service->verify('apple', 'u1', ['transactionId' => '1']));
        $this->assertNull($this->recorded);
        $this->assertSame([], $this->log);
    }

    // A subscription sent down the one-off path sells nothing here: no purchase row, which would open it for good
    public function testASubscriptionIsNeverRecordedAsAPurchase(): void
    {
        $service = $this->service();
        $this->answer = new InAppTransaction('apple', 'sub.item_1.month', '1', $service->accountToken('u1'));

        try {
            $service->verify('apple', 'u1', ['transactionId' => '1']);
            $this->fail('A subscription was taken as a purchase');
        } catch (InvalidNotificationException) {
            $this->assertNull($this->recorded);
            $this->assertSame([], $this->log);
        }
    }

    // Apple's review buys in the sandbox from the production app: the account the shop gave the reviewer gets through, and it alone
    public function testASandboxPurchaseIsDeliveredToAHolderTheShopNamed(): void
    {
        $service = $this->service(sandboxHolders: ' reviewer@example.org , u1 ');
        $this->answer = $this->transaction($service->accountToken('u1'), environment: 'sandbox');

        $this->assertTrue($service->verify('apple', 'u1', ['transactionId' => '1']));
        $this->assertContains('deliver u1 back.a apple', $this->log);
    }

    // Apple's other test space goes the same way, only "production" being a sale
    public function testAnyEnvironmentButProductionIsAPurchaseToGate(): void
    {
        $service = $this->service();
        $this->answer = $this->transaction($service->accountToken('u1'), environment: 'xcode');

        $this->assertFalse($service->verify('apple', 'u1', ['transactionId' => '1']));
    }

    // The ordinary sale needs no list at all
    public function testAProductionPurchaseIsDeliveredWithNoList(): void
    {
        $service = $this->service();
        $this->answer = $this->transaction($service->accountToken('u1'));

        $this->assertTrue($service->verify('apple', 'u1', ['transactionId' => '1']));
        $this->assertContains('deliver u1 back.a apple', $this->log);
    }

    // The same proof sent again is not delivered twice, and is still acknowledged: Google refunds what stays unacknowledged, and the first call may have failed just there
    public function testATransactionAlreadyDeliveredIsNotDeliveredAgainAndStillAcknowledged(): void
    {
        $service = $this->service(new StorePurchase('apple', '1', 'back.a', 'u1')->markDelivered());
        $this->answer = $this->transaction($service->accountToken('u1'));

        $this->assertTrue($service->verify('apple', 'u1', ['transactionId' => '1']));
        $this->assertSame(['acknowledge 1'], $this->log);
    }

    // A delivery that failed leaves the row undelivered, and the retry the app sends is what delivers it
    public function testADeliveryThatFailedIsDeliveredOnTheRetry(): void
    {
        $existing = new StorePurchase('apple', '1', 'back.a', 'u1');
        $service = $this->service($existing);
        $this->answer = $this->transaction($service->accountToken('u1'));

        $this->assertTrue($service->verify('apple', 'u1', ['transactionId' => '1']));

        $this->assertContains('deliver u1 back.a apple', $this->log);
        $this->assertTrue($existing->isDelivered());
    }

    // Google sells a consumable again once told it was used up, a product kept for good being acknowledged only
    public function testOnlyAConsumableIsUsedUpAtGoogle(): void
    {
        $service = $this->service();
        foreach (['back.pack' => 'consume 1', 'back.a' => 'acknowledge 1', 'back.unlisted' => 'acknowledge 1'] as $productId => $told) {
            $this->log = [];
            $this->answer = new InAppTransaction('google', $productId, '1', $service->accountToken('u1'));

            $this->assertTrue($service->verify('google', 'u1', []));
            $this->assertSame(['deliver u1 ' . $productId . ' google', $told], $this->log);
        }
    }

    // The same pack bought a second time by the same holder is a purchase of its own, delivered like the first
    public function testAConsumableBoughtAgainIsDeliveredAgain(): void
    {
        $service = $this->service(new StorePurchase('google', '1', 'back.pack', 'u1')->markDelivered());
        $this->answer = new InAppTransaction('google', 'back.pack', '2', $service->accountToken('u1'));

        $this->assertTrue($service->verify('google', 'u1', []));
        $this->assertSame(['deliver u1 back.pack google', 'consume 2'], $this->log);
        $this->assertSame('2', $this->recorded?->getTransactionId());
    }

    // Google not told the first time is told on the retry, without the pack being given twice
    public function testAConsumableDeliveredButNotUsedUpIsUsedUpOnTheRetry(): void
    {
        $service = $this->service(new StorePurchase('google', '1', 'back.pack', 'u1')->markDelivered());
        $this->answer = new InAppTransaction('google', 'back.pack', '1', $service->accountToken('u1'));

        $this->assertTrue($service->verify('google', 'u1', []));
        $this->assertSame(['consume 1'], $this->log);
    }

    // Apple settles a consumable on the phone: nothing but the acknowledgement it ignores
    public function testAConsumableIsNotUsedUpAtAStoreThatDoesNotAskForIt(): void
    {
        $service = $this->service();
        $this->answer = new InAppTransaction('apple', 'back.pack', '1', $service->accountToken('u1'));

        $this->assertTrue($service->verify('apple', 'u1', []));
        $this->assertSame(['deliver u1 back.pack apple', 'acknowledge 1'], $this->log);
    }

    // The holder of an order is still the account the shop named, and an account named alike is not
    public function testASandboxHolderIsKnownByTheAccountBeforeTheBar(): void
    {
        $service = $this->service(sandboxHolders: 'u1');

        $this->assertTrue($service->isSandboxHolder('u1|order-7'));
        foreach (['u12|order-7', 'u2|u1', '|u1', ''] as $holder) {
            $this->assertFalse($service->isSandboxHolder($holder));
        }
    }

    // A site whose own holders carry a bar lists them whole, which names nobody else sharing what comes before it
    public function testASandboxHolderListedWholeIsKnownWhole(): void
    {
        $service = $this->service(sandboxHolders: 'auth|1');

        $this->assertTrue($service->isSandboxHolder('auth|1'));
        $this->assertFalse($service->isSandboxHolder('auth|2'));
        $this->assertFalse($service->isSandboxHolder('auth'));
    }

    // A refund the store reversed is delivered again, the revocation having taken it back
    public function testARefundReversedIsNoLongerDelivered(): void
    {
        $this->assertFalse(new StorePurchase('apple', '1', 'back.a', 'u1')->markDelivered()->markRestored()->isDelivered());
    }

    private function transaction(string $accountToken, PaymentEvent $event = PaymentEvent::Paid, string $environment = 'production'): InAppTransaction
    {
        return new InAppTransaction('apple', 'back.a', '1', $accountToken, $environment, $event);
    }

    private function service(?StorePurchase $existing = null, bool $flushFails = false, string $sandboxHolders = ''): InAppPurchaseService
    {
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturnCallback(static fn (string $slug): ?string => 'payment-store-sandbox-holders' === $slug ? $sandboxHolders : null);

        $repository = $this->createStub(StorePurchaseRepository::class);
        $repository->method('findOneByTransaction')->willReturnCallback(static fn (string $store, string $transactionId): ?StorePurchase => $transactionId === $existing?->getTransactionId() ? $existing : null);
        $repository->method('claimDelivery')->willReturnCallback(fn (): bool => !$this->claimLost);
        $repository->method('claimRefund')->willReturnCallback(function (StorePurchase $purchase): bool {
            $purchase->markRefunded();

            return !$this->claimLost;
        });
        $repository->method('restore')->willReturnCallback(static function (StorePurchase $purchase): void {
            $purchase->markRestored();
        });
        $connection = $this->createStub(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('rollBack')->willReturnCallback(function (): void {
            $this->log[] = 'rollback';
        });
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $entityManager->method('persist')->willReturnCallback(function (object $entity): void {
            $this->recorded = $entity instanceof StorePurchase ? $entity : null;
        });
        if ($flushFails) {
            $entityManager->method('flush')->willThrowException($this->createStub(UniqueConstraintViolationException::class));
        }

        $shopNotifier = $this->createStub(ShopNotifierInterface::class);
        $shopNotifier->method('storePurchase')->willReturnCallback(function (StorePurchase $purchase): void {
            $this->told[] = $purchase->getProductId();
        });

        return new InAppPurchaseService(new InAppStoreRegistry([$this->store('apple'), $this->consumingStore('google')]), new InAppProductProviderRegistry([$this->provider()]), $repository, $entityManager, $configService, 'secret', $shopNotifier);
    }

    private function store(string $slug): InAppStoreInterface
    {
        $test = $this;

        return new readonly class ($slug, $test) implements InAppStoreInterface {
            public function __construct(private string $slug, private InAppPurchaseServiceTest $test)
            {
            }

            public function getSlug(): string
            {
                return $this->slug;
            }

            public function isConfigured(): bool
            {
                return true;
            }

            public function verifyPurchase(array $proof): ?InAppTransaction
            {
                return $this->test->answer();
            }

            public function acknowledge(InAppTransaction $transaction): void
            {
                $this->test->acknowledgeFails() && throw new PaymentUnavailableException('Google cannot be reached');
                $this->test->log('acknowledge ' . $transaction->transactionId);
            }

            public function readNotification(Request $request): ?InAppTransaction
            {
                return null;
            }

            public function canPublish(): bool
            {
                return false;
            }

            public function publishProduct(InAppProduct $product): void
            {
            }
        };
    }

    // A store told when a consumable was used up, as Google is
    private function consumingStore(string $slug): InAppStoreInterface & StoreConsumptionInterface
    {
        $store = $this->createStubForIntersectionOfInterfaces([InAppStoreInterface::class, StoreConsumptionInterface::class]);
        $store->method('getSlug')->willReturn($slug);
        $store->method('isConfigured')->willReturn(true);
        $store->method('verifyPurchase')->willReturnCallback(fn (): ?InAppTransaction => $this->answer);
        foreach (['acknowledge', 'consume'] as $told) {
            $store->method($told)->willReturnCallback(function (InAppTransaction $transaction) use ($told): void {
                $this->log($told . ' ' . $transaction->transactionId);
            });
        }

        return $store;
    }

    private function provider(): InAppProductProviderInterface
    {
        $test = $this;

        return new readonly class ($test) implements InAppProductProviderInterface {
            public function __construct(private InAppPurchaseServiceTest $test)
            {
            }

            public function getProducts(): iterable
            {
                return [new InAppProduct('back.a', 100, ['fr' => 'A']), new InAppProduct('back.pack', 500, ['fr' => 'Pack'], consumable: true)];
            }

            public function supports(string $productId): bool
            {
                return str_starts_with($productId, 'back.');
            }

            public function deliver(string $holder, string $productId, string $store): void
            {
                $this->test->deliverFails() && throw new \RuntimeException('The provider is down');
                $this->test->log('deliver ' . $holder . ' ' . $productId . ' ' . $store);
            }

            public function revoke(string $holder, string $productId, string $store): void
            {
                $this->test->log('revoke ' . $holder . ' ' . $productId . ' ' . $store);
            }
        };
    }

    public function answer(): ?InAppTransaction
    {
        return $this->answer;
    }

    public function acknowledgeFails(): bool
    {
        return $this->acknowledgeFails;
    }

    public function deliverFails(): bool
    {
        return $this->deliverFails;
    }

    public function log(string $line): void
    {
        $this->log[] = $line;
    }
}
