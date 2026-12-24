<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Email;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Contract\SubscriptionOfferProviderInterface;
use c975L\PaymentBundle\Email\ShopNotifier;
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Entity\StorePurchase;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Enum\SubscriptionStatus;
use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;
use c975L\UiBundle\Model\EmailSendRequest;
use c975L\UiBundle\Service\EmailService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\Translator;
use Symfony\Contracts\Translation\TranslatorInterface;

// What the shop reads of each sale, in its own language and at its own address
class ShopNotifierTest extends TestCase
{
    private ?EmailSendRequest $sent = null;

    // No recipient named, EmailService then writing to the site's own address
    public function testAnOrderIsToldWithItsLines(): void
    {
        $basket = new Basket()->setNumber('ORDER-1')->setEmail('customer@example.test')->setCurrency('EUR')->setTotal(2500)->setItems([
            'product' => [
                1 => ['item' => ['title' => 'Item 1'], 'parent' => ['title' => 'Catalog'], 'quantity' => 2],
                2 => ['item' => ['title' => 'Item 2'], 'quantity' => 1],
            ],
        ]);

        $this->notifier()->orderPaid($basket);

        $this->assertNull($this->sent?->to);
        $this->assertSame('Shop - Commande payée', $this->sent?->subject);
        $this->assertSame("La commande ORDER-1 de 25,00 EUR vient d'être payée par customer@example.test.\n\n- 2 x Catalog (Item 1)\n- 1 x Item 2", $this->sent->text);
    }

    // A start put off is told with its date, and what it pays for
    public function testASubscriptionIsToldWithItsStart(): void
    {
        $start = new \DateTimeImmutable('+14 days');
        $subscription = new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Year, 9000, 'EUR')
            ->setEmail('customer@example.test')
            ->setReferenceLabel('Catalog')
            ->setStartsAt($start)
            ->sync(SubscriptionStatus::Active, $start, false);

        $this->notifier()->subscriptionTaken($subscription);

        $this->assertSame("customer@example.test vient de prendre l'abonnement « Item » à 90,00 EUR / an (Stripe).\n\nIl paie pour : Catalog.\n\nIl commence, et est prélevé, le " . $start->format('d/m/Y') . '.', $this->sent?->text);
    }

    // A purchase of a store's test space is marked as one
    public function testATestPurchaseIsMarked(): void
    {
        $this->notifier()->storePurchase(new StorePurchase('apple', '1', 'back.a', 'u1', 'sandbox'));

        $this->assertSame("[TEST] Shop - Achat dans l'app", $this->sent?->subject);
        $this->assertSame("u1 vient d'acheter « back.a » dans l'app (Apple).\n\nVente de test : rien n'a été encaissé.", $this->sent->text);
    }

    public function testNothingIsSentOnceSwitchedOff(): void
    {
        $this->notifier(enabled: false)->storePurchase(new StorePurchase('apple', '1', 'back.a', 'u1'));

        $this->assertNull($this->sent);
    }

    // The sale stands whatever happens to its notice, which is logged
    public function testAFailureIsLoggedAndNeverThrown(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(2))->method('error');

        $refused = $this->createStub(EmailService::class);
        $refused->method('send')->willReturn(false);
        $broken = $this->createStub(EmailService::class);
        $broken->method('send')->willThrowException(new \RuntimeException('down'));

        foreach ([$refused, $broken] as $emailService) {
            $this->notifier(emailService: $emailService, logger: $logger)->storePurchase(new StorePurchase('apple', '1', 'back.a', 'u1'));
        }
    }

    // A text that cannot be written costs the sale nothing either
    public function testATextThatFailsIsLoggedAndNeverThrown(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(3))->method('error');
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willThrowException(new \RuntimeException('down'));
        $notifier = $this->notifier(logger: $logger, translator: $translator);

        $notifier->orderPaid(new Basket());
        $notifier->subscriptionTaken(new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Year, 9000, 'EUR'));
        $notifier->storePurchase(new StorePurchase('apple', '1', 'back.a', 'u1'));

        $this->assertNull($this->sent);
    }

    // The bundle's own texts, read in French while the customer browses in English
    private function notifier(bool $enabled = true, ?EmailService $emailService = null, ?LoggerInterface $logger = null, ?TranslatorInterface $translator = null): ShopNotifier
    {
        $config = $this->createStub(ConfigServiceInterface::class);
        $config->method('get')->willReturnCallback(static fn (string $slug): string => 'site-name' === $slug ? 'Shop' : 'true');
        $config->method('getBool')->willReturn($enabled);

        if (null === $emailService) {
            $emailService = $this->createStub(EmailService::class);
            $emailService->method('send')->willReturnCallback(function (EmailSendRequest $request): bool {
                $this->sent = $request;

                return true;
            });
        }

        $offers = $this->createStub(SubscriptionOfferProviderInterface::class);
        $offers->method('getSubscriptionOffers')->willReturn([new SubscriptionOffer('item-1', ['fr' => 'Item'], 900, 9000)]);

        $texts = new Translator('en');
        $texts->addLoader('xlf', new XliffFileLoader());
        foreach (['en', 'fr'] as $locale) {
            $texts->addResource('xlf', \dirname(__DIR__, 2) . '/translations/payment.' . $locale . '.xlf', $locale, 'payment');
        }

        return new ShopNotifier($config, $emailService, new SubscriptionOfferRegistry([$offers]), $translator ?? $texts, $logger ?? new NullLogger(), 'fr');
    }
}
