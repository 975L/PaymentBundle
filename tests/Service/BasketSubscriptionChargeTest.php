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
use c975L\PaymentBundle\Contract\SubscriptionCharge;
use c975L\PaymentBundle\Contract\SubscriptionPeriod;
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Entity\Payment;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\BasketStatus;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Form\PaymentFormFactoryInterface;
use c975L\PaymentBundle\Provider\SubscriptionItemProvider;
use c975L\PaymentBundle\Registry\BasketItemProviderRegistry;
use c975L\PaymentBundle\Registry\PaymentGatewayRegistry;
use c975L\PaymentBundle\Repository\BasketRepository;
use c975L\PaymentBundle\Repository\DiscountRepository;
use c975L\PaymentBundle\Repository\GiftCardRepository;
use c975L\PaymentBundle\Service\BasketCodeService;
use c975L\PaymentBundle\Service\BasketRefundService;
use c975L\PaymentBundle\Service\BasketService;
use c975L\PaymentBundle\Service\InvoiceService;
use c975L\PaymentBundle\Service\PaymentTestModeInterface;
use c975L\PaymentBundle\Service\ShippingRateResolverInterface;
use c975L\PaymentBundle\Service\VatCalculator;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// One period of a subscription paid, recorded as an order of its own (see BasketService::recordSubscriptionCharge())
class BasketSubscriptionChargeTest extends TestCase
{
    /** @var list<object> */
    private array $persisted = [];

    // Paid at once: its payment finished on the transaction a refund will name, the waiver given at subscription carried over
    public function testAPeriodIsAPaidOrder(): void
    {
        $waived = new \DateTimeImmutable('2027-01-01');
        $subscription = new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Year, 9000, 'EUR')
            ->setEmail('item-1@example.test')
            ->setWithdrawalWaived($waived);

        $basket = $this->service()->recordSubscriptionCharge($subscription, $this->charge(), $this->period());

        $this->assertContains($basket, $this->persisted);
        $this->assertSame(BasketStatus::Validated, $basket->getStatus());
        $this->assertSame(9000, $basket->getPayable());
        $this->assertSame('item-1@example.test', $basket->getEmail());
        $this->assertEquals($waived, $basket->getWithdrawalWaived());
        $this->assertSame(Basket::CONTENT_FLAG_DIGITAL, $basket->getContentFlags());
        $this->assertTrue($basket->getPayment()?->isFinished());
        $this->assertSame('pi_1', $basket->getPayment()?->getTransactionId());
        $this->assertSame('in_1', $basket->getPayment()?->getGatewayReference());
        $this->assertSame('Item', $basket->getItems()[SubscriptionItemProvider::KIND][SubscriptionPeriod::ID]['item']['title']);
    }

    // A replay of a period recorded already writes nothing new and answers its order
    public function testAPeriodRecordedAlreadyIsNotRecordedTwice(): void
    {
        $existing = new Basket();
        $payment = new Payment()->setBasket($existing);

        $basket = $this->service($payment)->recordSubscriptionCharge(new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Year, 9000, 'EUR'), $this->charge(), $this->period());

        $this->assertSame($existing, $basket);
        $this->assertSame([], $this->persisted);
    }

    private function charge(): SubscriptionCharge
    {
        return new SubscriptionCharge('in_1', 'pi_1', 9000, 'EUR', 1700000000, 1731536000, 'card');
    }

    private function period(): SubscriptionPeriod
    {
        return new SubscriptionPeriod('item-1', 'Item', 9000, 20.0, 'EUR');
    }

    private function service(?Payment $recorded = null): BasketService
    {
        $payments = $this->createStub(EntityRepository::class);
        $payments->method('findOneBy')->willReturn($recorded);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($payments);
        $entityManager->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
        });

        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturn('EUR');

        $itemProviderRegistry = $this->createStub(BasketItemProviderRegistry::class);
        $itemProviderRegistry->method('get')->willReturn(new SubscriptionItemProvider());

        return new BasketService(
            $this->createStub(BasketRepository::class),
            $configService,
            $entityManager,
            new RequestStack([new Request()]),
            $this->createStub(PaymentFormFactoryInterface::class),
            $this->createStub(TranslatorInterface::class),
            $this->createStub(MessageBusInterface::class),
            $this->createStub(UrlGeneratorInterface::class),
            $this->createStub(LoggerInterface::class),
            $this->createStub(TokenStorageInterface::class),
            $itemProviderRegistry,
            $this->createStub(PaymentGatewayRegistry::class),
            $this->createStub(PaymentTestModeInterface::class),
            new BasketCodeService($this->createStub(DiscountRepository::class), $this->createStub(GiftCardRepository::class), $this->createStub(TranslatorInterface::class), $this->createStub(PaymentTestModeInterface::class), $this->createStub(BasketRepository::class)),
            new VatCalculator($itemProviderRegistry),
            $this->createStub(InvoiceService::class),
            $this->createStub(ShippingRateResolverInterface::class),
            $this->createStub(BasketRefundService::class),
        );
    }
}
