<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Enum;

// How often a subscription is charged, the two periods a site sells, each its own price (see SubscriptionOffer)
enum SubscriptionInterval: string
{
    case Month = 'month';
    case Year = 'year';
}
