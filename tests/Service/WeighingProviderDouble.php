<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Service;

use c975L\PaymentBundle\Contract\BasketItemProviderInterface;
use c975L\PaymentBundle\Contract\WeighableBasketItemProviderInterface;

// A provider of both contracts, which is what a bundle selling something posted implements
abstract class WeighingProviderDouble implements BasketItemProviderInterface, WeighableBasketItemProviderInterface
{
}
