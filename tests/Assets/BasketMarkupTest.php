<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Assets;

use PHPUnit\Framework\TestCase;

// Checks shipped templates match the controller BasketBehaviourTest runs, after the bar showed a count they lacked
class BasketMarkupTest extends TestCase
{
    private const string NAVBAR = 'templates/components/Basket/Navbar.html.twig';
    private const string BUTTON = 'templates/components/Basket/ViewButton.html.twig';

    // The layout-placed bar needs its own controller or its count and total targets stay empty
    public function testTheBarMountsTheControllerItsCountersAreTargetsOf(): void
    {
        $this->assertStringContainsString('data-controller="basket"', $this->read(self::NAVBAR), 'The bar waits for a controller around it, which the layout it is placed in never gives it.');
    }

    // The two the controller writes into, named as it names them (see updateBasketCounters in assets/js/basket.js)
    public function testTheButtonCarriesTheCountAndTheTotalTheControllerWrites(): void
    {
        $button = $this->read(self::BUTTON);

        $this->assertStringContainsString('data-basket-target="quantity"', $button);
        $this->assertStringContainsString('data-basket-target="total"', $button);
    }

    private function read(string $path): string
    {
        $file = \dirname(__DIR__, 2) . '/' . $path;

        $this->assertFileExists($file);

        return (string) file_get_contents($file);
    }
}
