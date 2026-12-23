<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\EventSubscriber;

use c975L\ConfigBundle\Contract\InactivityAwareInterface;
use c975L\ConfigBundle\Event\UserAnonymizedEvent;
use c975L\ConfigBundle\Event\UserInactivityEvent;
use c975L\PaymentBundle\EventSubscriber\AccountDeletionSubscriber;
use c975L\PaymentBundle\Service\BasketRetentionService;
use c975L\PaymentBundle\Service\SubscriptionService;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

class AccountDeletionSubscriberTest extends TestCase
{
    // The anonymized account is the one whose never-validated baskets go
    public function testAnAnonymizedAccountHasItsOpenBasketsDeleted(): void
    {
        $user = $this->createStub(InactivityAwareInterface::class);

        $service = $this->createMock(BasketRetentionService::class);
        $service->expects($this->once())->method('deleteUnpaidOf')->with($user)->willReturn(1);

        new AccountDeletionSubscriber($service, $this->createStub(SubscriptionService::class))->onUserAnonymized(new UserAnonymizedEvent($user));
    }

    // Listening to the event ConfigBundle dispatches, from the account page and from the inactivity cleanup alike
    public function testItListensToTheAnonymization(): void
    {
        $this->assertSame(UserAnonymizedEvent::class, new \ReflectionMethod(AccountDeletionSubscriber::class, 'onUserAnonymized')->getAttributes(AsEventListener::class)[0]->newInstance()->event);
        $this->assertSame(UserInactivityEvent::class, new \ReflectionMethod(AccountDeletionSubscriber::class, 'onUserInactivity')->getAttributes(AsEventListener::class)[0]->newInstance()->event);
    }

    // An unused account is kept while it pays a running subscription, left to the cleanup otherwise
    #[TestWith([true])]
    #[TestWith([false])]
    public function testAnUnusedAccountStillPayingIsKept(bool $hasRunning): void
    {
        $user = $this->createStub(InactivityAwareInterface::class);
        $subscriptionService = $this->createMock(SubscriptionService::class);
        $subscriptionService->expects($this->once())->method('hasRunning')->with($user)->willReturn($hasRunning);
        $event = new UserInactivityEvent($user);

        new AccountDeletionSubscriber($this->createStub(BasketRetentionService::class), $subscriptionService)->onUserInactivity($event);

        $this->assertSame($hasRunning, $event->isKept());
    }
}
