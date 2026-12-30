<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Exception;

// No gateway or key, giving a message and untouched basket instead of the provider's 500 (see PaymentAlertProvider)
class PaymentUnavailableException extends \RuntimeException
{
}
