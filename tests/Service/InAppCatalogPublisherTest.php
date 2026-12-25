<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Service;

use c975L\PaymentBundle\Contract\InAppProduct;
use c975L\PaymentBundle\Contract\InAppProductProviderInterface;
use c975L\PaymentBundle\Contract\InAppStoreInterface;
use c975L\PaymentBundle\Contract\StoreReviewInterface;
use c975L\PaymentBundle\Contract\StoreSubscriptionInterface;
use c975L\PaymentBundle\Contract\StoreSubscriptionProduct;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Exception\StoreReviewPendingException;
use c975L\PaymentBundle\Registry\InAppProductProviderRegistry;
use c975L\PaymentBundle\Registry\InAppStoreRegistry;
use c975L\PaymentBundle\Service\InAppCatalogPublisher;
use c975L\PaymentBundle\Service\StoreSubscriptionService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

// Every product into every store able to write it, one failure reported without stopping the rest
class InAppCatalogPublisherTest extends TestCase
{
    public function testEachProductGoesToEachStoreAbleToPublish(): void
    {
        $apple = $this->store('apple', canPublish: true, failsOn: 'back.b');
        $google = $this->store('google', canPublish: false);

        $report = new InAppCatalogPublisher(new InAppStoreRegistry([$apple, $google]), new InAppProductProviderRegistry([$this->provider()]), $this->subscriptions())->publish();

        $this->assertSame([
            ['product' => 'back.a', 'store' => 'apple', 'error' => null, 'note' => null],
            ['product' => 'back.b', 'store' => 'apple', 'error' => 'refused', 'note' => null],
        ], $report);
    }

    public function testOneProductCanBePublishedAlone(): void
    {
        $report = new InAppCatalogPublisher(new InAppStoreRegistry([$this->store('apple', canPublish: true)]), new InAppProductProviderRegistry([$this->provider()]), $this->subscriptions())->publish('back.b');

        $this->assertSame(['back.b'], array_column($report, 'product'));
    }

    // Each period of a subscription offer goes to the stores selling subscriptions, a store selling none being skipped
    public function testEachSubscriptionGoesToEachStoreSellingThem(): void
    {
        $google = $this->createStubForIntersectionOfInterfaces([InAppStoreInterface::class, StoreSubscriptionInterface::class]);
        $google->method('getSlug')->willReturn('google');
        $google->method('canPublish')->willReturn(true);
        $subscriptions = $this->createStub(StoreSubscriptionService::class);
        $subscriptions->method('products')->willReturn([new StoreSubscriptionProduct('sub.item_1.month', 'item-1', SubscriptionInterval::Month, 900, ['fr' => 'Item'])]);

        $report = new InAppCatalogPublisher(new InAppStoreRegistry([$google, $this->store('apple', canPublish: true)]), new InAppProductProviderRegistry([]), $subscriptions)->publish();

        $this->assertSame([['product' => 'sub.item_1.month', 'store' => 'google', 'error' => null, 'note' => null]], $report);
    }

    // The products written go to the review of the store having one, one already in review being told as such, neither failed nor sent again
    public function testTheProductsWrittenAreSentToReview(): void
    {
        $apple = $this->createMockForIntersectionOfInterfaces([InAppStoreInterface::class, StoreReviewInterface::class]);
        $apple->method('getSlug')->willReturn('apple');
        $apple->method('canPublish')->willReturn(true);
        $apple->method('publishProduct')->willReturnCallback(static fn (InAppProduct $product) => 'back.b' === $product->productId ? throw new StoreReviewPendingException('In review') : null);
        $apple->expects($this->once())->method('submitForReview')->with(['back.a'])->willReturn('Sent to review: back.a');

        $report = new InAppCatalogPublisher(new InAppStoreRegistry([$apple]), new InAppProductProviderRegistry([$this->provider()]), $this->subscriptions())->publish();

        $this->assertSame([
            ['product' => 'back.a', 'store' => 'apple', 'error' => null, 'note' => null],
            ['product' => 'back.b', 'store' => 'apple', 'error' => null, 'note' => 'In review'],
            ['product' => 'review', 'store' => 'apple', 'error' => null, 'note' => 'Sent to review: back.a'],
        ], $report);
    }

    // A store down for a moment is told, the next day's run making up for it
    public function testAStoreDownIsNoFailure(): void
    {
        $store = $this->createStub(InAppStoreInterface::class);
        $store->method('getSlug')->willReturn('google');
        $store->method('canPublish')->willReturn(true);
        $store->method('publishProduct')->willThrowException(new TransportException('timeout'));

        $report = new InAppCatalogPublisher(new InAppStoreRegistry([$store]), new InAppProductProviderRegistry([$this->provider()]), $this->subscriptions())->publish('back.a');

        $this->assertNull($report[0]['error']);
        $this->assertStringContainsString('tried again', (string) $report[0]['note']);
    }

    // A refusal carries the store's own reason, Apple's or Google's, and stands alone when the answer gives none
    public function testARefusalTellsTheReasonOfTheStore(): void
    {
        foreach (['{"errors":[{"detail":"Price refused."}]}' => ' Price refused.', '{"error":{"message":"Price refused."}}' => ' Price refused.', 'Conflict' => '"https://example.com/".'] as $answer => $expected) {
            $client = new MockHttpClient(new MockResponse($answer, ['http_code' => 409]));
            $store = $this->createStub(InAppStoreInterface::class);
            $store->method('getSlug')->willReturn('apple');
            $store->method('canPublish')->willReturn(true);
            $store->method('publishProduct')->willReturnCallback(static function () use ($client): void {
                $client->request('POST', 'https://example.com/')->getContent();
            });

            $report = new InAppCatalogPublisher(new InAppStoreRegistry([$store]), new InAppProductProviderRegistry([$this->provider()]), $this->subscriptions())->publish('back.a');

            $this->assertStringContainsString('409', (string) $report[0]['error']);
            $this->assertStringEndsWith($expected, (string) $report[0]['error']);
        }
    }

    private function subscriptions(): StoreSubscriptionService
    {
        $subscriptions = $this->createStub(StoreSubscriptionService::class);
        $subscriptions->method('products')->willReturn([]);

        return $subscriptions;
    }

    private function store(string $slug, bool $canPublish, ?string $failsOn = null): InAppStoreInterface
    {
        $store = $this->createStub(InAppStoreInterface::class);
        $store->method('getSlug')->willReturn($slug);
        $store->method('canPublish')->willReturn($canPublish);
        $store->method('publishProduct')->willReturnCallback(static function (InAppProduct $product) use ($failsOn): void {
            if ($product->productId === $failsOn) {
                throw new \RuntimeException('refused');
            }
        });

        return $store;
    }

    private function provider(): InAppProductProviderInterface
    {
        $provider = $this->createStub(InAppProductProviderInterface::class);
        $provider->method('getProducts')->willReturn([new InAppProduct('back.a', 100, ['fr' => 'A']), new InAppProduct('back.b', 200, ['fr' => 'B'])]);

        return $provider;
    }
}
