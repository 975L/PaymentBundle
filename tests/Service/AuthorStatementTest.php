<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Service;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Contract\AuthorStatementProviderInterface;
use c975L\PaymentBundle\Contract\BasketItemProviderInterface;
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Entity\Payment;
use c975L\PaymentBundle\Enum\BasketStatus;
use c975L\PaymentBundle\Registry\AuthorStatementProviderRegistry;
use c975L\PaymentBundle\Registry\BasketItemProviderRegistry;
use c975L\PaymentBundle\Repository\BasketRepository;
use c975L\PaymentBundle\Service\AuthorStatement;
use PHPUnit\Framework\TestCase;

// What each author is owed: what was really collected for their works, before VAT, times their share
class AuthorStatementTest extends TestCase
{
    // A promotional code spread over the lines of its order, a refund taken off, a pack split between its works, a work of the house left out
    public function testShareOfTheAuthors(): void
    {
        $lines = $this->statement()->lines([
            // A code of a quarter of the order, on a work of an author and a work of the house
            $this->basket('item-2', ['item-1' => 1200, 'item-90' => 800])->setDiscountAmount(500),
            // A pack holding the work of the author alone, a third of it refunded
            $this->basket('item-3', ['pack-1' => 1500])->setRefundedAmount(500),
        ]);

        $this->assertSame([['item-2', 'item-1', 'author-1', 900, 853, 427], ['item-3', 'item-1', 'author-1', 1000, 948, 474]], $this->figures($lines));
    }

    // The shipping is no work of an author: it weighs on no line, and only what of it was refunded too is taken back
    public function testTheShippingIsNoWork(): void
    {
        $lines = $this->statement()->lines([
            $this->basket('item-2', ['item-1' => 1000])->setShipping(500),
            $this->basket('item-3', ['item-1' => 1000])->setShipping(500)->setRefundedAmount(1500),
        ]);

        $this->assertSame([['item-2', 'item-1', 'author-1', 1000, 948, 474], ['item-3', 'item-1', 'author-1', 0, 0, 0]], $this->figures($lines));
    }

    // A gift card pays an order, it lowers no line; a gift card bought in the order is never lowered by a promotional code, which falls on the other lines alone
    public function testAGiftCardLowersNothing(): void
    {
        $lines = $this->statement()->lines([
            $this->basket('item-2', ['item-1' => 1000])->setDiscountKind(Basket::CODE_KIND_GIFT_CARD)->setDiscountAmount(1000),
            $this->basket('item-3', ['item-1' => 1000], ['gift' => ['card-1' => ['total' => 1000, 'quantity' => 1]]])->setDiscountAmount(500),
        ]);

        $this->assertSame([['item-2', 'item-1', 'author-1', 1000, 948, 474], ['item-3', 'item-1', 'author-1', 500, 474, 237]], $this->figures($lines));
    }

    // A pack of works by two authors is split evenly between them
    public function testAPackIsSplitBetweenItsWorks(): void
    {
        $lines = $this->statement()->lines([$this->basket('item-2', ['pack-2' => 1000])]);

        $this->assertSame([['item-2', 'item-1', 'author-1', 500, 474, 237], ['item-2', 'item-2', 'author-2', 500, 474, 237]], $this->figures($lines));
    }

    // A kind of line no provider answers for owes nobody anything
    public function testAKindWithoutProviderOwesNothing(): void
    {
        $this->assertSame([], $this->statement()->lines([$this->basket('item-2', [], ['other' => ['item-1' => ['total' => 1000, 'quantity' => 1]]])]));
    }

    // The share is the setting kept between 0 and 100, half when it is empty
    public function testTheShareIsBounded(): void
    {
        $this->assertSame(100, $this->statement('150')->share());
        $this->assertSame(0, $this->statement('-5')->share());
        $this->assertSame(50, $this->statement('')->share());
        $this->assertSame(30, $this->statement('30')->share());
    }

    // A refund is taken off in proportion of what the provider charged, the part a gift card paid kept; refunded in full, the card credited back, nothing is owed
    public function testARefundBesideAGiftCard(): void
    {
        $lines = $this->statement()->lines([
            $this->basket('item-2', ['item-1' => 1000])->setDiscountKind(Basket::CODE_KIND_GIFT_CARD)->setDiscountAmount(600)->setRefundedAmount(200),
            $this->basket('item-3', ['item-1' => 1000])->setDiscountKind(Basket::CODE_KIND_GIFT_CARD)->setDiscountAmount(600)->setRefundedAmount(400)->setStatus(BasketStatus::Refunded),
        ]);

        $this->assertSame([['item-2', 'item-1', 'author-1', 500, 474, 237], ['item-3', 'item-1', 'author-1', 0, 0, 0]], $this->figures($lines));
    }

