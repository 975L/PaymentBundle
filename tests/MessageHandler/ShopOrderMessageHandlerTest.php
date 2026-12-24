<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\MessageHandler;

use c975L\PaymentBundle\Email\ShopNotifierInterface;
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Message\ShopOrderMessage;
use c975L\PaymentBundle\MessageHandler\ShopOrderMessageHandler;
use c975L\PaymentBundle\Repository\BasketRepository;
use PHPUnit\Framework\TestCase;

// The order paid, handed to the shop's notifier
class ShopOrderMessageHandlerTest extends TestCase
{
    public function testTheShopIsToldOfTheOrder(): void
    {
        $basket = new Basket();
        $repository = $this->createStub(BasketRepository::class);
        $repository->method('find')->willReturn($basket);
        $notifier = $this->createMock(ShopNotifierInterface::class);
        $notifier->expects($this->once())->method('orderPaid')->with($basket);

        new ShopOrderMessageHandler($repository, $notifier)(new ShopOrderMessage(1));
    }

    public function testAVanishedBasketTellsNothing(): void
    {
        $notifier = $this->createMock(ShopNotifierInterface::class);
        $notifier->expects($this->never())->method('orderPaid');

        new ShopOrderMessageHandler($this->createStub(BasketRepository::class), $notifier)(new ShopOrderMessage(1));
    }
}
