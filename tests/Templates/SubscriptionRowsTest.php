<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Templates;

use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Enum\SubscriptionStatus;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\TokenParser\TransDefaultDomainTokenParser;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

// A member's subscriptions: one of the site stopped here in one click, one of a store sent to the store's page, which alone stops it
class SubscriptionRowsTest extends TestCase
{
    public function testAStoreSubscriptionSendsToTheStore(): void
    {
        $html = $this->render(new Subscription('apple', '1000', 'token', 'item-1', SubscriptionInterval::Month, 900, 'EUR'), 'https://apps.apple.com/account/subscriptions');

        $this->assertStringContainsString('href="https://apps.apple.com/account/subscriptions"', $html);
        $this->assertStringContainsString('label.subscription_manage_apple', $html);
        $this->assertStringNotContainsString('customer_subscription_cancel', $html);
    }

    public function testASiteSubscriptionIsStoppedHere(): void
    {
        $html = $this->render(new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Month, 900, 'EUR'), null);

        $this->assertStringContainsString('customer_subscription_cancel', $html);
        $this->assertStringContainsString('customer_subscription_manage', $html);
    }

    // Not started yet: its start told instead of a renewal, and given up rather than stopped
    public function testAWaitingSubscriptionTellsItsStart(): void
    {
        $html = $this->render(new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Month, 900, 'EUR')->setStartsAt(new \DateTimeImmutable('+14 days')), null);

        $this->assertStringContainsString('text.subscription_starts_on', $html);
        $this->assertStringContainsString('label.subscription_status_waiting', $html);
        $this->assertStringContainsString('label.subscription_withdraw', $html);
        $this->assertStringNotContainsString('text.subscription_renews_on', $html);
    }

    // Given up before its start, it never opened: no date is said
    public function testASubscriptionGivenUpBeforeItsStartSaysSo(): void
    {
        $start = new \DateTimeImmutable('+14 days');
        $subscription = new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Month, 900, 'EUR')->setStartsAt($start);
        $html = $this->render($subscription, null, SubscriptionStatus::Canceled, $start);

        $this->assertStringContainsString('text.subscription_stopped_before_start', $html);
        $this->assertStringNotContainsString('text.subscription_ends_on', $html);
    }

    // Turbo's fetch cannot follow a redirect to the provider's own site: both forms leading there are plain posts
    public function testTheFormsLeadingToTheProviderArePostedOutsideTurbo(): void
    {
        $templates = \dirname(__DIR__, 2) . '/templates/';

        $this->assertMatchesRegularExpression('/customer_subscription_manage[^>]*data-turbo="false"/', (string) file_get_contents($templates . 'customer/_subscription_rows.html.twig'));
        $this->assertMatchesRegularExpression('/payment_subscribe\'[^>]*data-turbo="false"/', (string) file_get_contents($templates . 'subscription/_subscribe_form.html.twig'));
    }

    private function render(Subscription $subscription, ?string $storeUrl, SubscriptionStatus $status = SubscriptionStatus::Active, \DateTimeImmutable $periodEnd = new \DateTimeImmutable('+1 month')): string
    {
        $subscription->sync($status, $periodEnd, false);
        $twig = new Environment(new FilesystemLoader(\dirname(__DIR__, 2) . '/templates'), ['strict_variables' => true]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $key): string => $key));
        $twig->addFilter(new TwigFilter('payment_short_price', static fn (int $cents): string => (string) ($cents / 100)));
        $twig->addFunction(new TwigFunction('payment_subscription_store_url', static fn (): ?string => $storeUrl));
        $twig->addFunction(new TwigFunction('path', static fn (string $route): string => '/' . $route));
        $twig->addFunction(new TwigFunction('csrf_token', static fn (): string => 'token'));
        $twig->addGlobal('app', ['request' => ['locale' => 'fr']]);
        $twig->addTokenParser(new TransDefaultDomainTokenParser());

        return $twig->render('customer/_subscription_rows.html.twig', ['subscriptions' => [$subscription], 'offers' => []]);
    }
}
