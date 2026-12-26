<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Email;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\UiBundle\Model\EmailSendRequest;
use c975L\UiBundle\Service\EmailService;
use c975L\UiBundle\Service\EmailTemplateRenderer;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// The e-mails a subscription sends of its own, apart from the confirmation each period's order sends: the confirmation of one starting later, the reminder before a yearly renewal, a renewal refused by the bank, the end of the subscription. Each an EmailTemplate an admin composes (see PaymentEmailTemplateProvider), written in the language the subscription was taken out in
class SubscriptionEmailSender
{
    use SwitchesTranslatorLocaleTrait;

    public function __construct(
        private readonly EmailTemplateRenderer $emailTemplateRenderer,
        private readonly EmailService $emailService,
        private readonly ConfigServiceInterface $configService,
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    // Tells a member whose start is put off, or brought forward since, when their subscription starts, at what price, and how to give it up before
    public function deferred(Subscription $subscription, ?SubscriptionOffer $offer): bool
    {
        return $this->send($subscription, $offer, 'subscription_deferred', 'label.subscription_deferred_subject');
    }

    // Tells a yearly member when their subscription renews, at what price, and where to stop it (art. L 215-1 of the French consumer code)
    public function renewalNotice(Subscription $subscription, ?SubscriptionOffer $offer): bool
    {
        return $this->send($subscription, $offer, 'subscription_renewal_notice', 'label.subscription_renewal_notice_subject');
    }

    // Tells the member the bank refused a renewal, the provider retrying it
    public function paymentFailed(Subscription $subscription, ?SubscriptionOffer $offer): bool
    {
        return $this->send($subscription, $offer, 'subscription_payment_failed', 'label.subscription_payment_failed_subject');
    }

    // Tells the member their subscription has ended
    public function canceled(Subscription $subscription, ?SubscriptionOffer $offer): bool
    {
        return $this->send($subscription, $offer, 'subscription_canceled', 'label.subscription_canceled_subject');
    }

    // Builds and sends one of them inside the subscription's language, and says whether it left. One with nobody to send to sends nothing
    private function send(Subscription $subscription, ?SubscriptionOffer $offer, string $template, string $subjectKey): bool
    {
        if (null === $subscription->getEmail() || '' === $subscription->getEmail()) {
            return false;
        }

        $previous = $this->useLocale($subscription->getLocale());

        try {
            $html = $this->emailTemplateRenderer->renderNamed($template, $this->variables($subscription, $offer), $subscription->getLocale());
            if (null === $html) {
                throw new \LogicException(sprintf('No email template named "%s" is declared or stored, so this email has no body to send.', $template));
            }

            return $this->emailService->send(new EmailSendRequest(
                subject: $this->translator->trans($subjectKey, ['%site%' => (string) $this->configService->get('site-name')], 'payment'),
                context: [],
                html: $html,
                from: $this->config('shop-email-from'),
                fromName: $this->config('shop-email-from-name'),
                to: $subscription->getEmail(),
                replyTo: $this->config('shop-email-reply-to'),
                replyToName: $this->config('shop-email-reply-to-name'),
                wrapLayout: false,
            ));
        } finally {
            $this->useLocale($previous);
        }
    }

    // What the templates' "{{ key }}" placeholders resolve against
    /** @return array<string, string> */
    private function variables(Subscription $subscription, ?SubscriptionOffer $offer): array
    {
        return [
            'offer' => $offer?->name($subscription->getLocale()) ?? $subscription->getOffer(),
            // Formatted without ext-intl, which this bundle does not require
            'amount' => number_format($subscription->getAmount() / 100, 2, ',', ' ') . ' ' . $subscription->getCurrency(),
            'period_end' => $subscription->getPeriodEnd()?->format('d/m/Y') ?? '',
            'starts_at' => $subscription->getStartsAt()?->format('d/m/Y') ?? '',
            'subscriptions_url' => $this->urlGenerator->generate('customer_subscriptions', [], UrlGeneratorInterface::ABSOLUTE_URL),
        ];
    }

    // A key left blank comes back as null, UiBundle falling back on the site-wide address
    private function config(string $key): ?string
    {
        return trim((string) $this->configService->get($key)) ?: null;
    }
}
