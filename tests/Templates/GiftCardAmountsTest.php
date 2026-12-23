<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Templates;

use c975L\PaymentBundle\Twig\SubscriptionExtension;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

// The figures printed on a gift card, handed over as the strings a component's props always are
class GiftCardAmountsTest extends TestCase
{
    // The amount and the balance lose their zeros and keep their cents, the balance said only once it differs from the amount
    public function testTheAmountsAreWrittenShort(): void
    {
        $locale = \Locale::getDefault();
        \Locale::setDefault('fr');

        try {
            $this->assertStringContainsString('<span class="gift-card-amount">50 €</span>', $this->render('5000', '5000'));
            $this->assertStringNotContainsString('gift-card-balance', $this->render('5000', '5000'));
            $this->assertStringContainsString('<span class="gift-card-balance">label.gift_card_balance 12,50 €</span>', $this->render('5000', '1250'));
        } finally {
            \Locale::setDefault($locale);
        }
    }

    // The printed card writes its figures the way the card on screen does
    public function testThePdfWritesTheAmountsShortToo(): void
    {
        $pdf = (string) file_get_contents(\dirname(__DIR__, 2) . '/templates/gift_card/pdf.html.twig');

        $this->assertStringContainsString('{{ giftCard.initialAmount|payment_short_price(giftCard.currency) }}', $pdf);
        $this->assertStringContainsString('{{ giftCard.balance|payment_short_price(giftCard.currency) }}', $pdf);
        $this->assertStringNotContainsString('format_currency', $pdf);
    }

    // The component rendered with its amount and its balance, its other props left empty
    private function render(string $amount, string $balance): string
    {
        $component = (string) file_get_contents(\dirname(__DIR__, 2) . '/templates/components/GiftCard/Card.html.twig');
        $twig = new Environment(new ArrayLoader(['card' => $component]));
        $twig->addFunction(new TwigFunction('asset', static fn (string $path): string => $path));
        $twig->addFunction(new TwigFunction('site_media', static fn (): null => null));
        $twig->addFilter(new TwigFilter('payment_short_price', new \ReflectionClass(SubscriptionExtension::class)->newInstanceWithoutConstructor()->shortPrice(...)));
        $twig->addFilter(new TwigFilter('to_bool', static fn (mixed $value): bool => !\in_array($value, [false, 'false', '0', ''], true)));
        $twig->addFilter(new TwigFilter('trans', static fn (string $id): string => $id));

        return (string) preg_replace('/\s/u', ' ', $twig->render('card', ['amount' => $amount, 'balance' => $balance, 'currency' => 'EUR', 'scratch' => 'false']));
    }
}
