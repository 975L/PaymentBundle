<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// A store that sells a consumable product again only once told the last one was used up, Google's: Apple settles it on the phone, when the app finishes the transaction
interface StoreConsumptionInterface
{
    // Tells the store the purchase was delivered and may be made again, which acknowledges it too; PaymentUnavailableException when the store cannot be reached
    public function consume(InAppTransaction $transaction): void;
}
