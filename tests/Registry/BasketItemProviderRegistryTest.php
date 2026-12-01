<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Registry;

use c975L\PaymentBundle\Contract\AccountBasketItemProviderInterface;
use c975L\PaymentBundle\Contract\BasketItemProviderInterface;
use c975L\PaymentBundle\Contract\CatalogueBasketItemProviderInterface;
use c975L\PaymentBundle\Contract\ShippingBasketItemProviderInterface;
use c975L\PaymentBundle\Registry\BasketItemProviderRegistry;
use PHPUnit\Framework\TestCase;

// How the basket reaches the bundle owning a line: every satellite registers its own kind, and nothing here knows what any of them sells
class BasketItemProviderRegistryTest extends TestCase
{
    // Nothing sells anything yet - the registry answers empty rather than raising on construction
    public function testAnEmptyRegistryHoldsNoKind(): void
    {
        $registry = new BasketItemProviderRegistry([]);

        $this->assertSame([], $registry->getKinds());
        $this->assertFalse($registry->has('product'));
    }

    // The providers are read on first use only, so one depending on a service built from the registry does not loop at construction
    public function testProvidersAreReadOnFirstUse(): void
    {
        $read = false;
        $providers = (function () use (&$read): \Generator {
            $read = true;
            yield $this->provider('product');
        })();

        $registry = new BasketItemProviderRegistry($providers);
        $this->assertFalse($read);

        $this->assertTrue($registry->has('product'));
        $this->assertTrue($read);
        $this->assertSame(['product'], $registry->getKinds());
    }

    // Providers are keyed on the kind they claim, which is what a basket line names
    public function testEveryProviderIsKeyedOnItsKind(): void
    {
        $product = $this->provider('product');
        $crowdfunding = $this->provider('crowdfunding');

        $registry = new BasketItemProviderRegistry([$product, $crowdfunding]);

        $this->assertSame(['product', 'crowdfunding'], $registry->getKinds());
        $this->assertTrue($registry->has('product'));
        $this->assertSame($product, $registry->get('product'));
        $this->assertSame($crowdfunding, $registry->get('crowdfunding'));
    }

    // A line naming a kind no installed bundle claims is a wiring mistake, and must say so rather than answer null
    public function testAnUnknownKindThrows(): void
    {
        $registry = new BasketItemProviderRegistry([$this->provider('product')]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('No BasketItemProviderInterface registered for kind "book"');

        $registry->get('book');
    }

    // Two bundles claiming the same kind is a collision the container cannot catch: the last registered wins, and the count says so
    public function testTheLastProviderOfAKindWins(): void
    {
        $first = $this->provider('product');
        $second = $this->provider('product');

        $registry = new BasketItemProviderRegistry([$first, $second]);

        $this->assertSame(['product'], $registry->getKinds());
        $this->assertSame($second, $registry->get('product'));
    }

    // Nothing installed sells out of a catalogue - a site running the basket for payment links alone draws no "continue shopping" button
    public function testNoCatalogueUrlWithoutACatalogueProvider(): void
    {
        $registry = new BasketItemProviderRegistry([$this->provider('payment_link')]);

        $this->assertNull($registry->getCatalogueUrl());
    }

    // The first listing installed wins, and a provider whose catalogue is not reachable for now is passed over rather than answered with null
    public function testTheFirstReachableCatalogueWins(): void
    {
        $closed = $this->catalogueProvider('crowdfunding', null);
        $shop = $this->catalogueProvider('product', '/shop#products');

        $registry = new BasketItemProviderRegistry([$this->provider('payment_link'), $closed, $shop]);

        $this->assertSame('/shop#products', $registry->getCatalogueUrl());
    }

    // A basket holding one line sold to an account asks for a sign-in, whatever else it holds - and a kind nobody claims any more asks for nothing
    public function testAnAccountIsRequiredAsSoonAsOneKindAsksForIt(): void
    {
        $credits = $this->createStub(AccountProviderDouble::class);
        $credits->method('getKind')->willReturn('purchasecredits');

        $registry = new BasketItemProviderRegistry([$this->provider('product'), $credits]);

        $this->assertTrue($registry->requiresAccount(['product', 'purchasecredits']));
        $this->assertFalse($registry->requiresAccount(['product', 'gone']));
        $this->assertFalse($registry->requiresAccount([]));
    }

    // One provider posting something is enough, and a provider not implementing the contract is taken for posting nothing (opt-in, see ShippingBasketItemProviderInterface)
    public function testParcelsAreShippedAsSoonAsOneProviderPostsSomething(): void
    {
        $this->assertFalse(new BasketItemProviderRegistry([])->shipsParcels());
        $this->assertFalse(new BasketItemProviderRegistry([$this->provider('payment_link')])->shipsParcels());
        $this->assertFalse(new BasketItemProviderRegistry([$this->shippingProvider('book', false)])->shipsParcels());
        $this->assertTrue(new BasketItemProviderRegistry([$this->provider('payment_link'), $this->shippingProvider('book', false), $this->shippingProvider('product', true)])->shipsParcels());
    }

    private function shippingProvider(string $kind, bool $shipsParcels): BasketItemProviderInterface
    {
        $provider = $this->createStub(ShippingProviderDouble::class);
        $provider->method('getKind')->willReturn($kind);
        $provider->method('shipsParcels')->willReturn($shipsParcels);

        return $provider;
    }

    private function catalogueProvider(string $kind, ?string $url): BasketItemProviderInterface
    {
        $provider = $this->createStub(CatalogueProviderDouble::class);
        $provider->method('getKind')->willReturn($kind);
        $provider->method('getCatalogueUrl')->willReturn($url);

        return $provider;
    }

    private function provider(string $kind): BasketItemProviderInterface
    {
        $provider = $this->createStub(BasketItemProviderInterface::class);
        $provider->method('getKind')->willReturn($kind);

        return $provider;
    }
}

// A provider selling out of a listing, both contracts held at once as ShopBundle's own does
interface CatalogueProviderDouble extends BasketItemProviderInterface, CatalogueBasketItemProviderInterface
{
}

// A provider whose lines land on an account, both contracts held at once as PurchaseCreditsBundle's own does
interface AccountProviderDouble extends BasketItemProviderInterface, AccountBasketItemProviderInterface
{
}

// A provider whose lines can be posted, both contracts held at once as ShopBundle's own does
interface ShippingProviderDouble extends BasketItemProviderInterface, ShippingBasketItemProviderInterface
{
}
