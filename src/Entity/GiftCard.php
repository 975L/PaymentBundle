<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Entity;

use c975L\ConfigBundle\Attribute\ActivityLogUnnamed;
use c975L\PaymentBundle\Repository\GiftCardRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

// Prepaid money held by code bearer with a decreasing balance, issued by purchase (GiftCardService::issue()), never typed
#[ORM\Entity(repositoryClass: GiftCardRepository::class)]
#[ORM\Table(name: 'payment_gift_card')]
#[ORM\UniqueConstraint(name: 'uniq_gift_card_code', columns: ['code'])]
#[ORM\UniqueConstraint(name: 'uniq_gift_card_share_token', columns: ['share_token'])]
#[ActivityLogUnnamed]
class GiftCard implements \Stringable
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // Long and random rather than readable: this is a bearer instrument, and anybody able to guess one spends somebody else's money (see GiftCardService::generateCode())
    #[ORM\Column(length: 40)]
    #[Assert\Length(max: 40)]
    private ?string $code = null;

    // Token in the card's address instead of the code, which urls would leak; nullable for cards predating the page
    #[ORM\Column(length: 32, nullable: true)]
    #[Assert\Length(max: 32)]
    private ?string $shareToken = null;

    // What it was worth the day it was issued, kept beside the balance so an order can say what was spent out of what
    #[ORM\Column]
    #[Assert\Positive]
    private int $initialAmount = 0;

    // What is left, in the currency's smallest unit. Goes down as orders are settled and never back up: a refund is a payment of its own, not a card being refilled
    #[ORM\Column]
    private int $balance = 0;

    #[ORM\Column(length: 5)]
    #[Assert\Length(max: 5)]
    private ?string $currency = null;

    // Empty on a card that never expires, which is what the law says of a voucher in most of Europe
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $validUntil = null;

    // The order that paid for it, by its number: what lets the confirmation email of that very order print the codes it bought, and an admin trace a card back to what created it
    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    private ?string $issuedByBasket = null;

    #[ORM\Column]
    private bool $active = true;

    // Card picture copied at sale so a design withdrawn from the catalogue does not blank cards still held
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $designImage = null;

    // The words printed on the recto beside the picture and the amount, copied for the same reason
    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $designText = null;

    // Whether the code is under a scratch panel, then absent from the page until rubbed off, safe from link preview robots
    #[ORM\Column(options: ['default' => true])]
    private bool $scratch = true;

    // Born in test mode or not, BasketCodeService never mixing test cards with real money
    #[ORM\Column]
    private bool $testMode = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $creation = null;

    public function __construct()
    {
        $this->creation = new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        return (string) $this->code;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(?string $code): static
    {
        $this->code = null === $code ? null : mb_strtoupper(trim($code));

        return $this;
    }

    public function getInitialAmount(): int
    {
        return $this->initialAmount;
    }

    public function setInitialAmount(int $initialAmount): static
    {
        $this->initialAmount = max(0, $initialAmount);

        return $this;
    }

    public function getBalance(): int
    {
        return $this->balance;
    }

    public function setBalance(int $balance): static
    {
        $this->balance = max(0, $balance);

        return $this;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function setCurrency(?string $currency): static
    {
        $this->currency = null === $currency ? null : mb_strtoupper(trim($currency));

        return $this;
    }

    public function getValidUntil(): ?\DateTimeImmutable
    {
        return $this->validUntil;
    }

    public function setValidUntil(?\DateTimeInterface $validUntil): static
    {
        $this->validUntil = null === $validUntil ? null : \DateTimeImmutable::createFromInterface($validUntil);

        return $this;
    }

    public function getIssuedByBasket(): ?string
    {
        return $this->issuedByBasket;
    }

    public function setIssuedByBasket(?string $issuedByBasket): static
    {
        $this->issuedByBasket = $issuedByBasket;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function getCreation(): ?\DateTimeImmutable
    {
        return $this->creation;
    }

    public function setCreation(?\DateTimeInterface $creation): static
    {
        $this->creation = null === $creation ? null : \DateTimeImmutable::createFromInterface($creation);

        return $this;
    }

    public function getShareToken(): ?string
    {
        return $this->shareToken;
    }

    public function setShareToken(?string $shareToken): static
    {
        $this->shareToken = $shareToken;

        return $this;
    }

    public function getDesignImage(): ?string
    {
        return $this->designImage;
    }

    public function setDesignImage(?string $designImage): static
    {
        $this->designImage = $designImage;

        return $this;
    }

    public function getDesignText(): ?string
    {
        return $this->designText;
    }

    public function setDesignText(?string $designText): static
    {
        $this->designText = $designText;

        return $this;
    }

    public function hasScratch(): bool
    {
        return $this->scratch;
    }

    public function setScratch(bool $scratch): static
    {
        $this->scratch = $scratch;

        return $this;
    }

    // What is left to spend, said as the card says it: a card switched off or out of date is worth nothing whatever its balance, and the page showing it must not print a figure the checkout would refuse
    public function isSpendable(): bool
    {
        return $this->active && $this->balance > 0 && (null === $this->validUntil || $this->validUntil >= new \DateTimeImmutable());
    }

    public function isTestMode(): bool
    {
        return $this->testMode;
    }

    public function setTestMode(bool $testMode): static
    {
        $this->testMode = $testMode;

        return $this;
    }
}
