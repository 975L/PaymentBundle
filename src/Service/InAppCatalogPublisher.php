<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Service;

use c975L\PaymentBundle\Contract\InAppStoreInterface;
use c975L\PaymentBundle\Contract\StoreSubscriptionInterface;
use c975L\PaymentBundle\Registry\InAppProductProviderRegistry;
use c975L\PaymentBundle\Registry\InAppStoreRegistry;

// Pushes what the sites' providers sell, and every period of their subscription offers, into every store holding the keys to write it, as BookBundle pushes its books to Google Books: the database is the only place a product is ever set up. A store failing on one product does not stop the others, its reason is reported instead
class InAppCatalogPublisher
{
    public function __construct(
        private readonly InAppStoreRegistry $storeRegistry,
        private readonly InAppProductProviderRegistry $providerRegistry,
        private readonly StoreSubscriptionService $subscriptionService,
    ) {
    }

    // Publishes every product and subscription, or the one named
    /** @return list<array{product: string, store: string, error: ?string}> one line per product and store, error null when written */
    public function publish(?string $productId = null): array
    {
        $stores = array_filter($this->storeRegistry->all(), static fn ($store): bool => $store->canPublish());
        $report = [];
        foreach ($this->providerRegistry->all() as $provider) {
            foreach ($provider->getProducts() as $product) {
                if (null !== $productId && $productId !== $product->productId) {
                    continue;
                }
                foreach ($stores as $slug => $store) {
                    $report[] = $this->attempt($product->productId, $slug, static fn () => $store->publishProduct($product));
                }
            }
        }

        foreach ($this->subscriptionService->products() as $product) {
            if (null === $productId || $productId === $product->productId) {
                foreach (array_filter($stores, static fn (InAppStoreInterface $store): bool => $store instanceof StoreSubscriptionInterface) as $slug => $store) {
                    $report[] = $this->attempt($product->productId, $slug, static fn () => $store->publishSubscription($product));
                }
            }
        }

        return $report;
    }

    // One publication, its failure reported rather than thrown
    /** @return array{product: string, store: string, error: ?string} */
    private function attempt(string $productId, string $slug, callable $publish): array
    {
        try {
            $publish();

            return ['product' => $productId, 'store' => $slug, 'error' => null];
        } catch (\Throwable $e) {
            return ['product' => $productId, 'store' => $slug, 'error' => $e->getMessage()];
        }
    }
}
