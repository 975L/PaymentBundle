<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Registry;

use c975L\PaymentBundle\Contract\AccountBasketItemProviderInterface;
use c975L\PaymentBundle\Contract\BasketItemProviderInterface;

// A provider whose lines land on an account, both contracts held at once as PurchaseCreditsBundle's own does
interface AccountProviderDouble extends BasketItemProviderInterface, AccountBasketItemProviderInterface
{
}
