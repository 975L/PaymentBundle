<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\EventSubscriber;

use c975L\ConfigBundle\Event\UserAnonymizedEvent;
use c975L\ConfigBundle\Event\UserInactivityEvent;
use c975L\PaymentBundle\Service\BasketRetentionService;
use c975L\PaymentBundle\Service\SubscriptionService;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

// An account anonymized, by its owner or by the inactivity cleanup, takes its never-validated baskets with it - a validated one waits for the nightly pass, the paid ones stay, nominative, for the accounting retention - and ends its subscriptions at the provider, nobody being charged for an account that no longer exists. An unused account paying a running subscription is kept from the inactivity cleanup
class AccountDeletionSubscriber
{
    public function __construct(
        private readonly BasketRetentionService $basketRetentionService,
        private readonly SubscriptionService $subscriptionService,
    ) {
    }

    // Ends the subscriptions, then deletes what the account never validated
    #[AsEventListener(event: UserAnonymizedEvent::class)]
    public function onUserAnonymized(UserAnonymizedEvent $event): void
    {
        $this->subscriptionService->cancelAllOf($event->user);
        $this->basketRetentionService->deleteUnpaidOf($event->user);
    }

    // Keeps a member still paying, whose account is in use even without a login
    #[AsEventListener(event: UserInactivityEvent::class)]
    public function onUserInactivity(UserInactivityEvent $event): void
    {
        if ($this->subscriptionService->hasRunning($event->user)) {
            $event->keep();
        }
    }
}
