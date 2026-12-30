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
use c975L\PaymentBundle\Entity\Basket;
use c975L\UiBundle\Model\EmailSendRequest;
use c975L\UiBundle\Service\EmailTemplateRenderer;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

// Builds the EmailSendRequest shared by basket emails, leaving sending to UiBundle's EmailService, no interface needed
class BasketEmailFactory
{
    // Basket email fragments from templates/emails/slots/, each empty when it has nothing so no blank rows are printed
    private const array SLOTS = [
        'order_link',
        'items',
        'counterparts',
        'customer_message',
        'gift_cards',
        'gift_cards_shared',
        'gift_card_message',
        'digital_items',
        'withdrawal_waived',
        'download_links',
        'delivery',
        'account_invitation',
        'reminder_unsubscribe',
    ];

    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly EmailTemplateRenderer $emailTemplateRenderer,
        private readonly TranslatorInterface $translator,
        private readonly Environment $twig,
    ) {
    }

    // Builds a basket email from its EmailTemplate in the order's language, falling back to PaymentEmailTemplateProvider wording
    /**
     * @param array<string, mixed>  $context on top of "basket", what the slots need
     * @param ?string               $to      an address other than the buyer's, for the one e-mail this bundle sends
     *                                       to somebody who never ordered anything: whoever a gift card was bought for
     * @param array<string, string> $headers extra headers on the message, such as a reminder's List-Unsubscribe
     *
     * @throws \LogicException when neither exists, which no installed PaymentBundle can produce: the declaration
     *                         is this class's own, so its absence means the bundle is half-installed and a silent
     *                         blank order confirmation is the worse of the two answers
     */
    public function create(Basket $basket, string $subjectKey, string $template, array $context = [], ?string $to = null, array $headers = []): EmailSendRequest
    {
        $html = $this->emailTemplateRenderer->renderNamed(
            $template,
            $this->variables($basket, $context),
            $basket->getLocale(),
        );

        if (null === $html) {
            throw new \LogicException(sprintf('No email template named "%s" is declared or stored, so this email has no body to send.', $template));
        }

        return new EmailSendRequest(
            subject: $this->buildSubject($subjectKey, $basket),
            context: [],
            html: $html,
            from: $this->config('shop-email-from'),
            fromName: $this->config('shop-email-from-name'),
            to: $to ?? $basket->getEmail(),
            replyTo: $this->config('shop-email-reply-to'),
            replyToName: $this->config('shop-email-reply-to-name'),
            bcc: $this->config('shop-email-bcc'),
            wrapLayout: false,
            // Attachments ticked in the template builder, such as invoice and terms of sale, none if nothing is ticked
            attachments: $this->emailTemplateRenderer->attachmentsFor($template, ['basket' => $basket] + $context, $basket->getLocale()),
            headers: $headers,
        );
    }

    // Template input: scalars for "{{ key }}" placeholders and fragments for slot blocks
    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, scalar|array<string, mixed>>
     */
    private function variables(Basket $basket, array $context): array
    {
        $slots = [];
        foreach (self::SLOTS as $name) {
            $slots[$name] = trim($this->twig->render(
                '@c975LPayment/emails/slots/' . $name . '.html.twig',
                ['basket' => $basket] + $context
            ));
        }

        // Only the scalars of the context travel as placeholders: the rest is what the slots above were rendered from
        $scalars = array_filter($context, is_scalar(...));

        return $scalars + [
            'order_number' => (string) $basket->getNumber(),
            'slots' => $slots,
        ];
    }

    // "Shop <name> - <what this email is about> - <order number>", the shape every basket email has had since v5
    private function buildSubject(string $subjectKey, Basket $basket): string
    {
        return $this->translator->trans('label.shop', [], 'payment')
            . ' ' . $this->configService->get('shop-name')
            . ' - ' . $this->translator->trans($subjectKey, [], 'payment')
            . ' - ' . $basket->getNumber();
    }

    // Blank or space-only keys become null so UiBundle uses "email-*" addresses, avoiding an Address error on every order email
    private function config(string $key): ?string
    {
        return trim((string) $this->configService->get($key)) ?: null;
    }
}
