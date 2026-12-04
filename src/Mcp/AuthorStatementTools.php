<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Mcp;

use c975L\ConfigBundle\Mcp\McpTool;
use c975L\PaymentBundle\Registry\AuthorStatementProviderRegistry;
use c975L\PaymentBundle\Security\AuthorStatementVoter;
use c975L\PaymentBundle\Service\AuthorStatement;
use Mcp\Server\Exception\ToolCallException;
use Symfony\Bundle\SecurityBundle\Security;

// The author statement on the site's MCP endpoint, read only and under the bar of its screen: the staff read every author, an author their own lines - joined to the payments' tools by PaymentMcpProvider, on a site selling works of authors only
class AuthorStatementTools
{
    public function __construct(
        private readonly AuthorStatement $authorStatement,
        private readonly AuthorStatementProviderRegistry $registry,
        private readonly AuthorStatementVoter $voter,
        private readonly Security $security,
    ) {
    }

    // The statement's tool, the other sites' agents told nothing of it
    /** @return iterable<McpTool> */
    public function getMcpTools(): iterable
    {
        if (!$this->registry->isEmpty()) {
            yield new McpTool('payment_author_statement', 'Author statement', 'What the works of each author brought in over a month and each author\'s share, as the "Author statement" screen gives it, amounts in cents: one line per work of an author in each real order paid that month (collected once a promotional code and refunds are taken off, then before VAT, a pack split evenly between its works), then each author\'s totals. The staff read every author, an author their own lines.', $this->statement(...));
        }
    }

    // The statement of a month, an author reading their own lines alone
    /**
     * @param ?string $month the month, written YYYY-MM, the current one when none is given
     *
     * @return array{month: string, currency: string, share: int, lines: list<array{date: string, order: string, kind: string, work: string, author: string, collected: int, net: int, share: int}>, totals: array<string, array{net: int, share: int}>}
     */
    public function statement(?string $month = null): array
    {
        if (!$this->security->isGranted(AuthorStatementVoter::READ)) {
            throw new ToolCallException('This account may not read the author statement.');
        }
        $day = $this->month($month);
        $lines = $this->authorStatement->month($day, $this->voter->reader());

        return [
            'month' => $day->format('Y-m'),
            'currency' => $this->authorStatement->currency(),
            'share' => $this->authorStatement->share(),
            'lines' => array_map(static fn (array $line): array => ['date' => $line['date']->format('Y-m-d')] + $line, $lines),
            'totals' => $this->authorStatement->totals($lines),
        ];
    }

    // A month written YYYY-MM, the current one when none is given - one PHP would roll over refused
    private function month(?string $month): \DateTimeImmutable
    {
        $value = trim((string) $month);
        if ('' === $value) {
            return new \DateTimeImmutable('first day of this month midnight');
        }

        $parsed = AuthorStatement::parseMonth($value);
        if (null === $parsed) {
            throw new ToolCallException(sprintf('"%s" is not a month written YYYY-MM.', $value));
        }

        return $parsed;
    }
}
