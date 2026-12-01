<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Controller;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Contract\PaymentGatewayInterface;
use c975L\PaymentBundle\Contract\SubscriptionGatewayInterface;
use c975L\PaymentBundle\Contract\SubscriptionNotification;
use c975L\PaymentBundle\Contract\SubscriptionState;
use c975L\PaymentBundle\Controller\PaymentWebhookController;
use c975L\PaymentBundle\Registry\PaymentGatewayRegistry;
use c975L\PaymentBundle\Service\BasketServiceInterface;
use c975L\PaymentBundle\Service\SubscriptionService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;

// The one url every provider's events land on, a subscription's read by the providers charging them
class PaymentWebhookControllerTest extends TestCase
{
    // An event about a subscription is handed over to the subscriptions, the basket left alone
    public function testASubscriptionEventIsApplied(): void
    {
        $notification = new SubscriptionNotification(new SubscriptionState('stripe', 'sub_1', 'cus_1', 'active', null, false, []));
        $gateway = $this->createStub(SubscriptionGatewayInterface::class);
        $gateway->method('getSlug')->willReturn('stripe');
        $gateway->method('readSubscriptionNotification')->willReturn($notification);

        $subscriptionService = $this->createMock(SubscriptionService::class);
        $subscriptionService->expects($this->once())->method('apply')->with($notification);

        $this->assertSame(200, $this->controller($gateway, $subscriptionService)->handleWebhook(new Request(), 'stripe')->getStatusCode());
    }

    // A provider charging no subscription is never asked about one
    public function testAProviderWithoutSubscriptionsAppliesNone(): void
    {
        $gateway = $this->createStub(PaymentGatewayInterface::class);
        $gateway->method('getSlug')->willReturn('item-1');

        $subscriptionService = $this->createMock(SubscriptionService::class);
        $subscriptionService->expects($this->never())->method('apply');

        $this->assertSame(200, $this->controller($gateway, $subscriptionService)->handleWebhook(new Request(), 'item-1')->getStatusCode());
    }

    private function controller(PaymentGatewayInterface $gateway, SubscriptionService $subscriptionService): PaymentWebhookController
    {
        return new PaymentWebhookController(
            $this->createStub(BasketServiceInterface::class),
            new PaymentGatewayRegistry([$gateway], $this->createStub(ConfigServiceInterface::class)),
            $subscriptionService,
            new NullLogger(),
        );
    }
}