    // A month reads the orders delivered from its first day up to the next month's, an author reading their own lines, the totals adding up each author's
    public function testAMonthAndItsTotals(): void
    {
        $repository = $this->createMock(BasketRepository::class);
        $repository->expects($this->exactly(2))->method('findInvoicedBetween')
            ->with(new \DateTimeImmutable('2026-11-01 00:00'), new \DateTimeImmutable('2026-12-01 00:00'))
            ->willReturn([$this->basket('item-2', ['pack-2' => 1000]), $this->basket('item-3', ['item-1' => 1000])]);
        $statement = $this->statement(null, $repository);

        $all = $statement->month(new \DateTimeImmutable('2026-11-17 10:00'));
        $own = $statement->month(new \DateTimeImmutable('2026-11-17 10:00'), 'author-2');

        $this->assertSame(['author-1' => ['net' => 1422, 'share' => 711], 'author-2' => ['net' => 474, 'share' => 237]], $statement->totals($all));
        $this->assertSame(['item-2'], array_column($own, 'order'));
        $this->assertSame('2026-11-10', $own[0]['date']->format('Y-m-d'));
    }

    // A month is written YYYY-MM, one PHP would roll over refused
    public function testAMonthIsWrittenYearDashMonth(): void
    {
        $this->assertEquals(new \DateTimeImmutable('2026-11-01 00:00'), AuthorStatement::parseMonth('2026-11'));
        $this->assertNull(AuthorStatement::parseMonth('2026-13'));
        $this->assertNull(AuthorStatement::parseMonth('november'));
        $this->assertNull(AuthorStatement::parseMonth(''));
    }

    // The statement over a provider of the kind "item": the packs "pack-1" (item-1) and "pack-2" (item-1 and item-2), item-1 by author-1, item-2 by author-2, the rest of the house; the kind "gift" sells gift cards
    private function statement(?string $share = '50', ?BasketRepository $repository = null): AuthorStatement
    {
        $provider = $this->createStub(AuthorStatementProviderInterface::class);
        $provider->method('getKind')->willReturn('item');
        $provider->method('getWorks')->willReturnCallback(static fn (string $code): array => ['pack-1' => ['item-1'], 'pack-2' => ['item-1', 'item-2']][$code] ?? [$code]);
        $provider->method('getAuthor')->willReturnCallback(static fn (string $work): ?string => ['item-1' => 'author-1', 'item-2' => 'author-2'][$work] ?? null);

        $giftCards = $this->createStub(BasketItemProviderInterface::class);
        $giftCards->method('getKind')->willReturn('gift');
        $giftCards->method('getContentFlags')->willReturn(Basket::CONTENT_FLAG_GIFT_CARD);

        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturn($share);

        return new AuthorStatement($repository ?? $this->createStub(BasketRepository::class), new AuthorStatementProviderRegistry([$provider]), new BasketItemProviderRegistry([$giftCards]), $configService);
    }

    // A paid order of lines of the kind "item" (code => total in cents, VAT 5.5 %), other kinds beside them
    /**
     * @param array<string, int>                                 $lines
     * @param array<string, array<string, array<string, mixed>>> $others
     */
    private function basket(string $number, array $lines, array $others = []): Basket
    {
        $items = array_map(static fn (int $amount): array => ['total' => $amount, 'quantity' => 1, 'item' => ['vat' => 5.5]], $lines);
        $total = array_sum($lines) + array_sum(array_map(static fn (array $kind): int => array_sum(array_column($kind, 'total')), $others));

        return new Basket()->setNumber($number)->setItems(([] === $items ? [] : ['item' => $items]) + $others)->setTotal($total)->setShipping(0)->setPayment(new Payment()->setCreation(new \DateTimeImmutable('2026-11-10')));
    }

    // The order, work, author, collected, before VAT and share of each line
    /**
     * @param list<array<string, mixed>> $lines
     *
     * @return list<list<mixed>>
     */
    private function figures(array $lines): array
    {
        return array_map(static fn (array $line): array => [$line['order'], $line['work'], $line['author'], $line['collected'], $line['net'], $line['share']], $lines);
    }
}
