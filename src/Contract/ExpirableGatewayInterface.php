<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// Optional gateway ability to cancel open checkouts, else an edited basket's old tab could still charge for nothing
interface ExpirableGatewayInterface
{
    // Calls off a checkout the customer has not paid, so it can no longer be paid.
    /**
     * @param string $reference what the provider called that checkout, as CheckoutSession carried it back
     *
     * @throws \Exception when the provider refuses or cannot be reached - a checkout already paid, already
     *                    expired or unknown is the provider's answer, not the caller's to guess: BasketService
     *                    reads it back through ReturnAwareGatewayInterface, so a checkout found paid opens no other
     */
    public function expireCheckout(string $reference): void;
}
