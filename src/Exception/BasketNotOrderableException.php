<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Exception;

// Basket no longer orderable as is, thrown before any write with the provider's translated message, basket left intact
class BasketNotOrderableException extends \RuntimeException
{
}
