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

// Anonymising an account drops unvalidated baskets and ends its subscriptions, paid ones kept for accounting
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
