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
use c975L\PaymentBundle\Contract\StoreReviewInterface;
use c975L\PaymentBundle\Contract\StoreSubscriptionInterface;
use c975L\PaymentBundle\Exception\StoreReviewPendingException;
use c975L\PaymentBundle\Registry\InAppProductProviderRegistry;
use c975L\PaymentBundle\Registry\InAppStoreRegistry;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

// Pushes what the sites' providers sell, and every period of their subscription offers, into every store holding the keys to write it, as BookBundle pushes its books to Google Books: the database is the only place a product is ever set up. What a store already holds unchanged is not written again, so it runs every day; a store failing on one product does not stop the others, its reason is reported instead
class InAppCatalogPublisher
{
    public function __construct(
        private readonly InAppStoreRegistry $storeRegistry,
        private readonly InAppProductProviderRegistry $providerRegistry,
        private readonly StoreSubscriptionService $subscriptionService,
    ) {
    }

    // Publishes every product and subscription, or the one named
    /** @return list<array{product: string, store: string, error: ?string, note: ?string}> one line per product and store, error null when written, then one per store reviewing them when it has something to say */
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

        return [...$report, ...$this->review($stores, $report), ...$this->publishSubscriptions($stores, $productId)];
    }

    // Sends what was just written to the review of the stores having one, told when there is something to say
    /**
     * @param array<string, InAppStoreInterface>                                         $stores
     * @param list<array{product: string, store: string, error: ?string, note: ?string}> $report
     *
     * @return list<array{product: string, store: string, error: ?string, note: ?string}>
     */
    private function review(array $stores, array $report): array
    {
        $reviews = [];
        foreach ($stores as $slug => $store) {
            $written = array_column(array_filter($report, static fn (array $line): bool => $slug === $line['store'] && null === $line['error'] && null === $line['note']), 'product');
            if ($store instanceof StoreReviewInterface && [] !== $written) {
                $reviews[] = $this->attempt('review', $slug, static fn (): ?string => $store->submitForReview($written));
            }
        }

        return array_values(array_filter($reviews, static fn (array $line): bool => null !== $line['error'] || null !== $line['note']));
    }

    // Publishes every period of the subscription offers, or the one named, into the stores selling subscriptions
    /**
     * @param array<string, InAppStoreInterface> $stores
     *
     * @return list<array{product: string, store: string, error: ?string, note: ?string}>
     */
    private function publishSubscriptions(array $stores, ?string $productId): array
    {
        $report = [];
        foreach ($this->subscriptionService->products() as $product) {
            if (null === $productId || $productId === $product->productId) {
                foreach (array_filter($stores, static fn (InAppStoreInterface $store): bool => $store instanceof StoreSubscriptionInterface) as $slug => $store) {
                    $report[] = $this->attempt($product->productId, $slug, static fn () => $store->publishSubscription($product));
                }
            }
        }

        return $report;
    }

    // One publication, its failure reported rather than thrown, a review under way or a store down being none, the next day's run making up for it
    /**
     * @param callable(): (string|void|null) $publish
     *
     * @return array{product: string, store: string, error: ?string, note: ?string}
     */
    private function attempt(string $productId, string $slug, callable $publish): array
    {
        $error = $note = null;
        try {
            $note = $publish();
        } catch (StoreReviewPendingException $e) {
            $note = $e->getMessage();
        } catch (TransportExceptionInterface | ServerExceptionInterface $e) {
            $note = 'Not reached, tried again at the next run: ' . $e->getMessage();
        } catch (ClientExceptionInterface $e) {
            $error = self::refusal($e);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        return ['product' => $productId, 'store' => $slug, 'error' => $error, 'note' => $note];
    }

    // A refusal with the store's own reasons, Apple's under "errors" and Google's under "error", which the exception leaves out
    private static function refusal(ClientExceptionInterface $e): string
    {
        $answer = json_decode($e->getResponse()->getContent(false), true);
        $reasons = array_filter([...array_column($answer['errors'] ?? [], 'detail'), $answer['error']['message'] ?? null]);

        return implode(' ', [$e->getMessage(), ...array_unique($reasons)]);
    }
}
