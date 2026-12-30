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
use c975L\PaymentBundle\Contract\GiftCardDesign;
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Entity\GiftCard;
use c975L\PaymentBundle\Repository\GiftCardRepository;
use Doctrine\ORM\EntityManagerInterface;

// Issues the cards bought by a paid order, called by the selling bundle which knows which items are cards
class GiftCardService
{
    // No I, O, 0, 1: a code is read off a screen and typed on another, and those four are what a customer gets wrong. What is left is 32 characters, so each one carries 5 bits
    private const string ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    // Sixteen of them, i.e. 80 bits: this is a bearer instrument, and anybody able to guess one spends somebody else's money. Printed in groups of four, which is how a card is read out loud
    private const int LENGTH = 16;

    public function __construct(
        private readonly GiftCardRepository $giftCardRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly PaymentTestModeInterface $testMode,
        private readonly ConfigServiceInterface $configService,
    ) {
    }

    // Creates the card without flushing, as BasketService::paid() flushes once so a failed delivery leaves no card
    public function issue(int $amount, string $currency, ?Basket $basket = null, ?\DateTimeInterface $validUntil = null, ?GiftCardDesign $design = null): GiftCard
    {
        $giftCard = new GiftCard()
            ->setCode($this->generateCode())
            ->setShareToken($this->generateShareToken())
            ->setInitialAmount($amount)
            ->setBalance($amount)
            ->setCurrency($currency)
            ->setValidUntil($this->endOfDay($validUntil ?? $this->defaultValidUntil()))
            ->setIssuedByBasket($basket?->getNumber())
            // Copied and not pointed at, so the card goes on being the object it was sold as once the catalogue has moved on
            ->setDesignImage($design?->image)
            ->setDesignText($design?->text)
            ->setScratch($design->scratch ?? true)
            // Stamped at birth and never afterwards, in the mode of the order that bought it: a rehearsal must not leave spendable money behind once the shop goes live
            ->setTestMode($basket?->isTestMode() ?? $this->testMode->isEnabled())
        ;

        $this->entityManager->persist($giftCard);

        return $giftCard;
    }

    // The cards one order paid for - what its confirmation email prints, and nothing else has to be carried across the checkout for it.
    /** @return GiftCard[] */
    public function findIssuedBy(Basket $basket): array
    {
        $number = $basket->getNumber();

        return null === $number ? [] : $this->giftCardRepository->findByBasketNumber($number);
    }

    // Card validity is the shop's setting since law sets no ceiling, zero meaning no expiry, date printed on the card
    private function defaultValidUntil(): ?\DateTimeInterface
    {
        $months = (int) $this->configService->get('payment-gift-card-validity');

        return $months > 0 ? new \DateTimeImmutable('+' . $months . ' months') : null;
    }

    // A card is valid through the whole of its last day, not refused from its first second
    private function endOfDay(?\DateTimeInterface $date): ?\DateTimeInterface
    {
        return null === $date ? null : \DateTimeImmutable::createFromInterface($date)->setTime(23, 59, 59);
    }

    // Retries until the code is unused, as a collision would give a customer another's balance
    public function generateCode(): string
    {
        do {
            $code = $this->randomCode();
        } while (null !== $this->giftCardRepository->findOneByCode($code));

        return $code;
    }

    // 128-bit hex address token, longer than the code and basket share token since it opens money for a year
    public function generateShareToken(): string
    {
        do {
            $token = bin2hex(random_bytes(16));
        } while (null !== $this->giftCardRepository->findOneByShareToken($token));

        return $token;
    }

    private function randomCode(): string
    {
        $code = '';
        $last = \strlen(self::ALPHABET) - 1;

        for ($i = 0; $i < self::LENGTH; ++$i) {
            $code .= self::ALPHABET[random_int(0, $last)];
        }

        return $code;
    }
}
