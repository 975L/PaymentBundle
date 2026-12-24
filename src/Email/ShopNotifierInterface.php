<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Email;

use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Entity\StorePurchase;
use c975L\PaymentBundle\Entity\Subscription;

// Tells the shop what has just been sold, on the site or in its app. Never throws, a sale being worth more than its notice
interface ShopNotifierInterface
{
    // An order paid, each period of a subscription taken out on the site being one
    public function orderPaid(Basket $basket): void;

    // A subscription no order tells of: one starting later, or one taken out in the app, $test telling a store's test space
    public function subscriptionTaken(Subscription $subscription, bool $test = false): void;

    // A one-off product bought in the app
    public function storePurchase(StorePurchase $purchase): void;
}
