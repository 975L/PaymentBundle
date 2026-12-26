<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// Implemented, on top of SubscriptionGatewayInterface, by a provider able to put off the next charge of a running subscription: time paid otherwise, or given. Optional, like ChangeableSubscriptionGatewayInterface
interface PostponableSubscriptionGatewayInterface extends SubscriptionGatewayInterface
{
    // The subscription as the provider holds it now
    public function readSubscription(string $subscriptionId): SubscriptionState;

    // Sets the day of the next charge, nothing being charged or credited meanwhile, and adds the metadata in the same call: both are written or neither is
    /**
     * @param array<string, string> $metadata
     *
     * @throws \Exception when the provider refuses, the subscription staying as it was
     */
    public function postponeSubscription(string $subscriptionId, int $chargeAt, array $metadata): SubscriptionState;
}
