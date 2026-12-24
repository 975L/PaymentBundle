<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Entity;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Enum\SubscriptionStatus;
use c975L\PaymentBundle\Repository\SubscriptionRepository;
use c975L\UiBundle\Entity\Trait\UserTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

// A member's subscription to an offer, mirrored from the provider that charges it: the site reads access from this row alone, never from the provider while a page renders. Each period paid is an order of its own (see BasketService::recordSubscriptionCharge()), so invoices, refunds and accounting stay the orders'
#[ORM\Entity(repositoryClass: SubscriptionRepository::class)]
#[ORM\Table(name: 'payment_subscription')]
#[ORM\UniqueConstraint(name: 'gateway_subscription', columns: ['gateway', 'gateway_subscription_id'])]
#[ORM\Index(name: 'subscription_user_status', columns: ['user_id', 'status'])]
class Subscription implements \Stringable
{
    // The subscriber, set null when the account goes: the row stays for the orders it charged, the subscription having been ended at the provider first (see AccountDeletionSubscriber)
    use UserTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // Where its orders are confirmed and its notices sent, written at subscription: the account may be gone when the last period's refund comes back
    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Length(max: 180)]
    private ?string $email = null;

    // The language its e-mails are written in, the one it was taken out in
    #[ORM\Column(length: 5, nullable: true)]
    #[Assert\Length(max: 5)]
    private ?string $locale = null;

    #[ORM\Column(length: 16, enumType: SubscriptionStatus::class)]
    private SubscriptionStatus $status = SubscriptionStatus::Incomplete;

    // The end of the period paid, after which a canceled subscription stops opening anything
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $periodEnd = null;

    #[ORM\Column]
    private bool $cancelAtPeriodEnd = false;

    // When the member waived their right of withdrawal at subscription, the content being open at once (art. L 221-28 of the French consumer code)
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $withdrawalWaived = null;

    // When it opens and is first charged, for a member who kept their right of withdrawal; null when it started at once
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $startsAt = null;

    // The period end the renewal notice was sent for, so a nightly pass sends it once per period
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $renewalNotified = null;

    // What the subscription pays for when the site sells one per thing (a family, a workspace...) rather than per member, whoever of its members pays
    #[ORM\Column(length: 64, nullable: true)]
    #[Assert\Length(max: 64)]
    private ?string $reference = null;

    // The name of that thing when it was taken out, shown beside the offer's
    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $referenceLabel = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creation;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $modification;

    public function __construct(
        #[ORM\Column(length: 32)]
        #[Assert\Length(max: 32)]
        private string $gateway,
        #[ORM\Column(length: 128)]
        #[Assert\Length(max: 128)]
        private string $gatewaySubscriptionId,
        #[ORM\Column(length: 128)]
        #[Assert\Length(max: 128)]
        private string $gatewayCustomerId,
        // The offer's id (see SubscriptionOffer), which the site reads to know what it opens
        #[ORM\Column(length: 64)]
        #[Assert\Length(max: 64)]
        private string $offer,
        // Named apart from the property, INTERVAL being a reserved word of MySQL and MariaDB
        #[ORM\Column(name: 'billing_interval', length: 8, enumType: SubscriptionInterval::class)]
        private SubscriptionInterval $interval,
        // What a period costs, frozen at subscription, in cents VAT included
        #[ORM\Column]
        #[Assert\Positive]
        private int $amount,
        #[ORM\Column(length: 3)]
        #[Assert\Length(max: 3)]
        private string $currency,
        // A rehearsal is charged with test keys and never opens anything real
        #[ORM\Column]
        private bool $testMode = false,
    ) {
        $this->creation = new \DateTimeImmutable();
        $this->modification = $this->creation;
    }

    public function __toString(): string
    {
        return $this->offer . ' ' . $this->gatewaySubscriptionId;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function setLocale(?string $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    public function getGateway(): string
    {
        return $this->gateway;
    }

    public function getGatewaySubscriptionId(): string
    {
        return $this->gatewaySubscriptionId;
    }

    public function getGatewayCustomerId(): string
    {
        return $this->gatewayCustomerId;
    }

    public function getOffer(): string
    {
        return $this->offer;
    }

    public function getInterval(): SubscriptionInterval
    {
        return $this->interval;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function isTestMode(): bool
    {
        return $this->testMode;
    }

    public function getStatus(): SubscriptionStatus
    {
        return $this->status;
    }

    public function getPeriodEnd(): ?\DateTimeImmutable
    {
        return $this->periodEnd;
    }

    public function isCancelAtPeriodEnd(): bool
    {
        return $this->cancelAtPeriodEnd;
    }

    // The offer and period a store subscription is on now, a member switching period inside the store keeping the same subscription; the amount of the new period is frozen then, a price changed later leaving it as it was
    public function changePlan(string $offer, SubscriptionInterval $interval, int $amount): static
    {
        if ($offer !== $this->offer || $interval !== $this->interval) {
            $this->offer = $offer;
            $this->interval = $interval;
            $this->amount = $amount;
            $this->modification = new \DateTimeImmutable();
        }

        return $this;
    }

    // Handed to who bought it again under another token, Apple keeping one subscription per group and store account for life
    public function reassign(string $gatewayCustomerId, UserInterface $user, ?string $reference, ?string $referenceLabel): static
    {
        $this->gatewayCustomerId = $gatewayCustomerId;
        $this->reference = $reference;
        $this->referenceLabel = $referenceLabel;

        return $this->setUser($user);
    }

    // The state the provider holds, written over the row: whatever event brought it, the latest read is the truth
    public function sync(SubscriptionStatus $status, ?\DateTimeImmutable $periodEnd, bool $cancelAtPeriodEnd): static
    {
        $this->status = $status;
        $this->periodEnd = $periodEnd;
        $this->cancelAtPeriodEnd = $cancelAtPeriodEnd;
        $this->modification = new \DateTimeImmutable();

        return $this;
    }

    // Whether it opens what it sells now: held, started, and its first charge not refused
    public function grantsAccess(?\DateTimeImmutable $now = null): bool
    {
        return $this->isHeld($now) && !$this->isWaiting($now) && !$this->isFirstChargeRefused();
    }

    // Whether the bank refused the first charge of a start put off: past due without a period ever paid, where a renewal retried keeps its access. Counted in UTC as Stripe does, a change of time not moving the period end past it
    private function isFirstChargeRefused(): bool
    {
        return SubscriptionStatus::PastDue === $this->status && null !== $this->startsAt && $this->periodEnd <= $this->startsAt->setTimezone(new \DateTimeZone('UTC'))->modify('+1 ' . $this->interval->value);
    }

    // Whether it stands for its offer, open or waiting for its start, so the same one is not taken out twice; a test one never
    public function isHeld(?\DateTimeImmutable $now = null): bool
    {
        if ($this->testMode || !$this->status->grantsAccess()) {
            return false;
        }

        return null === $this->periodEnd || $this->periodEnd > ($now ?? new \DateTimeImmutable());
    }

    // Whether it is confirmed but not started, nothing being charged nor opened until then
    public function isWaiting(?\DateTimeImmutable $now = null): bool
    {
        return $this->status->grantsAccess() && null !== $this->startsAt && $this->startsAt > ($now ?? new \DateTimeImmutable());
    }

    public function getStartsAt(): ?\DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function setStartsAt(?\DateTimeImmutable $startsAt): static
    {
        $this->startsAt = $startsAt;

        return $this;
    }

    public function getWithdrawalWaived(): ?\DateTimeImmutable
    {
        return $this->withdrawalWaived;
    }

    public function setWithdrawalWaived(?\DateTimeImmutable $withdrawalWaived): static
    {
        $this->withdrawalWaived = $withdrawalWaived;

        return $this;
    }

    public function getRenewalNotified(): ?\DateTimeImmutable
    {
        return $this->renewalNotified;
    }

    public function setRenewalNotified(?\DateTimeImmutable $renewalNotified): static
    {
        $this->renewalNotified = $renewalNotified;

        return $this;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function setReference(?string $reference): static
    {
        $this->reference = $reference;

        return $this;
    }

    public function getReferenceLabel(): ?string
    {
        return $this->referenceLabel;
    }

    public function setReferenceLabel(?string $referenceLabel): static
    {
        $this->referenceLabel = $referenceLabel;

        return $this;
    }

    public function getCreation(): \DateTimeImmutable
    {
        return $this->creation;
    }

    public function getModification(): \DateTimeImmutable
    {
        return $this->modification;
    }
}
