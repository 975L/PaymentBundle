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

// The component saying what delivery costs. Its three props are what lets the block showcase render it on a site with no shop configuration, and the way they fall back is what keeps a real page reading that configuration exactly as before
class ShippingTest extends TestCase
{
    private function component(): string
    {
        return (string) file_get_contents(\dirname(__DIR__, 2) . '/templates/components/Basket/Shipping.html.twig');
    }

    // A page placing the block hands over nothing, so each prop falls back on its own - the amount on the grid, the two others on the configuration they have always read
    public function testEachPropFallsBackToItsOwnConfiguration(): void
    {
        $component = $this->component();

        $this->assertStringContainsString('{% set shipping = shipping is defined ? shipping : payment_shipping_from() %}', $component);
        $this->assertStringContainsString("{% set free = free is defined ? free : config('shop-shipping-free') %}", $component);
        $this->assertStringContainsString("{% set currency = currency is defined ? currency : config('shop-currency') %}", $component);
    }

    // The announced amounts lose their zeros and keep their cents, a threshold at 49,50 € never being rounded to 50 €
    public function testTheAmountsAreWrittenShortAndNeverRounded(): void
    {
        $locale = \Locale::getDefault();
        \Locale::setDefault('fr');

        try {
            $this->assertStringContainsString('>50 €<', $this->render(490, 5000));
            $this->assertStringContainsString('>49,50 €<', $this->render(490, 4950));
            $this->assertStringContainsString('>5 €<', $this->render(500, 0));
            $this->assertStringContainsString('>4,90 €<', $this->render(490, 0));
        } finally {
            \Locale::setDefault($locale);
        }
    }

    // The component rendered with its three props, the sentence reduced to its amount
    private function render(int $shipping, int $free): string
    {
        $twig = new Environment(new ArrayLoader(['shipping' => (string) preg_replace('/\{% trans_default_domain .*? %\}/', '', $this->component())]));
        $twig->addFunction(new TwigFunction('payment_shipping_from', static fn (): ?int => null));
        $twig->addFunction(new TwigFunction('config', static fn (): ?string => null));
        $twig->addFilter(new TwigFilter('payment_short_price', new \ReflectionClass(SubscriptionExtension::class)->newInstanceWithoutConstructor()->shortPrice(...)));
        $twig->addFilter(new TwigFilter('trans', static fn (string $id, array $parameters = []): string => $parameters['%amount%'] ?? $id));

        return (string) preg_replace('/\s/u', ' ', $twig->render('shipping', ['shipping' => $shipping, 'free' => $free, 'currency' => 'EUR']));
    }
}
