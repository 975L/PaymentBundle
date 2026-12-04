<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Controller;

use c975L\PaymentBundle\Contract\InAppStoreInterface;
use c975L\PaymentBundle\Contract\InAppTransaction;
use c975L\PaymentBundle\Contract\StoreSubscriptionInterface;
use c975L\PaymentBundle\Contract\SubscriptionState;
use c975L\PaymentBundle\Controller\StoreNotificationController;
use c975L\PaymentBundle\Enum\PaymentEvent;
use c975L\PaymentBundle\Exception\InvalidNotificationException;
use c975L\PaymentBundle\Registry\InAppStoreRegistry;
use c975L\PaymentBundle\Service\InAppPurchaseServiceInterface;
use c975L\PaymentBundle\Service\StoreSubscriptionService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;

// What a store is answered: 200 once read, 400 on a forged payload so it is not replayed for nothing, 404 on a store nobody registers
class StoreNotificationControllerTest extends TestCase
{
    public function testARefundIsHandedToThePurchaseService(): void
    {
        $refund = new InAppTransaction('apple', 'back.a', '1', event: PaymentEvent::Refunded);
        $service = $this->createMock(InAppPurchaseServiceInterface::class);
        $service->expects($this->once())->method('applyNotification')->with($refund);

        $this->assertSame(200, $this->controller(static fn () => $refund, $service)->notify(new Request(), 'apple')->getStatusCode());
    }

    // A subscription's change goes to the subscriptions, never to the one-off purchases
    public function testASubscriptionChangeIsHandedToTheSubscriptions(): void
    {
        $state = new SubscriptionState('apple', '1000', 'token', 'active', null, false, ['product' => 'sub.item_1.month']);
        $store = $this->createStubForIntersectionOfInterfaces([InAppStoreInterface::class, StoreSubscriptionInterface::class]);
        $store->method('getSlug')->willReturn('apple');
        $store->method('readSubscriptionNotification')->willReturn($state);
        $subscriptions = $this->createMock(StoreSubscriptionService::class);
        $subscriptions->expects($this->once())->method('applyNotification')->with($state);
        $purchases = $this->createMock(InAppPurchaseServiceInterface::class);
        $purchases->expects($this->never())->method('applyNotification');

        $this->assertSame(200, new StoreNotificationController(new InAppStoreRegistry([$store]), $purchases, $subscriptions, new NullLogger())->notify(new Request(), 'apple')->getStatusCode());
    }

    public function testAForgedPayloadIsAnswered400(): void
    {
        $this->assertSame(400, $this->controller(static fn () => throw new InvalidNotificationException('forged'))->notify(new Request(), 'apple')->getStatusCode());
    }

    public function testAnUnknownStoreIsAnswered404(): void
    {
        $this->assertSame(404, $this->controller(static fn () => null)->notify(new Request(), 'amazon')->getStatusCode());
    }

    private function controller(\Closure $read, ?InAppPurchaseServiceInterface $service = null): StoreNotificationController
    {
        $store = $this->createStub(InAppStoreInterface::class);
        $store->method('getSlug')->willReturn('apple');
        $store->method('readNotification')->willReturnCallback($read);

        return new StoreNotificationController(new InAppStoreRegistry([$store]), $service ?? $this->createStub(InAppPurchaseServiceInterface::class), $this->createStub(StoreSubscriptionService::class), new NullLogger());
    }
}
