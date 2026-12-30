<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Email;

use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;
use c975L\UiBundle\Contract\EmailTemplateProviderInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// Six order emails as admin-editable templates, sentences from translations, computed parts as slot blocks, admin edits kept
class PaymentEmailTemplateProvider implements EmailTemplateProviderInterface
{
    // Languages with a payment catalogue, listed since the translator falls back to default and would seed French as Spanish
    private const array LOCALES = ['fr', 'en', 'es'];

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly SubscriptionOfferRegistry $offerRegistry,
    ) {
    }

    public function getEmailTemplates(): array
    {
        $templates = [];
        foreach (self::LOCALES as $locale) {
            foreach ($this->structure($locale) as $name => $blocks) {
                $templates[$name][$locale] = $blocks;
            }
        }

        return $templates;
    }

    /**
     * @return array<string, list<array{0: string, 1: ?string, 2: ?string, 3: ?string, 4: ?string, 5: ?string}>>
     */
    private function structure(string $locale): array
    {
        return [
            'confirm_order' => [
                $this->text('label.basket_thanks', $locale),
                $this->slot('order_link'),
                $this->text('label.basket_products_reminder', $locale),
                $this->slot('items'),
                $this->slot('customer_message'),
                $this->slot('gift_cards'),
                $this->slot('digital_items'),
                $this->slot('withdrawal_waived'),
                $this->slot('delivery'),
                $this->slot('account_invitation'),
            ],
            'items_shipped' => [
                $this->text('label.basket_thanks', $locale),
                $this->slot('order_link'),
                $this->text('label.basket_products_reminder', $locale),
                $this->slot('items'),
                $this->slot('delivery'),
            ],
            'counterparts_shipped' => [
                $this->text('label.basket_thanks', $locale),
                $this->slot('order_link'),
                $this->text('label.basket_counterparts_reminder', $locale),
                $this->slot('counterparts'),
                $this->slot('delivery'),
            ],
            'download_information' => [
                $this->slot('order_link'),
                $this->text('label.downloads_available', $locale),
                $this->text('label.download_instructions', $locale, ['%days%' => '{{ expiration_days }}']),
                $this->slot('download_links'),
            ],
            // The one e-mail this bundle sends to somebody who ordered nothing: whoever a card was bought for. No order link, no lines, no code - what they are owed is the card and the sentence that came with it
            'gift_card_recipient' => [
                $this->text('label.gift_card_recipient_intro', $locale),
                $this->slot('gift_card_message'),
                $this->slot('gift_cards_shared'),
                $this->text('label.gift_card_recipient_how', $locale),
            ],
            'basket_reminder_first' => $this->reminder('label.basket_reminder_first', $locale),
            'basket_reminder_second' => $this->reminder('label.basket_reminder_second', $locale),
        ] + $this->subscriptions($locale);
    }

    // The e-mails a subscription sends of its own, declared only on a site selling one: the others are neither seeded with them nor told by the health check they are missing
    /**
     * @return array<string, list<array{0: string, 1: ?string, 2: ?string, 3: ?string, 4: ?string, 5: ?string}>>
     */
    private function subscriptions(string $locale): array
    {
        if ($this->offerRegistry->isEmpty()) {
            return [];
        }

        $button = ['button', null, null, null, $this->trans('label.my_subscriptions', $locale), '{{ subscriptions_url }}'];

        return [
            'subscription_deferred' => [
                $this->text('label.subscription_deferred', $locale, ['%offer%' => '{{ offer }}', '%date%' => '{{ starts_at }}', '%amount%' => '{{ amount }}']),
                $this->text('label.subscription_deferred_how_to_stop', $locale),
                $button,
            ],
            'subscription_renewal_notice' => [
                $this->text('label.subscription_renewal_notice', $locale, ['%offer%' => '{{ offer }}', '%date%' => '{{ period_end }}', '%amount%' => '{{ amount }}']),
                $this->text('label.subscription_renewal_how_to_stop', $locale),
                $button,
            ],
            'subscription_payment_failed' => [
                $this->text('label.subscription_payment_failed', $locale, ['%offer%' => '{{ offer }}']),
                $button,
            ],
            'subscription_canceled' => [
                $this->text('label.subscription_canceled', $locale, ['%offer%' => '{{ offer }}']),
                $button,
            ],
        ];
    }

    // Reminders at J+1 and J+7 differ by opening only; the opt-out is a slot so older sites get it and admins cannot lose it
    /** @return list<array{0: string, 1: ?string, 2: ?string, 3: ?string, 4: ?string, 5: ?string}> */
    private function reminder(string $opening, string $locale): array
    {
        return [
            $this->text($opening, $locale),
            $this->text('label.basket_products_reminder', $locale),
            $this->slot('items'),
            ['button', null, null, null, $this->trans('label.basket_reminder_pay', $locale), '{{ pay_url }}'],
            $this->text('label.basket_reminder_ignore', $locale, ['%days%' => '{{ days }}']),
            $this->slot('reminder_unsubscribe'),
        ];
    }

    /** @return array{0: string, 1: ?string, 2: ?string, 3: ?string, 4: ?string, 5: ?string} */
    private function text(string $key, string $locale, array $parameters = []): array
    {
        return ['text', null, null, $this->trans($key, $locale, $parameters), null, null];
    }

    /** @return array{0: string, 1: ?string, 2: ?string, 3: ?string, 4: ?string, 5: ?string} */
    private function slot(string $name): array
    {
        return ['slot', null, null, null, $name, null];
    }

    // Turns a catalogue parameter into the "{{ name }}" placeholder EmailTemplate blocks use, as admins see it in the editor
    private function trans(string $key, string $locale, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'payment', $locale);
    }
}
