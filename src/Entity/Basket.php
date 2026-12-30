<?php

/*
 * (c) 2025: 975L <contact@975l.com>
 * (c) 2025: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Entity;

use c975L\PaymentBundle\Contract\BasketLine;
use c975L\PaymentBundle\Enum\BasketStatus;
use c975L\PaymentBundle\Repository\BasketRepository;
use c975L\UiBundle\Entity\Trait\CreationTrait;
use c975L\UiBundle\Entity\Trait\ModificationTrait;
use c975L\UiBundle\Entity\Trait\UserTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: BasketRepository::class)]
#[ORM\Table(name: 'payment_basket')]
#[ORM\UniqueConstraint(name: 'uniq_basket_invoice_number', columns: ['invoice_number'])]
#[ORM\UniqueConstraint(name: 'uniq_basket_credit_note_number', columns: ['credit_note_number'])]
#[UniqueEntity('number')]
class Basket implements \Stringable
{
    use CreationTrait;
    use ModificationTrait;

    // The account that placed the order, set null when it goes: a paid order stays for the accounting retention
    use UserTrait;

    public const CONTENT_FLAG_DIGITAL = 1;
    public const CONTENT_FLAG_PHYSICAL = 2;
    public const CONTENT_FLAG_CF_SHIPPING = 4;
    public const CONTENT_FLAG_CF_DIGITAL = 8;
    public const CONTENT_FLAG_SERVICE = 16;
    // Gift card line, excluded from promotional discounts since discounting cards or card-bought cards is a loop the shop pays
    public const CONTENT_FLAG_GIFT_CARD = 32;

    // Pre-defined flags
    public const FLAG_PRODUCT_MIXED = self::CONTENT_FLAG_DIGITAL | self::CONTENT_FLAG_PHYSICAL; // 3
    public const FLAG_CF_MIXED = self::CONTENT_FLAG_CF_DIGITAL | self::CONTENT_FLAG_CF_SHIPPING; // 12
    public const FLAG_DIGITAL_ONLY = self::CONTENT_FLAG_DIGITAL | self::CONTENT_FLAG_CF_DIGITAL; // 9
    public const FLAG_NEEDS_SHIPPING = self::CONTENT_FLAG_PHYSICAL | self::CONTENT_FLAG_CF_SHIPPING; // 6
    public const FLAG_SERVICE_ONLY = self::CONTENT_FLAG_SERVICE; // 16
    public const FLAG_NO_SHIPPING = self::FLAG_DIGITAL_ONLY | self::FLAG_SERVICE_ONLY; // 25
    public const FLAG_MIXED = self::FLAG_DIGITAL_ONLY | self::FLAG_NEEDS_SHIPPING | self::FLAG_SERVICE_ONLY; // 31

    // The two kinds of code the one input of the basket page accepts, told apart by the service rather than by the customer (see BasketCodeService)
    public const CODE_KIND_DISCOUNT = 'discount';
    public const CODE_KIND_GIFT_CARD = 'gift_card';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, nullable: true, unique: true)]
    #[Assert\Length(max: 20)]
    private ?string $number = null;

    #[ORM\Column(length: 16, nullable: true)]
    #[Assert\Length(max: 16)]
    private ?string $securityToken = null;

    // The second secret of an order, handed to whoever is asked to pay: it opens what is being bought and nothing of who it is for, where the token above would disclose the recipient's address
    #[ORM\Column(length: 16, nullable: true, unique: true)]
    #[Assert\Length(max: 16)]
    private ?string $shareToken = null;

    // Browser-kept secret restoring an anonymous basket after PHP recycles the session, 24 minutes by default
    #[ORM\Column(length: 16, nullable: true, unique: true)]
    #[Assert\Length(max: 16)]
    private ?string $recoveryToken = null;

    #[ORM\Column]
    private array $items = [];

    // Provider data kept by item kind until delivery, persisted since the payment webhook carries no customer session
    #[ORM\Column(nullable: true)]
    private ?array $checkoutData = null;

    #[ORM\Column(length: 50, enumType: BasketStatus::class)]
    private BasketStatus $status = BasketStatus::New;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 100)]
    private ?string $email = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $name = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $address = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $city = null;

    #[ORM\Column(length: 10, nullable: true)]
    #[Assert\Length(max: 10)]
    private ?string $zip = null;

    #[ORM\Column(length: 50, nullable: true)]
    #[Assert\Length(max: 50)]
    private ?string $country = null;

    // The business the invoice is made out to, when the buyer orders for one rather than for themselves
    #[ORM\Column(length: 128, nullable: true)]
    #[Assert\Length(max: 128)]
    private ?string $company = null;

    // Printed on a business invoice, stored as typed once spaces and dots are dropped (FR12345678901)
    #[ORM\Column(length: 32, nullable: true)]
    #[Assert\Length(max: 32)]
    private ?string $vatNumber = null;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private ?int $total = null;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private ?int $shipping = null;

    // The code the customer typed, kept as it was resolved rather than re-read at display time: a code deleted or expired after the order was paid must not change what that order says it was charged
    #[ORM\Column(length: 40, nullable: true)]
    #[Assert\Length(max: 40)]
    private ?string $discountCode = null;

    // Which of the two the code turned out to be, one of the CODE_KIND_* above
    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    private ?string $discountKind = null;

    // What it actually took off, in cents - recomputed on every change of the basket (see BasketService::updateTotals()) and frozen once the order is validated
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $discountAmount = 0;

    // Whether the amount was already claimed by validate() (BasketCodeService::claim()), so release returns it and paid() skips it
    #[ORM\Column(options: ['default' => false])]
    private bool $discountClaimed = false;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private ?int $quantity = null;

    #[ORM\Column(length: 5)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 5)]
    private ?string $currency = null;

    #[ORM\Column(type: 'smallint')]
    private int $contentflags = 0;

    // Unique: a payment pays for one basket only, its inverse side being a lazy collection (see Payment::$baskets)
    #[ORM\ManyToOne(inversedBy: 'baskets')]
    #[ORM\JoinColumn(unique: true)]
    private ?Payment $payment = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $itemsShipped = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $counterpartsShipped = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $downloaded = null;

    // When the payer ticked the waiver of their right of withdrawal: the proof the seller keeps of an express waiver, null where none was asked
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $withdrawalWaived = null;

    // When the order left the active list: kept ten years for accounting but archived after warranty as the CNIL asks
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $archived = null;

    // When money was last handed back, partial refunds included, shown with the status and used by PaymentAlertProvider
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $refundedAt = null;

    // Total refunded so far in smallest currency unit, partial refunds leaving the order paid for the shopkeeper to decide
    #[ORM\Column(options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private int $refundedAmount = 0;

    // Reminders sent for an abandoned basket, not using "modification" which the purge reads and would be pushed back
    #[ORM\Column(type: 'smallint', options: ['default' => 0])]
    private int $remindersSent = 0;

    // Day the customer opted out of reminders, which follow their own unpaid order and so are sent unasked until then
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $reminderOptOutAt = null;

    // Order language for later e-mails sent by cron or admin, null on old orders which use the site language
    #[ORM\Column(length: 5, nullable: true)]
    #[Assert\Length(max: 5)]
    private ?string $locale = null;

    // Invoice issue date kept with its number, as "modification" changes and would redate a mailed invoice
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $invoiceDate = null;

    // Whether checkout used test keys, stamped at freeze since the toggle may flip; InvoiceService numbers no such order
    #[ORM\Column]
    private bool $testMode = false;

    // Invoice number drawn once at payment (InvoiceService::assign()), null on old or unpaid orders
    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30)]
    private ?string $invoiceNumber = null;

    // Seller block frozen with the invoice number so it stays reproducible six years, null on older orders using live values
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $invoiceSeller = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $invoiceSellerAddress = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $invoiceSellerEmail = null;

    // Registration, VAT number or exemption article, frozen since crossing the VAT threshold must not change past invoices
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $invoiceMentions = null;

    // Credit note for a full refund or lost chargeback, own series (InvoiceService::assignCreditNote()), null otherwise
    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30)]
    private ?string $creditNoteNumber = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $creditNoteDate = null;

    // Gift card recipient and message, one address per order since buying two cards for the same person is common
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Email]
    #[Assert\Length(max: 255)]
    private ?string $giftCardRecipientEmail = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $giftCardRecipientMessage = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $message = null;

    // Answer to the basket page JavaScript without the three secrets guarding tracking, shared payment and basket
    public function toArray(): array
    {
        $vars = get_object_vars($this);
        unset($vars['securityToken'], $vars['shareToken'], $vars['recoveryToken'], $vars['discountClaimed']);
        // Read through the getter rather than off the property, so the page is handed the same shape the templates are
        $vars['items'] = $this->getItems();

        return $vars;
    }

    public function __toString(): string
    {
        return $this->number ?? '';
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): ?string
    {
        return $this->number;
    }

    public function setNumber(?string $number): static
    {
        $this->number = $number;

        return $this;
    }

    public function getRecoveryToken(): ?string
    {
        return $this->recoveryToken;
    }

    public function setRecoveryToken(?string $recoveryToken): static
    {
        $this->recoveryToken = $recoveryToken;

        return $this;
    }

    public function getSecurityToken(): ?string
    {
        return $this->securityToken;
    }

    public function setSecurityToken(?string $securityToken): self
    {
        $this->securityToken = $securityToken;

        return $this;
    }

    // Every line brought up to the shape the code reads, which is the one place an order written years ago is caught up with (see BasketLine::normalize())
    public function getItems(): array
    {
        return array_map(
            static fn (array $itemsOfThisKind): array => array_map(BasketLine::normalize(...), $itemsOfThisKind),
            $this->items
        );
    }

    // The page of the site an order written by BasketService::createOrder() leads back to, null for any other
    public function getReturnUrl(): ?string
    {
        foreach ($this->items as $itemsOfThisKind) {
            foreach ($itemsOfThisKind as $line) {
                return $line['returnUrl'] ?? null;
            }
        }

        return null;
    }

    public function setItems(array $items): static
    {
        $this->items = $items;

        return $this;
    }

    // Whether this basket holds that one item - what a paywall asks of a paid order, the items being stored as items[kind][id]
    public function holdsItem(string $kind, int | string $itemId): bool
    {
        return isset($this->items[$kind][$itemId]);
    }

    /**
     * @return array<string, array<string, mixed>> keyed by item kind, empty when no provider handed anything over
     */
    public function getCheckoutData(): array
    {
        return $this->checkoutData ?? [];
    }

    /**
     * @param array<string, array<string, mixed>> $checkoutData
     */
    public function setCheckoutData(array $checkoutData): static
    {
        $this->checkoutData = [] === $checkoutData ? null : $checkoutData;

        return $this;
    }

    public function getStatus(): BasketStatus
    {
        return $this->status;
    }

    public function setStatus(BasketStatus $status): static
    {
        $this->status = $status;

        return $this;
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

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): static
    {
        $this->address = $address;

        return $this;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function setCity(?string $city): static
    {
        $this->city = $city;

        return $this;
    }

    public function getZip(): ?string
    {
        return $this->zip;
    }

    public function setZip(?string $zip): static
    {
        $this->zip = $zip;

        return $this;
    }

    public function getCountry(): ?string
    {
        return $this->country;
    }

    public function setCountry(?string $country): static
    {
        $this->country = $country;

        return $this;
    }

    public function getCompany(): ?string
    {
        return $this->company;
    }

    public function setCompany(?string $company): static
    {
        $this->company = null !== $company && '' !== trim($company) ? trim($company) : null;

        return $this;
    }

    public function getVatNumber(): ?string
    {
        return $this->vatNumber;
    }

    public function setVatNumber(?string $vatNumber): static
    {
        $vatNumber = strtoupper((string) preg_replace('/[\s.\-]/', '', (string) $vatNumber));
        $this->vatNumber = '' !== $vatNumber ? $vatNumber : null;

        return $this;
    }

    public function getTotal(): ?int
    {
        return $this->total;
    }

    public function setTotal(int $total): static
    {
        $this->total = $total;

        return $this;
    }

    public function getShipping(): ?int
    {
        return $this->shipping;
    }

    public function setShipping(int $shipping): static
    {
        $this->shipping = $shipping;

        return $this;
    }

    public function getQuantity(): ?int
    {
        return $this->quantity;
    }

    public function setQuantity(int $quantity): static
    {
        $this->quantity = $quantity;

        return $this;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): static
    {
        $this->currency = $currency;

        return $this;
    }

    public function getContentFlags(): int
    {
        return $this->contentflags;
    }

    public function setContentFlags(int $contentflags): static
    {
        $this->contentflags = $contentflags;

        return $this;
    }

    // Express waiver of the 14-day withdrawal for immediate digital content or service (L221-28), not crowdfunding rewards
    public function asksWithdrawalWaiver(): bool
    {
        return 0 !== ($this->contentflags & (self::CONTENT_FLAG_DIGITAL | self::CONTENT_FLAG_SERVICE));
    }

    public function getItemsShipped(): ?\DateTimeImmutable
    {
        return $this->itemsShipped;
    }

    public function setItemsShipped(?\DateTimeInterface $itemsShipped): static
    {
        $this->itemsShipped = null === $itemsShipped ? null : \DateTimeImmutable::createFromInterface($itemsShipped);

        return $this;
    }

    public function getCounterpartsShipped(): ?\DateTimeImmutable
    {
        return $this->counterpartsShipped;
    }

    public function setCounterpartsShipped(?\DateTimeInterface $counterpartsShipped): static
    {
        $this->counterpartsShipped = null === $counterpartsShipped ? null : \DateTimeImmutable::createFromInterface($counterpartsShipped);

        return $this;
    }

    public function getDownloaded(): ?\DateTimeImmutable
    {
        return $this->downloaded;
    }

    public function setDownloaded(?\DateTimeInterface $downloaded): static
    {
        $this->downloaded = null === $downloaded ? null : \DateTimeImmutable::createFromInterface($downloaded);

        return $this;
    }

    public function getWithdrawalWaived(): ?\DateTimeImmutable
    {
        return $this->withdrawalWaived;
    }

    public function setWithdrawalWaived(?\DateTimeInterface $withdrawalWaived): static
    {
        $this->withdrawalWaived = null === $withdrawalWaived ? null : \DateTimeImmutable::createFromInterface($withdrawalWaived);

        return $this;
    }

    public function getArchived(): ?\DateTimeImmutable
    {
        return $this->archived;
    }

    public function setArchived(?\DateTimeInterface $archived): static
    {
        $this->archived = null === $archived ? null : \DateTimeImmutable::createFromInterface($archived);

        return $this;
    }

    public function getRefundedAt(): ?\DateTimeImmutable
    {
        return $this->refundedAt;
    }

    public function setRefundedAt(?\DateTimeInterface $refundedAt): static
    {
        $this->refundedAt = null === $refundedAt ? null : \DateTimeImmutable::createFromInterface($refundedAt);

        return $this;
    }

    public function getRefundedAmount(): int
    {
        return $this->refundedAmount;
    }

    public function setRefundedAmount(int $refundedAmount): static
    {
        $this->refundedAmount = $refundedAmount;

        return $this;
    }

    public function getRemindersSent(): int
    {
        return $this->remindersSent;
    }

    public function setRemindersSent(int $remindersSent): static
    {
        $this->remindersSent = $remindersSent;

        return $this;
    }

    public function getReminderOptOutAt(): ?\DateTimeImmutable
    {
        return $this->reminderOptOutAt;
    }

    public function setReminderOptOutAt(?\DateTimeInterface $reminderOptOutAt): static
    {
        $this->reminderOptOutAt = null === $reminderOptOutAt ? null : \DateTimeImmutable::createFromInterface($reminderOptOutAt);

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

    public function getPayment(): ?Payment
    {
        return $this->payment;
    }

    public function setPayment(?Payment $payment): static
    {
        $this->payment = $payment;

        return $this;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function setMessage(?string $message): static
    {
        $this->message = $message;

        return $this;
    }

    public function getDiscountCode(): ?string
    {
        return $this->discountCode;
    }

    // The code as a log names it: a gift card's code is the money still on it, so only its last four characters, and none of a code too short to hide the rest
    public function getMaskedDiscountCode(): ?string
    {
        if (null === $this->discountCode) {
            return null;
        }

        return '…' . (mb_strlen($this->discountCode) > 8 ? mb_substr($this->discountCode, -4) : '');
    }

    public function setDiscountCode(?string $discountCode): static
    {
        $this->discountCode = $discountCode;

        return $this;
    }

    public function getDiscountKind(): ?string
    {
        return $this->discountKind;
    }

    public function setDiscountKind(?string $discountKind): static
    {
        $this->discountKind = $discountKind;

        return $this;
    }

    public function getDiscountAmount(): int
    {
        return $this->discountAmount;
    }

    public function setDiscountAmount(int $discountAmount): static
    {
        $this->discountAmount = max(0, $discountAmount);

        return $this;
    }

    // The highest age a line declares, read by its leading number ("18-", "16"), null when none does: the checkout waits behind UiBundle's age verification for it, whatever bundle sold the line
    public function getMinimumAge(): ?int
    {
        $ages = [];
        foreach ($this->getItems() as $itemsOfThisKind) {
            foreach ($itemsOfThisKind as $line) {
                if (\is_scalar($line['age']) && 1 === preg_match('/^\s*(\d+)/', (string) $line['age'], $matches)) {
                    $ages[] = (int) $matches[1];
                }
            }
        }

        return [] === $ages ? null : max($ages);
    }

    // What is actually charged: the items, the shipping, less whatever the code took off. Never below zero - a card worth more than the order pays it in full and keeps the rest for the next one
    public function getPayable(): int
    {
        return max(0, (int) $this->total + (int) $this->shipping - $this->discountAmount);
    }

    public function isDiscountClaimed(): bool
    {
        return $this->discountClaimed;
    }

    public function setDiscountClaimed(bool $discountClaimed): static
    {
        $this->discountClaimed = $discountClaimed;

        return $this;
    }

    // Charged but undelivered (code no longer covering or delivery throwing), back to "validated" by paid() for retry
    public function isChargedUndelivered(): bool
    {
        return BasketStatus::Validated === $this->status && true === $this->payment?->isFinished();
    }

    // Whether this is an order rather than something still being filled: a refunded one reopened would be a sale numbered twice, and a charged one money taken for it twice
    public function isOrder(): bool
    {
        return $this->status->isRecorded() || $this->isChargedUndelivered();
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

    // An order somebody else is being asked to settle, which is the only case a payment page is opened by anyone but its customer
    public function isShared(): bool
    {
        return null !== $this->shareToken;
    }

    public function getGiftCardRecipientEmail(): ?string
    {
        return $this->giftCardRecipientEmail;
    }

    public function setGiftCardRecipientEmail(?string $giftCardRecipientEmail): static
    {
        $this->giftCardRecipientEmail = $giftCardRecipientEmail;

        return $this;
    }

    public function getGiftCardRecipientMessage(): ?string
    {
        return $this->giftCardRecipientMessage;
    }

    public function setGiftCardRecipientMessage(?string $giftCardRecipientMessage): static
    {
        $this->giftCardRecipientMessage = $giftCardRecipientMessage;

        return $this;
    }

    // Whether this order has somebody other than the buyer to write to: a card was bought, and an address was given for it
    public function hasGiftCardRecipient(): bool
    {
        return null !== $this->giftCardRecipientEmail && '' !== $this->giftCardRecipientEmail
            && 0 !== ($this->contentflags & self::CONTENT_FLAG_GIFT_CARD);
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

    public function getInvoiceNumber(): ?string
    {
        return $this->invoiceNumber;
    }

    public function setInvoiceNumber(?string $invoiceNumber): static
    {
        $this->invoiceNumber = $invoiceNumber;

        return $this;
    }

    public function getInvoiceSeller(): ?string
    {
        return $this->invoiceSeller;
    }

    public function getInvoiceSellerAddress(): ?string
    {
        return $this->invoiceSellerAddress;
    }

    public function getInvoiceSellerEmail(): ?string
    {
        return $this->invoiceSellerEmail;
    }

    public function getInvoiceMentions(): ?string
    {
        return $this->invoiceMentions;
    }

    // Written only by InvoiceService::assign() with the number, all four set at once to keep the document reproducible
    public function setInvoiceIssuer(?string $seller, ?string $address, ?string $email, ?string $mentions): static
    {
        $this->invoiceSeller = $seller;
        $this->invoiceSellerAddress = $address;
        $this->invoiceSellerEmail = $email;
        $this->invoiceMentions = $mentions;

        return $this;
    }

    public function getCreditNoteNumber(): ?string
    {
        return $this->creditNoteNumber;
    }

    public function setCreditNoteNumber(?string $creditNoteNumber): static
    {
        $this->creditNoteNumber = $creditNoteNumber;

        return $this;
    }

    public function getCreditNoteDate(): ?\DateTimeImmutable
    {
        return $this->creditNoteDate;
    }

    public function setCreditNoteDate(?\DateTimeInterface $creditNoteDate): static
    {
        $this->creditNoteDate = null === $creditNoteDate ? null : \DateTimeImmutable::createFromInterface($creditNoteDate);

        return $this;
    }

    public function getInvoiceDate(): ?\DateTimeImmutable
    {
        return $this->invoiceDate;
    }

    public function setInvoiceDate(?\DateTimeInterface $invoiceDate): static
    {
        $this->invoiceDate = null === $invoiceDate ? null : \DateTimeImmutable::createFromInterface($invoiceDate);

        return $this;
    }
}
