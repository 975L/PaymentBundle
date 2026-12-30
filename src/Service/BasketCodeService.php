<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Service;

use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Entity\Discount;
use c975L\PaymentBundle\Entity\GiftCard;
use c975L\PaymentBundle\Repository\BasketRepository;
use c975L\PaymentBundle\Repository\DiscountRepository;
use c975L\PaymentBundle\Repository\GiftCardRepository;
use Symfony\Contracts\Translation\TranslatorInterface;

// Tells a promotional code from a gift card, the customer holding a code and not a category, and allows one per basket: stacking is a rule nobody wrote, written here the day it is wanted
class BasketCodeService
{
    public function __construct(
        private readonly DiscountRepository $discountRepository,
        private readonly GiftCardRepository $giftCardRepository,
        private readonly TranslatorInterface $translator,
        private readonly PaymentTestModeInterface $testMode,
        private readonly BasketRepository $basketRepository,
    ) {
    }

    // Pure evaluation of a typed code against a basket, writing nothing so it can be re-run on every change
    /**
     * @param int $itemsTotal    the items alone, shipping excluded
     * @param int $giftCardTotal what of those items are gift cards, which a promotional code is never taken off
     *
     * @return array{kind: string|null, code: string|null, amount: int, error: string|null}
     */
    public function resolve(string $code, int $itemsTotal, int $giftCardTotal, int $shipping, string $currency): array
    {
        $code = mb_strtoupper(trim($code));

        if ('' === $code) {
            return $this->refused('error.code_unknown');
        }

        // Tries the typed code as is, then without separators, since cards print as "ABCD-EFGH-JKLM-NPQR" and are stored bare
        $candidates = [$code];
        $compact = (string) preg_replace('/[\s\-]+/u', '', $code);
        if ($compact !== $code && '' !== $compact) {
            $candidates[] = $compact;
        }

        foreach ($candidates as $candidate) {
            $discount = $this->discountRepository->findOneByCode($candidate);
            if (null !== $discount) {
                return $this->resolveDiscount($discount, $itemsTotal, $giftCardTotal, $currency);
            }

            $giftCard = $this->giftCardRepository->findOneByCode($candidate);
            if (null !== $giftCard) {
                return $this->resolveGiftCard($giftCard, $itemsTotal, $shipping, $currency);
            }
        }

        return $this->refused('error.code_unknown');
    }

    // The same reading against a basket, for whoever holds one rather than its figures
    public function resolveForBasket(string $code, Basket $basket, int $giftCardTotal = 0): array
    {
        return $this->resolve($code, (int) $basket->getTotal(), $giftCardTotal, (int) $basket->getShipping(), (string) $basket->getCurrency());
    }

    // Writes a resolution onto the basket, or clears it - the totals themselves are BasketService's, which is the only place that knows what a basket adds up to
    public function apply(Basket $basket, array $resolution): void
    {
        if (null === $resolution['kind']) {
            $this->clear($basket);

            return;
        }

        $basket
            ->setDiscountCode($resolution['code'])
            ->setDiscountKind($resolution['kind'])
            ->setDiscountAmount($resolution['amount'])
        ;
    }

    public function clear(Basket $basket): void
    {
        $basket
            ->setDiscountCode(null)
            ->setDiscountKind(null)
            ->setDiscountAmount(0)
        ;
    }

    // Claims the code at validation, marker first then debit so retries debit once, the database deciding, redone by paid()
    public function claim(Basket $basket): bool
    {
        if (null === $basket->getDiscountCode() || $basket->getDiscountAmount() <= 0) {
            return true;
        }

        // A second request on this basket got there first, and the amount is set aside already
        if (!$this->basketRepository->markCodeClaimed($basket)) {
            return true;
        }

        if (!$this->redeem($basket)) {
            $this->basketRepository->markCodeReleased($basket);

            return false;
        }

        $basket->setDiscountClaimed(true);

        return true;
    }

    // Returns what claim() set aside when an order is dropped, the database deciding as the entity may be stale
    public function release(Basket $basket): void
    {
        if (null === $basket->getDiscountCode() || !$this->basketRepository->markCodeReleased($basket)) {
            return;
        }

        $basket->setDiscountClaimed(false);

        if (Basket::CODE_KIND_GIFT_CARD === $basket->getDiscountKind()) {
            $giftCard = $this->giftCardRepository->findOneByCode($basket->getDiscountCode());
            if (null !== $giftCard) {
                $this->giftCardRepository->creditAmount($giftCard, $basket->getDiscountAmount());
            }

            return;
        }

        $discount = $this->discountRepository->findOneByCode($basket->getDiscountCode());
        if (null !== $discount) {
            $this->discountRepository->releaseUse($discount);
        }
    }

    // Spends the code amount if still available, database statements deciding with resolve()'s conditions
    private function redeem(Basket $basket): bool
    {
        $code = (string) $basket->getDiscountCode();

        if (Basket::CODE_KIND_GIFT_CARD === $basket->getDiscountKind()) {
            $giftCard = $this->giftCardRepository->findOneByCode($code);

            return null !== $giftCard && $this->giftCardRepository->claimAmount($giftCard, $basket->getDiscountAmount());
        }

        $discount = $this->discountRepository->findOneByCode($code);

        return null !== $discount && $this->discountRepository->claimUse($discount);
    }

