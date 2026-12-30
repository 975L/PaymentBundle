<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// Opt-in for providers selling posted goods, needed by ShippingHealthCheckProvider, others being taken as shipping nothing
interface ShippingBasketItemProviderInterface
{
    // Whether this provider currently offers anything that is posted - false for a print service switched off, so a site that turned it off is not told to fill a grid it does not need
    public function shipsParcels(): bool;
}
