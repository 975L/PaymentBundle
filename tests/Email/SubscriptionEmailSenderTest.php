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
use c975L\PaymentBundle\Email\SubscriptionEmailSender;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Enum\SubscriptionStatus;
use c975L\UiBundle\Model\EmailSendRequest;
use c975L\UiBundle\Service\EmailService;
use c975L\UiBundle\Service\EmailTemplateRenderer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\Translator;

// The e-mails a subscription sends of its own, written in the language it was taken out in, to the address it was taken out with
class SubscriptionEmailSenderTest extends TestCase
{
    // The template is filled with the offer, the price and the end of the period, in the subscription's language, and sent to its address
    public function testTheNoticeIsWrittenInTheSubscriptionsLanguage(): void
    {
        $translator = new Translator('fr');
        $renderer = $this->createMock(EmailTemplateRenderer::class);
        $renderer->expects($this->once())->method('renderNamed')->with(
            'subscription_renewal_notice',
            $this->callback(static fn (array $variables): bool => 'Item' === $variables['offer'] && '90,00 EUR' === $variables['amount'] && '' !== $variables['period_end']),
            'en',
        )->willReturnCallback(static fn (): string => 'en' === $translator->getLocale() ? '<p>item-1</p>' : '');

        $emailService = $this->createMock(EmailService::class);
        $emailService->expects($this->once())->method('send')->with($this->callback(static fn (EmailSendRequest $request): bool => 'item-1@example.test' === $request->to && '<p>item-1</p>' === $request->html))->willReturn(true);

        $this->assertTrue($this->sender($renderer, $emailService, $translator)->renewalNotice($this->subscription('item-1@example.test'), new SubscriptionOffer('item-1', ['en' => 'Item'], null, 9000)));
        // Put back afterwards, the next e-mail of the pass written in its own language
        $this->assertSame('fr', $translator->getLocale());
    }

    // A start put off is confirmed with its date, no order doing it before the first charge
    public function testAStartPutOffIsConfirmedWithItsDate(): void
    {
        $renderer = $this->createMock(EmailTemplateRenderer::class);
        $renderer->expects($this->once())->method('renderNamed')
            ->with('subscription_deferred', $this->callback(static fn (array $variables): bool => '15/01/2027' === $variables['starts_at']), 'en')
            ->willReturn('<p>item-1</p>');
        $emailService = $this->createStub(EmailService::class);
        $emailService->method('send')->willReturn(true);

        $this->assertTrue($this->sender($renderer, $emailService, new Translator('fr'))->deferred($this->subscription('item-1@example.test')->setStartsAt(new \DateTimeImmutable('2027-01-15')), null));
    }

    // A subscription whose address went with its account sends nothing
    public function testNothingIsSentWithoutAnAddress(): void
    {
        $emailService = $this->createMock(EmailService::class);
        $emailService->expects($this->never())->method('send');

        $this->assertFalse($this->sender($this->createStub(EmailTemplateRenderer::class), $emailService, new Translator('fr'))->canceled($this->subscription(null), null));
    }

    // A template neither declared nor stored is a site set up wrong, said loudly rather than an empty e-mail sent
    public function testAMissingTemplateIsRefused(): void
    {
        $renderer = $this->createStub(EmailTemplateRenderer::class);
        $renderer->method('renderNamed')->willReturn(null);

        $this->expectException(\LogicException::class);

        $this->sender($renderer, $this->createStub(EmailService::class), new Translator('fr'))->paymentFailed($this->subscription('item-1@example.test'), null);
    }

    private function subscription(?string $email): Subscription
    {
        return new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Year, 9000, 'EUR')
            ->setEmail($email)
            ->setLocale('en')
            ->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+20 days'), false);
    }

    private function sender(EmailTemplateRenderer $renderer, EmailService $emailService, Translator $translator): SubscriptionEmailSender
    {
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('https://example.test/account/subscriptions');

        return new SubscriptionEmailSender($renderer, $emailService, $this->createStub(ConfigServiceInterface::class), $translator, $urlGenerator);
    }
}
