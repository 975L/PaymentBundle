<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// Implemented, on top of SubscriptionGatewayInterface, by a provider able to move a running subscription to another offer or period. Optional, like ExpirableGatewayInterface: without it a member stops one subscription and takes out the other
interface ChangeableSubscriptionGatewayInterface extends SubscriptionGatewayInterface
{
    // What the change would charge now, in cents, the time left on the current period deducted; negative for what it would credit to the next periods
    public function previewSubscriptionChange(string $subscriptionId, SubscriptionChangeRequest $request): int;

    // Moves the subscription at once, charging or crediting the difference, its renewal running again when it was stopped. Returns the subscription as it stands after
    /**
     * @throws \Exception when the provider refuses or the charge fails, the subscription staying as it was
     */
    public function changeSubscription(string $subscriptionId, SubscriptionChangeRequest $request): SubscriptionState;
}
