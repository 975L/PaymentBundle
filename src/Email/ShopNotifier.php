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
use c975L\PaymentBundle\Entity\StorePurchase;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;
use c975L\UiBundle\Model\EmailSendRequest;
use c975L\UiBundle\Service\EmailService;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

// Plain text to the site's own "email-to", no recipient being named, while "shop-sale-notification" is on: a message of its own, where "shop-email-bcc" copies the shop on the customer's
class ShopNotifier implements ShopNotifierInterface
{
    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly EmailService $emailService,
        private readonly SubscriptionOfferRegistry $offerRegistry,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
        // The shop's language, whatever the customer's
        #[Autowire(param: 'kernel.default_locale')]
        private readonly string $defaultLocale,
    ) {
    }

    // Names the order, who paid it, how much, and its lines
    public function orderPaid(Basket $basket): void
    {
        $this->send('label.shop_order_paid', fn (): array => [
            $this->trans('text.shop_order_paid', [
                '%number%' => (string) $basket->getNumber(),
                '%amount%' => self::money($basket->getPayable(), (string) $basket->getCurrency()),
                '%customer%' => $basket->getEmail() ?: $basket->getName() ?: '-',
            ]),
            self::lines($basket),
        ], $basket->isTestMode());
    }

    // Names the offer, its price, who took it, where, what it pays for and when it starts
    public function subscriptionTaken(Subscription $subscription, bool $test = false): void
    {
        $startsAt = $subscription->isWaiting() ? $subscription->getStartsAt() : null;
        $label = (string) $subscription->getReferenceLabel();

        $this->send('label.shop_subscription_taken', fn (): array => [
            $this->trans('text.shop_subscription_taken', [
                '%offer%' => $this->offerRegistry->get($subscription->getOffer())?->name($this->defaultLocale) ?? $subscription->getOffer(),
                '%amount%' => self::money($subscription->getAmount(), $subscription->getCurrency()) . ' / ' . $this->trans('label.subscription_per_' . $subscription->getInterval()->value),
                '%customer%' => $subscription->getEmail() ?: $subscription->getUser()?->getUserIdentifier() ?? '-',
                '%origin%' => ucfirst($subscription->getGateway()),
            ]),
            '' === $label ? '' : $this->trans('text.shop_subscription_reference', ['%reference%' => $label]),
            null === $startsAt ? '' : $this->trans('text.shop_subscription_starts', ['%date%' => $startsAt->format('d/m/Y')]),
        ], $test || $subscription->isTestMode());
    }

    // Names the product, its holder and its store, which alone knows the price paid
    public function storePurchase(StorePurchase $purchase): void
    {
        $this->send('label.shop_store_purchase', fn (): array => [
            $this->trans('text.shop_store_purchase', [
                '%product%' => $purchase->getProductId(),
                '%holder%' => $purchase->getHolder(),
                '%origin%' => ucfirst($purchase->getStore()),
            ]),
        ], 'production' !== $purchase->getEnvironment());
    }

    // Writes then sends the paragraphs that say something, a failure of either being logged and nothing more
    /** @param \Closure(): list<string> $write */
    private function send(string $subjectKey, \Closure $write, bool $test): void
    {
        try {
            if (!$this->configService->getBool($this->configService->get('shop-sale-notification'))) {
                return;
            }

            $paragraphs = [...$write(), $test ? $this->trans('text.shop_sale_test') : ''];
            $siteName = (string) $this->configService->get('site-name');
            $subject = $this->trans($subjectKey);
            $sent = $this->emailService->send(new EmailSendRequest(
                subject: ($test ? '[TEST] ' : '') . ('' === $siteName ? '' : $siteName . ' - ') . $subject,
                context: [],
                text: implode("\n\n", array_filter($paragraphs, static fn (string $paragraph): bool => '' !== $paragraph)),
            ));
            if (!$sent) {
                $this->logger->error('The shop could not be told of a sale', ['notice' => $subjectKey, 'error' => $this->emailService->getLastError()]);
            }
        } catch (\Throwable $exception) {
            $this->logger->error('The shop could not be told of a sale', ['notice' => $subjectKey, 'exception' => $exception]);
        }
    }

    // One line per item of the order, under the name of what it belongs to
    private static function lines(Basket $basket): string
    {
        $lines = [];
        foreach ($basket->getItems() as $items) {
            foreach ($items as $line) {
                $title = (string) ($line['item']['title'] ?? '');
                $parent = (string) ($line['parent']['title'] ?? '');
                $lines[] = sprintf('- %d x %s', $line['quantity'] ?? 1, '' === $parent ? $title : $parent . ' (' . $title . ')');
            }
        }

        return implode("\n", $lines);
    }

    // A text in the shop's language
    /** @param array<string, string> $parameters */
    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'payment', $this->defaultLocale);
    }

    // Formatted without ext-intl, which this bundle does not require
    private static function money(int $cents, string $currency): string
    {
        return number_format($cents / 100, 2, ',', ' ') . ' ' . $currency;
    }
}
