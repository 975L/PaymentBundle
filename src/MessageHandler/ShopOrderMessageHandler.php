<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\MessageHandler;

use c975L\PaymentBundle\Email\ShopNotifierInterface;
use c975L\PaymentBundle\Message\ShopOrderMessage;
use c975L\PaymentBundle\Repository\BasketRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

// Nothing thrown for a send that failed, unlike the buyer's e-mails: the notifier logs it and the order stands in the back-office
#[AsMessageHandler]
class ShopOrderMessageHandler
{
    public function __construct(
        private readonly BasketRepository $basketRepository,
        private readonly ShopNotifierInterface $shopNotifier,
    ) {
    }

    public function __invoke(ShopOrderMessage $message): void
    {
        $basket = $this->basketRepository->find($message->getBasketId());
        if (null !== $basket) {
            $this->shopNotifier->orderPaid($basket);
        }
    }
}
