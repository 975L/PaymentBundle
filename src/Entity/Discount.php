<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Entity;

use c975L\PaymentBundle\Repository\DiscountRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

// A promotional code, written by hand in the back office and offered to whoever the shop hands it to - collective by nature, where a GiftCard is one bearer's own money
#[ORM\Entity(repositoryClass: DiscountRepository::class)]
#[ORM\Table(name: 'payment_discount')]
#[ORM\UniqueConstraint(name: 'uniq_discount_code', columns: ['code'])]
class Discount implements \Stringable
{
    // Taken off as a share of what the basket holds, or as a fixed sum - the only two ways a shop ever writes a promotion
    public const string KIND_PERCENTAGE = 'percentage';
    public const string KIND_AMOUNT = 'amount';

    public const array KINDS = [self::KIND_PERCENTAGE, self::KIND_AMOUNT];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // Stored as it is typed, in upper case: a customer reading a code off a flyer types it however they like, and DiscountService normalises before looking it up
    #[ORM\Column(length: 40)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 40)]
    private ?string $code = null;

    #[ORM\Column(length: 20)]
    #[Assert\Length(max: 20)]
    private string $kind = self::KIND_PERCENTAGE;

    // A share out of a hundred, or a sum in the currency's smallest unit - which of the two is read off $kind, one column rather than two nullable ones nobody could tell apart
    #[ORM\Column]
    #[Assert\Positive]
    private int $value = 0;

    // Left empty on a code that is offered in one currency only through the shop's own setting: an amount taken off a basket in another currency would be a rate nobody wrote
    #[ORM\Column(length: 5, nullable: true)]
    #[Assert\Length(max: 5)]
    private ?string $currency = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $validFrom = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $validUntil = null;

    // What the basket has to hold before the code applies, in cents - compared against the items alone, never against the shipping
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $minimumTotal = 0;

    // How many orders may use it, zero meaning as many as come
    #[ORM\Column]
    private int $maxUses = 0;

    // Raised when an order takes the code at validation, and lowered when it gives it back: a basket abandoned at the payment page burns none of the quota for long (see BasketCodeService::claim())
    #[ORM\Column]
    private int $usedCount = 0;

    // The switch that takes a code out of circulation without deleting it, and so without losing what it was used on
    #[ORM\Column]
    private bool $active = true;

    // Whether it was born while the shop was charging with the provider's test keys. Read by BasketCodeService, which never lets the two mix: a card issued by a rehearsal is not money, and a real code must not be spent on an order nobody is charged for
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

    // Normalised on the way in rather than at every lookup: the column is unique, and two rows differing by their case would both be reachable by the same typed code
    public function setCode(?string $code): static
    {
        $this->code = null === $code ? null : mb_strtoupper(trim($code));

        return $this;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function setKind(string $kind): static
    {
        $this->kind = \in_array($kind, self::KINDS, true) ? $kind : self::KIND_PERCENTAGE;

        return $this;
    }

    public function getValue(): int
    {
        return $this->value;
    }

    public function setValue(int $value): static
    {
        $this->value = max(0, $value);

        return $this;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function setCurrency(?string $currency): static
    {
        $this->currency = null === $currency || '' === trim($currency) ? null : mb_strtoupper(trim($currency));

        return $this;
    }

    public function getValidFrom(): ?\DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function setValidFrom(?\DateTimeInterface $validFrom): static
    {
        $this->validFrom = null === $validFrom ? null : \DateTimeImmutable::createFromInterface($validFrom);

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

    public function getMinimumTotal(): int
    {
        return $this->minimumTotal;
    }

    public function setMinimumTotal(int $minimumTotal): static
    {
        $this->minimumTotal = max(0, $minimumTotal);

        return $this;
    }

    public function getMaxUses(): int
    {
        return $this->maxUses;
    }

    public function setMaxUses(int $maxUses): static
    {
        $this->maxUses = max(0, $maxUses);

        return $this;
    }

    public function getUsedCount(): int
    {
        return $this->usedCount;
    }

    public function setUsedCount(int $usedCount): static
    {
        $this->usedCount = max(0, $usedCount);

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

    public function isTestMode(): bool
    {
        return $this->testMode;
    }

    public function setTestMode(bool $testMode): static
    {
        $this->testMode = $testMode;

        return $this;
    }

    // A share above a hundred takes off more than the basket holds, and a code ending before it starts is never valid
    #[Assert\Callback]
    public function validateRule(ExecutionContextInterface $context): void
    {
        if (self::KIND_PERCENTAGE === $this->kind && $this->value > 100) {
            $context->buildViolation('text.discount_percentage_too_high')
                ->setTranslationDomain('payment')
                ->atPath('value')
                ->addViolation();
        }

        if (null !== $this->validFrom && null !== $this->validUntil && $this->validFrom > $this->validUntil) {
            $context->buildViolation('text.discount_dates_reversed')
                ->setTranslationDomain('payment')
                ->atPath('validUntil')
                ->addViolation();
        }
    }
}
