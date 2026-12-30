<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Service;

use c975L\PaymentBundle\Contract\ExpirableGatewayInterface;
use c975L\PaymentBundle\Contract\ReturnAwareGatewayInterface;

// A gateway that both charges and reads the customer's return, which is what a stub has to implement for BasketService to ask it
abstract class TestReturnAwareGateway implements \c975L\PaymentBundle\Contract\PaymentGatewayInterface, ExpirableGatewayInterface, ReturnAwareGatewayInterface
{
}
