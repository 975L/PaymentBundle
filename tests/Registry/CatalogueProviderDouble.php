<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Registry;

use c975L\PaymentBundle\Contract\BasketItemProviderInterface;
use c975L\PaymentBundle\Contract\CatalogueBasketItemProviderInterface;

// A provider selling out of a listing, both contracts held at once as ShopBundle's own does
interface CatalogueProviderDouble extends BasketItemProviderInterface, CatalogueBasketItemProviderInterface
{
}
