<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Mcp;

use c975L\PaymentBundle\Contract\AuthorStatementProviderInterface;
use c975L\PaymentBundle\Mcp\AuthorStatementTools;
use c975L\PaymentBundle\Registry\AuthorStatementProviderRegistry;
use c975L\PaymentBundle\Security\AuthorStatementVoter;
use c975L\PaymentBundle\Service\AuthorStatement;
use Mcp\Server\Exception\ToolCallException;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

// The author statement read by an agent as on its screen, under the same bar
class AuthorStatementToolsTest extends TestCase
{
    // The tool is a reading one, offered on a site selling works of authors alone
    public function testTheToolFollowsTheProviders(): void
    {
        $tools = iterator_to_array($this->tools()->getMcpTools(), false);

        $this->assertSame(['payment_author_statement'], array_map(static fn ($tool): string => $tool->name, $tools));
        $this->assertFalse($tools[0]->writes);
        $this->assertSame([], iterator_to_array($this->tools(sellsWorks: false)->getMcpTools(), false));
    }

    // An author reads the month asked for, their own lines alone, dated as days
    public function testAnAuthorReadsTheirMonth(): void
    {
        $statement = $this->createMock(AuthorStatement::class);
        $statement->expects($this->once())->method('month')
            ->with(new \DateTimeImmutable('2026-11-01 00:00'), 'author-1')
            ->willReturn([['date' => new \DateTimeImmutable('2026-11-10'), 'order' => 'item-2', 'kind' => 'item', 'work' => 'item-1', 'author' => 'author-1', 'collected' => 1000, 'net' => 948, 'share' => 474]]);
        $statement->method('totals')->willReturn(['author-1' => ['net' => 948, 'share' => 474]]);
        $statement->method('currency')->willReturn('EUR');
        $statement->method('share')->willReturn(50);

        $result = $this->tools($statement)->statement('2026-11');

        $this->assertSame('2026-11', $result['month']);
        $this->assertSame('2026-11-10', $result['lines'][0]['date']);
        $this->assertSame(['author-1' => ['net' => 948, 'share' => 474]], $result['totals']);
    }

    // An account the screen refuses is refused here too, and a month PHP would roll over is no month
    public function testRefusals(): void
    {
        try {
            $this->tools(granted: false)->statement();
            $this->fail('An account without the bar was not refused.');
        } catch (ToolCallException $exception) {
            $this->assertStringContainsString('may not', $exception->getMessage());
        }

        $this->expectException(ToolCallException::class);
        $this->tools()->statement('2026-13');
    }

    private function tools(?AuthorStatement $statement = null, bool $granted = true, bool $sellsWorks = true): AuthorStatementTools
    {
        $provider = $this->createStub(AuthorStatementProviderInterface::class);
        $provider->method('getKind')->willReturn('item');
        $voter = $this->createStub(AuthorStatementVoter::class);
        $voter->method('reader')->willReturn('author-1');
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturn($granted);

        return new AuthorStatementTools($statement ?? $this->createStub(AuthorStatement::class), new AuthorStatementProviderRegistry($sellsWorks ? [$provider] : []), $voter, $security);
    }
}
