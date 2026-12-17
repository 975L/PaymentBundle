<?php

/*
 * (c) 2025: 975L <contact@975l.com>
 * (c) 2025: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Entity;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\PaymentBundle\Repository\PaymentRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: PaymentRepository::class)]
#[ORM\Table(name: 'payment_payment')]
class Payment implements \Stringable
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private bool $isFinished = false;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private ?int $amount = null;

    #[ORM\Column(length: 3)]
    #[Assert\Length(max: 3)]
    private ?string $currency = null;

    // Which provider charged this payment (see PaymentGatewayInterface::getSlug()), the two columns below holding whatever that one calls its transaction and its method
    #[ORM\Column(length: 32, nullable: true)]
    #[Assert\Length(max: 32)]
    private ?string $gateway = null;

    #[ORM\Column(length: 128, nullable: true)]
    #[Assert\Length(max: 128)]
    private ?string $transactionId = null;

    #[ORM\Column(length: 32, nullable: true)]
    #[Assert\Length(max: 32)]
    private ?string $paymentMethod = null;

    // What the provider calls the checkout opened for this payment, kept only until it is paid or called off: it is what lets an edited basket expire the checkout it had already opened
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $gatewayReference = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $creation = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $modification = null;

    // The basket this payment paid for: a collection holding one basket at most, the unique column of Basket::$payment seeing to it, because an inverse one-to-one cannot be lazy and would cost a query for every payment hydrated - read through getBasket()
    /** @var Collection<int, Basket> */
    #[ORM\OneToMany(targetEntity: Basket::class, mappedBy: 'payment')]
    private Collection $baskets;

    // SET NULL: a payment stays for the accounting retention, and must not block deleting the account that placed it
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?UserInterface $user = null;

    public function __construct()
    {
        $this->baskets = new ArrayCollection();
    }

    public function __toString(): string
    {
        return (string) $this->id;
    }

    // Nullable, like the column and like every other entity's own: a payment row not persisted yet has no id, and a getter that fatals on it makes the object impossible to read
    public function getId(): ?int
    {
        return $this->id;
    }

    public function isFinished(): ?bool
    {
        return $this->isFinished;
    }

    public function setFinished(bool $isFinished): static
    {
        $this->isFinished = $isFinished;

        return $this;
    }

    public function setAmount(?int $amount)
    {
        $this->amount = $amount;

        return $this;
    }

    public function getAmount(): ?int
    {
        return $this->amount;
    }

    public function setCurrency(?string $currency)
    {
        $this->currency = strtoupper($currency);

        return $this;
    }

    public function getCurrency(): ?string
    {
        return null === $this->currency ? null : strtoupper($this->currency);
    }

    public function setGateway(?string $gateway)
    {
        $this->gateway = $gateway;

        return $this;
    }

    public function getGateway(): ?string
    {
        return $this->gateway;
    }

    public function setTransactionId(?string $transactionId)
    {
        $this->transactionId = $transactionId;

        return $this;
    }

    public function getTransactionId(): ?string
    {
        return $this->transactionId;
    }

    public function setPaymentMethod(?string $paymentMethod)
    {
        $this->paymentMethod = $paymentMethod;

        return $this;
    }

    public function getPaymentMethod(): ?string
    {
        return $this->paymentMethod;
    }

    public function getCreation(): ?\DateTimeImmutable
    {
        return $this->creation;
    }

    public function setCreation(\DateTimeInterface $creation): static
    {
        $this->creation = \DateTimeImmutable::createFromInterface($creation);

        return $this;
    }

    public function getModification(): ?\DateTimeImmutable
    {
        return $this->modification;
    }

    public function setModification(\DateTimeInterface $modification): static
    {
        $this->modification = \DateTimeImmutable::createFromInterface($modification);

        return $this;
    }

    // The one basket the collection holds, read only when asked for
    public function getBasket(): ?Basket
    {
        $basket = $this->baskets->first();

        return $basket instanceof Basket ? $basket : null;
    }

    public function setBasket(?Basket $basket): static
    {
        // unset the owning side of the relation if necessary
        $current = $this->getBasket();
        if (null === $basket && null !== $current) {
            $current->setPayment(null);
        }

        // set the owning side of the relation if necessary
        if (null !== $basket && $basket->getPayment() !== $this) {
            $basket->setPayment($this);
        }

        $this->baskets->clear();
        if (null !== $basket) {
            $this->baskets->add($basket);
        }

        return $this;
    }

    public function getGatewayReference(): ?string
    {
        return $this->gatewayReference;
    }

    public function setGatewayReference(?string $gatewayReference): static
    {
        $this->gatewayReference = $gatewayReference;

        return $this;
    }

    public function getUser(): ?UserInterface
    {
        return $this->user;
    }

    public function setUser(?UserInterface $user): static
    {
        $this->user = $user;

        return $this;
    }
}
