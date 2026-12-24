<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Command;

use c975L\PaymentBundle\Command\StorePublishCommand;
use c975L\PaymentBundle\Service\InAppCatalogPublisher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

// The console entry point to InAppCatalogPublisher: a store refusing a product must fail the run, not scroll past
class StorePublishCommandTest extends TestCase
{
    public function testEveryPublicationIsListed(): void
    {
        $tester = $this->tester([['product' => 'back.a', 'store' => 'apple', 'error' => null, 'note' => null], ['product' => 'back.a', 'store' => 'google', 'error' => null, 'note' => null]]);

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString('2 publication(s) done', $tester->getDisplay());
    }

    // The reason is logged too, a scheduled run showing its output to nobody
    public function testAFailedPublicationFailsTheRun(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with($this->anything(), ['count' => 1, 'failed' => ['back.a (apple): No price point']]);
        $tester = $this->tester([['product' => 'back.a', 'store' => 'apple', 'error' => 'No price point', 'note' => null]], $logger);

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('No price point', $tester->getDisplay());
    }

    // A review under way is told, the daily run not failing for it
    public function testAReviewUnderWayIsNoFailure(): void
    {
        $tester = $this->tester([['product' => 'back.a', 'store' => 'apple', 'error' => null, 'note' => 'In review at Apple']]);

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString('In review at Apple', $tester->getDisplay());
    }

    // No product, or no store holding the catalogue keys: said, not failed
    public function testNothingToPublishIsAWarning(): void
    {
        $tester = $this->tester([]);

        $this->assertSame(Command::SUCCESS, $tester->execute(['product' => 'back.z']));
        $this->assertStringContainsString('Nothing was published', $tester->getDisplay());
    }

    /** @param list<array{product: string, store: string, error: ?string, note: ?string}> $report */
    private function tester(array $report, LoggerInterface $logger = new NullLogger()): CommandTester
    {
        $publisher = $this->createStub(InAppCatalogPublisher::class);
        $publisher->method('publish')->willReturn($report);

        return new CommandTester(new StorePublishCommand($publisher, $logger));
    }
}
