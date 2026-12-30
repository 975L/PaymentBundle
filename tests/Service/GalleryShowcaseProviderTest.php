<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Service;

use c975L\PaymentBundle\Service\GalleryShowcaseProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

// Showcase provides sample amounts since config is unset on a non-selling site and blocks would be empty
class GalleryShowcaseProviderTest extends TestCase
{
    // Real component not rendered as bare Environment lacks config() and currency formatting, so a stub prints input
    private function createProvider(): GalleryShowcaseProvider
    {
        $twig = new Environment(new ArrayLoader([
            '@c975LPayment/components/Basket/Shipping.html.twig' => '{{ shipping|default("none") }}|{{ free|default("none") }}|{{ currency }}',
            '@c975LPayment/subscription/_offers.html.twig' => '{{ cards|map(card => card.id)|join(",") }}|{{ subscribe ? "forms" : "none" }}|{{ link }}|{{ currency }}|{{ name }}',
        ]));

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id) => $id);

        return new GalleryShowcaseProvider($twig, $translator);
    }

    // Stands in for its own kind, so the showcase suppresses that kind's own empty preview card
    public function testTheShowcaseStandsInForTheShippingBlockKind(): void
    {
        $showcases = $this->createProvider()->getShowcases();

        $this->assertSame(['label.block_shipping', 'label.block_subscription_offers'], array_keys($showcases));
        $this->assertSame('payment_shipping', $showcases['label.block_shipping']['kind']);
        $this->assertSame('label.block_shipping_description', $showcases['label.block_shipping']['description']);
    }

    // One variant per sentence the component can say - a single one would show a third of what the block offers a page
    public function testEachVariantHandsOverTheAmountsMakingTheComponentSayItsOwnSentence(): void
    {
        $variants = $this->createProvider()->getShowcases()['label.block_shipping']['variants'];

        $this->assertSame(['Seuil de gratuité', 'Forfait', 'Livraison offerte'], array_keys($variants));
        $this->assertSame('none|5000|EUR', $variants['Seuil de gratuité']);
        $this->assertSame('490|0|EUR', $variants['Forfait']);
        $this->assertSame('0|0|EUR', $variants['Livraison offerte']);
    }

    // Sample offers, without a form, their buttons leading nowhere, each variant with a switch of its own
    public function testTheOffersAreSamplesNobodyCanSubscribeTo(): void
    {
        $showcase = $this->createProvider()->getShowcases()['label.block_subscription_offers'];

        $this->assertSame('payment_subscription_offers', $showcase['kind']);
        $this->assertSame('free,item-1,item-2|none|#|EUR|showcase-free', $showcase['variants']['Avec une offre gratuite']);
        $this->assertSame('item-1,item-2|none|#|EUR|showcase-paid', $showcase['variants']['Offres payantes seules']);
    }
}
