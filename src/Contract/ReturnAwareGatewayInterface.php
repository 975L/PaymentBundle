<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

use Symfony\Component\HttpFoundation\Request;

// Optional gateway confirmation on customer return, backing up the webhook, both ending in BasketService::paid()
interface ReturnAwareGatewayInterface
{
    // Confirms the payment with the provider on return, the return url proving nothing and only used to look the payment up
    /**
     * @param string|null $reference what the provider called the checkout when it was opened, kept on the
     *                               payment since. A provider writing nothing of its own into the return url
     *                               has this and nothing else to look the payment up by; null when the
     *                               checkout was already settled or called off
     *
     * @return PaymentNotification|null null when the return carries nothing to look up, or when the provider
     *                                  answers that the payment is not settled
     */
    public function readReturn(Request $request, ?string $reference): ?PaymentNotification;
}
