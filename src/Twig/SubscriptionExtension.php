<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Twig;

use c975L\PaymentBundle\Service\SubscriptionService;
use Twig\Attribute\AsTwigFunction;

// What a page may say about subscriptions: a legal text announces them only once an offer is on sale and a provider can charge it
class SubscriptionExtension
{
    public function __construct(private readonly SubscriptionService $subscriptionService)
    {
    }

    // Whether the site sells a subscription it can charge
    #[AsTwigFunction('payment_sells_subscriptions')]
    public function sells(): bool
    {
        return $this->subscriptionService->isAvailable();
    }
}
