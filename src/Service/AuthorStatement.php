<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Service;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Contract\AuthorStatementProviderInterface;
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Enum\BasketStatus;
use c975L\PaymentBundle\Registry\AuthorStatementProviderRegistry;
use c975L\PaymentBundle\Registry\BasketItemProviderRegistry;
use c975L\PaymentBundle\Repository\BasketRepository;

// What the works of each author brought in over a month and the author's share of it (setting "payment-author-share", in percent): for every real order delivered that month holding one of their works, the amount really collected for it (a promotional code spread over the lines it lowers, what was refunded taken off), before VAT, a pack split evenly between its works; a work of the house, without an author, is left out. Which works a line covers and who wrote them is told by the site (AuthorStatementProviderInterface)
class AuthorStatement
{
    // The share of an author when the setting is empty
    public const int DEFAULT_SHARE = 50;

    public function __construct(
        private readonly BasketRepository $basketRepository,
        private readonly AuthorStatementProviderRegistry $registry,
        private readonly BasketItemProviderRegistry $itemProviderRegistry,
        private readonly ConfigServiceInterface $configService,
    ) {
    }

    // A month written YYYY-MM, null for anything else, one PHP would roll over ("2026-13") included
    public static function parseMonth(string $value): ?\DateTimeImmutable
    {
        $month = \DateTimeImmutable::createFromFormat('!Y-m', $value);

        return false !== $month && $month->format('Y-m') === $value ? $month : null;
    }

    // The lines of the orders delivered in the month of a day, an author's own alone when one is given
    /** @return list<array{date: \DateTimeImmutable, order: string, kind: string, work: string, author: string, collected: int, net: int, share: int}> */
    public function month(\DateTimeImmutable $day, ?string $author = null): array
    {
        $start = $day->modify('first day of this month')->setTime(0, 0);
        $lines = $this->lines($this->basketRepository->findInvoicedBetween($start, $start->modify('+1 month')));

        return null === $author ? $lines : array_values(array_filter($lines, static fn (array $line): bool => $line['author'] === $author));
    }

    // Each author's amount before VAT and share over some lines
    /**
     * @param list<array{author: string, net: int, share: int}> $lines
     *
     * @return array<string, array{net: int, share: int}>
     */
    public function totals(array $lines): array
    {
        $totals = [];
        foreach ($lines as $line) {
            $totals[$line['author']] = [
                'net' => ($totals[$line['author']]['net'] ?? 0) + $line['net'],
                'share' => ($totals[$line['author']]['share'] ?? 0) + $line['share'],
            ];
        }

        return $totals;
    }

    // The currency the amounts are in, the shop's
    public function currency(): string
    {
        return (string) ($this->configService->get('shop-currency') ?: 'EUR');
    }

    // The share of an author in percent, kept between 0 and 100
    public function share(): int
    {
        $value = $this->configService->get('payment-author-share');

        return max(0, min(100, null === $value || '' === $value ? self::DEFAULT_SHARE : (int) $value));
    }

    // The lines of some orders, one per work of an author they hold
    /**
     * @param iterable<Basket> $baskets
     *
     * @return list<array{date: \DateTimeImmutable, order: string, kind: string, work: string, author: string, collected: int, net: int, share: int}>
     */
    public function lines(iterable $baskets): array
    {
        $percent = $this->share();
        $lines = [];
        foreach ($baskets as $basket) {
            $date = \DateTimeImmutable::createFromInterface($basket->getInvoiceDate() ?? $basket->getPayment()?->getCreation() ?? $basket->getCreation() ?? new \DateTimeImmutable());
            foreach ($this->collected($basket) as [$kind, $work, $author, $collected, $net]) {
                $lines[] = [
                    'date' => $date,
                    'order' => (string) $basket->getNumber(),
                    'kind' => $kind,
                    'work' => $work,
                    'author' => $author,
                    'collected' => $collected,
                    'net' => $net,
                    'share' => (int) round($net * $percent / 100),
                ];
            }
        }

        return $lines;
    }

    // Each work of an author an order holds, with what was collected for it and that amount before VAT, in cents
    /** @return list<array{string, string, string, int, int}> */
    private function collected(Basket $basket): array
    {
        [$discountRate, $keptRate] = $this->rates($basket);

        $collected = [];
        foreach ($basket->getItems() as $kind => $lines) {
            $provider = $this->registry->get((string) $kind);
            if (null === $provider) {
                continue;
            }
            foreach ($lines as $code => $line) {
                $amount = max(0.0, (int) ($line['total'] ?? 0) * (1 - $discountRate)) * $keptRate;
                $collected = [...$collected, ...$this->works($provider, (string) $kind, (string) $code, $amount, (float) ($line['item']['vat'] ?? 0))];
            }
        }

        return $collected;
    }

    // The works of an author a line covers, its amount split evenly between all its works
    /** @return list<array{string, string, string, int, int}> */
    private function works(AuthorStatementProviderInterface $provider, string $kind, string $code, float $amount, float $vat): array
    {
        $works = $provider->getWorks($code);
        $each = (int) round($amount / max(1, \count($works)));

        $found = [];
        foreach ($works as $work) {
            $author = $provider->getAuthor($work);
            if (null !== $author && '' !== $author) {
                $found[] = [$kind, $work, $author, $each, $each - VatCalculator::included($each, $vat)];
            }
        }

        return $found;
    }

    // What a promotional code takes off the lines it lowers, as a fraction of each (a gift card pays an order, it discounts nothing, and is never lowered itself), and the fraction of the order kept: none once refunded in full (a gift card it used being credited back), otherwise what the provider charged less what it handed back
    /** @return array{float, float} */
    private function rates(Basket $basket): array
    {
        $sum = 0;
        $giftCards = 0;
        foreach ($basket->getItems() as $kind => $lines) {
            foreach ($lines as $line) {
                $sum += (int) ($line['total'] ?? 0);
                $giftCards += $this->isGiftCard((string) $kind, $line) ? (int) ($line['total'] ?? 0) : 0;
            }
        }

        $discount = Basket::CODE_KIND_GIFT_CARD === $basket->getDiscountKind() ? 0 : $basket->getDiscountAmount();
        $discountRate = $sum - $giftCards > 0 ? min(1.0, $discount / ($sum - $giftCards)) : 0.0;
        $payable = $basket->getPayable();
        $keptRate = $payable > 0 ? max(0, $payable - $basket->getRefundedAmount()) / $payable : 1.0;

        return [$discountRate, BasketStatus::Refunded === $basket->getStatus() ? 0.0 : $keptRate];
    }

    // Whether a line is money bought in advance, which a promotional code never lowers
    /** @param array<string, mixed> $line */
    private function isGiftCard(string $kind, array $line): bool
    {
        return $this->itemProviderRegistry->has($kind) && ($this->itemProviderRegistry->get($kind)->getContentFlags($line) & Basket::CONTENT_FLAG_GIFT_CARD) > 0;
    }
}
