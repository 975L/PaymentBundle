<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Command;

use c975L\PaymentBundle\Command\SubscriptionRenewalNoticeCommand;
use c975L\PaymentBundle\Service\SubscriptionService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

// The nightly pass reminding the yearly members of their renewal, which says how many it told
class SubscriptionRenewalNoticeCommandTest extends TestCase
{
    public function testItSaysHowManyNoticesLeft(): void
    {
        $subscriptionService = $this->createStub(SubscriptionService::class);
        $subscriptionService->method('notifyRenewals')->willReturn(2);

        $tester = new CommandTester(new SubscriptionRenewalNoticeCommand($subscriptionService));

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString('2 renewal notice(s) sent.', $tester->getDisplay());
    }
}