    // Gives back to the gift card what a refunded order took off it, once (see BasketRepository::claimRefunded()), and says whether there was a card to credit - a promotional code's quota is not handed back
    public function restore(Basket $basket): bool
    {
        $code = $basket->getDiscountCode();

        if (null === $code || $basket->getDiscountAmount() <= 0 || Basket::CODE_KIND_GIFT_CARD !== $basket->getDiscountKind()) {
            return true;
        }

        $giftCard = $this->giftCardRepository->findOneByCode($code);
        if (null === $giftCard) {
            return false;
        }

        $this->giftCardRepository->creditAmount($giftCard, $basket->getDiscountAmount());

        return true;
    }

    /**
     * @return array{kind: string|null, code: string|null, amount: int, error: string|null}
     */
    private function resolveDiscount(Discount $discount, int $itemsTotal, int $giftCardTotal, string $currency): array
    {
        if (!$discount->isActive()) {
            return $this->refused('error.code_unknown');
        }

        $wrongMode = $this->wrongMode($discount->isTestMode());
        if (null !== $wrongMode) {
            return $wrongMode;
        }

        $now = new \DateTimeImmutable();
        if ((null !== $discount->getValidFrom() && $discount->getValidFrom() > $now) || (null !== $discount->getValidUntil() && $discount->getValidUntil() < $now)) {
            return $this->refused('error.code_expired');
        }

        // Zero means as many as come; anything else is a quota the settled orders have already eaten into
        if ($discount->getMaxUses() > 0 && $discount->getUsedCount() >= $discount->getMaxUses()) {
            return $this->refused('error.code_exhausted');
        }

        // A code written in one currency says nothing about a basket priced in another, and a converted amount would be a rate nobody wrote
        if (null !== $discount->getCurrency() && $discount->getCurrency() !== mb_strtoupper($currency)) {
            return $this->refused('error.code_unknown');
        }

        // The gift cards of the basket are not what a promotion is written against: money bought in advance, discounted, is money the shop gives away twice
        $base = $this->discountBase($itemsTotal, $giftCardTotal);

        // Compared before anything is taken off, like the free-shipping threshold: a minimum met by the basket the customer built is met, whatever the code then removes
        if ($base < $discount->getMinimumTotal()) {
            return $this->refused('error.code_minimum', ['%amount%' => number_format($discount->getMinimumTotal() / 100, 2, ',', ' ')]);
        }

        if ($base <= 0) {
            return $this->refused('error.code_nothing_to_discount');
        }

        $amount = Discount::KIND_PERCENTAGE === $discount->getKind()
            ? intdiv($base * $discount->getValue(), 100)
            : $discount->getValue();

        return [
            'kind' => Basket::CODE_KIND_DISCOUNT,
            'code' => $discount->getCode(),
            // Never more than what it is taken off: a 20 € code on a 15 € basket takes 15, and the shop owes nobody the difference
            'amount' => min($amount, $base),
            'error' => null,
        ];
    }

    /**
     * @return array{kind: string|null, code: string|null, amount: int, error: string|null}
     */
    private function resolveGiftCard(GiftCard $giftCard, int $itemsTotal, int $shipping, string $currency): array
    {
        if (!$giftCard->isActive()) {
            return $this->refused('error.code_unknown');
        }

        $wrongMode = $this->wrongMode($giftCard->isTestMode());
        if (null !== $wrongMode) {
            return $wrongMode;
        }

        if (null !== $giftCard->getValidUntil() && $giftCard->getValidUntil() < new \DateTimeImmutable()) {
            return $this->refused('error.code_expired');
        }

        if ($giftCard->getCurrency() !== mb_strtoupper($currency)) {
            return $this->refused('error.code_wrong_currency');
        }

        if ($giftCard->getBalance() <= 0) {
            return $this->refused('error.code_no_balance');
        }

        // A card is money and not a promotion, so it pays the shipping too - what it cannot do is pay more than the order costs, the rest staying on it for the next one
        $payable = max(0, $itemsTotal + $shipping);

        if ($payable <= 0) {
            return $this->refused('error.code_nothing_to_discount');
        }

        return [
            'kind' => Basket::CODE_KIND_GIFT_CARD,
            'code' => $giftCard->getCode(),
            'amount' => min($giftCard->getBalance(), $payable),
            'error' => null,
        ];
    }

    // Refuses other-mode codes, live shops answering "no such code" to strangers, test shops explaining
    /** @return array{kind: null, code: null, amount: 0, error: string}|null null when the code belongs to the mode the shop is charging in */
    private function wrongMode(bool $codeIsTest): ?array
    {
        $shopIsTest = $this->testMode->isEnabled();

        if ($codeIsTest === $shopIsTest) {
            return null;
        }

        return $this->refused($shopIsTest ? 'error.code_live_in_test_mode' : 'error.code_unknown');
    }

    // See CONTENT_FLAG_GIFT_CARD: whoever sells a card says so on its basket entry, and this is the whole of what that flag is read for
    private function discountBase(int $itemsTotal, int $giftCardTotal): int
    {
        return max(0, $itemsTotal - max(0, $giftCardTotal));
    }

    /**
     * @return array{kind: null, code: null, amount: 0, error: string}
     */
    private function refused(string $message, array $parameters = []): array
    {
        return ['kind' => null, 'code' => null, 'amount' => 0, 'error' => $this->translator->trans($message, $parameters, 'payment')];
    }
}
