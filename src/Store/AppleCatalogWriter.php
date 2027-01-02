<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Store;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Contract\InAppProduct;
use c975L\PaymentBundle\Contract\StoreSubscriptionProduct;
use c975L\PaymentBundle\Exception\StoreReviewPendingException;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

// Writes a product or subscription into App Store Connect, truncating names at 30 and descriptions at 45 characters
class AppleCatalogWriter
{
    use AppStoreConnectTrait;

    // The states of a screenshot whose bytes reached Apple, processed or being so; any other is an upload left half done
    private const array UPLOADED = ['UPLOAD_COMPLETE', 'COMPLETE'];

    // The states of a product Apple is reviewing, refusing any write on it
    private const array IN_REVIEW = ['WAITING_FOR_REVIEW', 'IN_REVIEW', 'PENDING_BINARY_APPROVAL'];

    // The states of a subscription Apple approved once, on sale or taken off since
    private const array APPROVED = ['APPROVED', 'DEVELOPER_REMOVED_FROM_SALE', 'REMOVED_FROM_SALE'];

    // How far ahead a price change is scheduled, Apple asking for one to two days by time zone
    private const string PRICE_NOTICE = '+2 days';

    // The state of a product's version placed in a submission not sent yet, its names locked until that submission is over
    private const string SUBMISSION_PREPARED = 'READY_FOR_REVIEW';

    // Apple's name of each period a subscription is sold by
    private const array PERIODS = ['month' => 'ONE_MONTH', 'year' => 'ONE_YEAR'];

    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    // Whether the team key and the app are set, which are not the keys verifying a purchase
    public function isConfigured(): bool
    {
        return '' !== $this->config('apple-app-id') && '' !== $this->config('apple-issuer-id') && '' !== $this->config('apple-key-id') && '' !== $this->config('apple-private-key');
    }

    // Creates the product if Apple does not have it, then brings everything else up to date; nothing is written while Apple reviews it
    public function write(InAppProduct $product): void
    {
        $found = $this->find($product->productId);
        if (self::isInReview($found)) {
            throw self::reviewPending();
        }
        $type = $found['attributes']['inAppPurchaseType'] ?? null;
        if (null !== $type && self::type($product) !== $type) {
            throw new \LogicException(sprintf('Apple holds "%s" as %s and never changes a type: sell it as %s under another product id', $product->productId, $type, self::type($product)));
        }

        $id = $found['id'] ?? $this->create($product);
        $this->writeNames($id, $product);
        $this->writePrice($id, $product->price);
        if (null !== $product->screenshot) {
            $this->writeScreenshot($id, $product->screenshot);
        }
    }

    // The names of a product, left for a later run when a prepared submission locks them, the product still going to review
    private function writeNames(string $id, InAppProduct $product): void
    {
        try {
            $this->writeLocalized('/v2/inAppPurchases/' . $id . '/inAppPurchaseLocalizations', 'inAppPurchaseLocalizations', ['inAppPurchaseV2' => ['type' => 'inAppPurchases', 'id' => $id]], $product->names, $product->descriptions);
        } catch (ClientExceptionInterface $e) {
            if (409 !== $e->getResponse()->getStatusCode() || !$this->isSubmissionPrepared($id)) {
                throw $e;
            }
        }
    }

    // Whether a version of the product waits in a submission not sent yet
    private function isSubmissionPrepared(string $id): bool
    {
        return [] !== $this->call('GET', '/v2/inAppPurchases/' . $id . '/versions', query: ['filter[state]' => self::SUBMISSION_PREPARED, 'limit' => 1])['data'];
    }

    // Creates the subscription, and its offer's group, if Apple does not have them, then brings price and names up to date, the names of one under review waiting for its end
    public function writeSubscription(StoreSubscriptionProduct $product): void
    {
        $group = $this->group($product);
        $found = $this->call('GET', '/v1/subscriptionGroups/' . $group . '/subscriptions', query: ['filter[productId]' => $product->productId, 'limit' => 1])['data'][0] ?? null;
        $id = $found['id'] ?? $this->createSubscription($group, $product);
        $this->writeSubscriptionPrice($id, $product->price, \in_array($found['attributes']['state'] ?? null, self::APPROVED, true));

        try {
            $this->writeLocalized('/v1/subscriptionGroups/' . $group . '/subscriptionGroupLocalizations', 'subscriptionGroupLocalizations', ['subscriptionGroup' => ['type' => 'subscriptionGroups', 'id' => $group]], $product->groupNames());
            $this->writeLocalized('/v1/subscriptions/' . $id . '/subscriptionLocalizations', 'subscriptionLocalizations', ['subscription' => ['type' => 'subscriptions', 'id' => $id]], $product->names, $product->descriptions);
        } catch (ClientExceptionInterface $e) {
            throw 409 === $e->getResponse()->getStatusCode() && self::isInReview($found) ? self::reviewPending() : $e;
        }
    }

    // Apple's name of what a product is, bought again each time it is used up or kept for good
    private static function type(InAppProduct $product): string
    {
        return $product->consumable ? 'CONSUMABLE' : 'NON_CONSUMABLE';
    }

    // Whether Apple is reviewing what it holds
    /** @param array<string, mixed>|null $found */
    private static function isInReview(?array $found): bool
    {
        return \in_array($found['attributes']['state'] ?? null, self::IN_REVIEW, true);
    }

    // What a write refused by a review under way is told as
    private static function reviewPending(): StoreReviewPendingException
    {
        return new StoreReviewPendingException('In review at Apple, brought up to date once it is over');
    }

    // Apple's id of the group an offer's periods share, with other offers or not, created when missing: a member holds one subscription of a group at a time and switches period inside it
    private function group(StoreSubscriptionProduct $product): string
    {
        $found = $this->call('GET', '/v1/apps/' . $this->config('apple-app-id') . '/subscriptionGroups', query: ['filter[referenceName]' => $product->group(), 'limit' => 1]);

        return $found['data'][0]['id'] ?? $this->call('POST', '/v1/subscriptionGroups', ['data' => [
            'type' => 'subscriptionGroups',
            'attributes' => ['referenceName' => $product->group()],
            'relationships' => ['app' => ['data' => ['type' => 'apps', 'id' => $this->config('apple-app-id')]]],
        ]])['data']['id'];
    }

    // A new subscription of a group, sold in every territory and in those Apple opens later
    private function createSubscription(string $group, StoreSubscriptionProduct $product): string
    {
        $id = $this->call('POST', '/v1/subscriptions', ['data' => [
            'type' => 'subscriptions',
            'attributes' => ['name' => mb_substr(($product->names['fr'] ?? $product->offer) . ' ' . $product->interval->value, 0, 64), 'productId' => $product->productId, 'subscriptionPeriod' => self::PERIODS[$product->interval->value], 'familySharable' => false, 'groupLevel' => $product->groupLevel()],
            'relationships' => ['group' => ['data' => ['type' => 'subscriptionGroups', 'id' => $group]]],
        ]])['data']['id'];

        $this->call('POST', '/v1/subscriptionAvailabilities', ['data' => [
            'type' => 'subscriptionAvailabilities',
            'attributes' => ['availableInNewTerritories' => true],
            'relationships' => ['subscription' => ['data' => ['type' => 'subscriptions', 'id' => $id]], 'availableTerritories' => ['data' => $this->territories()]],
        ]]);

        return $id;
    }

    // Prices via Apple price points per territory, skipping those already set, France last so a cut run resumes
    private function writeSubscriptionPrice(string $id, int $price, bool $approved): void
    {
        if ($price === ($this->currentPrices($id, 'FRA')['FRA'] ?? null)) {
            return;
        }

        $points = $this->call('GET', '/v1/subscriptions/' . $id . '/pricePoints', query: ['filter[territory]' => 'FRA', 'limit' => 8000])['data'];
        $point = self::pointAt($points, $price);
        $price = self::cents($point);
        $current = $this->currentPrices($id);
        if ($price === ($current['FRA'] ?? null)) {
            return;
        }

        // Without a date a price is the initial one, which Apple refuses to write again once the subscription is approved
        $startDate = $approved ? new \DateTimeImmutable(self::PRICE_NOTICE, new \DateTimeZone('UTC'))->format('Y-m-d') : null;
        $targets = array_map(static fn (array $other): array => ['id' => $other['id'], 'territory' => $other['relationships']['territory']['data']['id'], 'cents' => self::cents($other)], $this->call('GET', '/v1/subscriptionPricePoints/' . $point['id'] . '/equalizations', query: ['include' => 'territory', 'limit' => 8000])['data']);
        $targets[] = ['id' => $point['id'], 'territory' => 'FRA', 'cents' => $price];
        foreach ($targets as $target) {
            $held = $current[$target['territory']] ?? null;
            if ($target['cents'] === $held) {
                continue;
            }
            $this->call('POST', '/v1/subscriptionPrices', ['data' => [
                'type' => 'subscriptionPrices',
                // Members already subscribed keep a price that goes up, Apple moving them to one that goes down
                'attributes' => ['startDate' => $startDate, 'preserveCurrentPrice' => null === $held || $target['cents'] > $held],
                'relationships' => [
                    'subscription' => ['data' => ['type' => 'subscriptions', 'id' => $id]],
                    'subscriptionPricePoint' => ['data' => ['type' => 'subscriptionPricePoints', 'id' => $target['id']]],
                    'territory' => ['data' => ['type' => 'territories', 'id' => $target['territory']]],
                ],
            ]]);
        }
    }

    // The price a new member pays for a subscription, in cents, by territory, the one scheduled last where there is one, those only kept for earlier members left out
    /** @return array<string, int> */
    private function currentPrices(string $id, ?string $only = null): array
    {
        ['data' => $sets, 'included' => $points] = $this->pricePages($id, $only);
        $cents = [];
        foreach ($points as $included) {
            if ('subscriptionPricePoints' === ($included['type'] ?? null)) {
                $cents[$included['id']] = self::cents($included);
            }
        }

        // The latest start last, so it is the one kept, a price without a date being the first
        usort($sets, static fn (array $a, array $b): int => ($a['attributes']['startDate'] ?? '') <=> ($b['attributes']['startDate'] ?? ''));
        $current = [];
        foreach ($sets as $set) {
            $territory = $set['relationships']['territory']['data']['id'] ?? null;
            $pointId = $set['relationships']['subscriptionPricePoint']['data']['id'] ?? null;
            if (null !== $territory && isset($cents[$pointId]) && true !== ($set['attributes']['preserved'] ?? false)) {
                $current[$territory] = $cents[$pointId];
            }
        }

        return $current;
    }

    // Every price Apple holds for a subscription, page after page: a change adds one by territory, which a single page does not hold
    /** @return array{data: list<array<string, mixed>>, included: list<array<string, mixed>>} */
    private function pricePages(string $id, ?string $only): array
    {
        $query = ['include' => 'subscriptionPricePoint,territory', 'limit' => 200] + (null === $only ? [] : ['filter[territory]' => $only]);
        $pages = ['data' => [], 'included' => []];
        do {
            $answer = $this->call('GET', '/v1/subscriptions/' . $id . '/prices', query: $query);
            $pages['data'] = [...$pages['data'], ...$answer['data'] ?? []];
            $pages['included'] = [...$pages['included'], ...$answer['included'] ?? []];
            $next = $answer['links']['next'] ?? null;
            parse_str((string) parse_url((string) $next, \PHP_URL_QUERY), $query);
        } while (null !== $next);

        return $pages;
    }

    // A price point's customer price, in cents
    /** @param array<string, mixed> $point */
    private static function cents(array $point): int
    {
        return (int) round((float) ($point['attributes']['customerPrice'] ?? 0) * 100);
    }

    // The price point of the asked price, else the one a cent below: Apple sells at 137,99 € and not at 138,00 €
    /**
     * @param list<array<string, mixed>> $points
     *
     * @return array<string, mixed>
     */
    private static function pointAt(array $points, int $price): array
    {
        return array_find($points, static fn (array $point): bool => self::cents($point) === $price)
            ?? array_find($points, static fn (array $point): bool => self::cents($point) === $price - 1)
            ?? throw new \RuntimeException(sprintf('Apple has no price point at %.2f € for France, nor a cent below', $price / 100));
    }

    // Every territory Apple sells in
    /** @return list<array{type: string, id: string}> */
    private function territories(): array
    {
        return array_map(static fn (array $territory): array => ['type' => 'territories', 'id' => $territory['id']], $this->call('GET', '/v1/territories', query: ['limit' => 200])['data']);
    }

    // Updates or creates store names and descriptions per language, skipping unchanged ones Apple refuses during review
    /**
     * @param array<string, array{type: string, id: string}> $relationship
     * @param array<string, string>                          $names
     * @param array<string, string>|null                     $descriptions null for a resource that has none (a group)
     */
    private function writeLocalized(string $listPath, string $type, array $relationship, array $names, ?array $descriptions = null): void
    {
        $existing = [];
        foreach ($this->call('GET', $listPath, query: ['limit' => 50])['data'] as $localization) {
            $existing[$localization['attributes']['locale']] = $localization;
        }

        foreach ($names as $locale => $name) {
            $storeLocale = InAppProduct::STORE_LOCALES[$locale]['apple'] ?? null;
            if (null === $storeLocale) {
                continue;
            }
            $attributes = ['name' => mb_substr($name, 0, 30)] + (null === $descriptions ? [] : ['description' => mb_substr($descriptions[$locale] ?? $name, 0, 45)]);
            $known = $existing[$storeLocale] ?? null;
            if (null !== $known) {
                if ([] !== array_diff_assoc($attributes, $known['attributes'])) {
                    $this->call('PATCH', '/v1/' . $type . '/' . $known['id'], ['data' => ['type' => $type, 'id' => $known['id'], 'attributes' => $attributes]]);
                }
                continue;
            }
            $this->call('POST', '/v1/' . $type, ['data' => ['type' => $type, 'attributes' => $attributes + ['locale' => $storeLocale], 'relationships' => array_map(static fn (array $data): array => ['data' => $data], $relationship)]]);
        }
    }

    // The product as Apple holds it, null when it does not exist there yet
    /** @return array{id: string, attributes?: array<string, mixed>}|null */
    private function find(string $productId): ?array
    {
        $found = $this->call('GET', '/v1/apps/' . $this->config('apple-app-id') . '/inAppPurchasesV2', query: ['filter[productId]' => $productId, 'limit' => 1]);

        return $found['data'][0] ?? null;
    }

    // A new product, sold in every territory and in those Apple opens later
    private function create(InAppProduct $product): string
    {
        $id = $this->call('POST', '/v2/inAppPurchases', ['data' => [
            'type' => 'inAppPurchases',
            'attributes' => ['name' => mb_substr($product->names['fr'] ?? $product->productId, 0, 64), 'productId' => $product->productId, 'inAppPurchaseType' => self::type($product)],
            'relationships' => ['app' => ['data' => ['type' => 'apps', 'id' => $this->config('apple-app-id')]]],
        ]])['data']['id'];

        $this->call('POST', '/v1/inAppPurchaseAvailabilities', ['data' => [
            'type' => 'inAppPurchaseAvailabilities',
            'attributes' => ['availableInNewTerritories' => true],
            'relationships' => ['inAppPurchase' => ['data' => ['type' => 'inAppPurchases', 'id' => $id]], 'availableTerritories' => ['data' => $this->territories()]],
        ]]);

        return $id;
    }

    // The price is one of Apple's price points for France (see pointAt()), Apple deriving every other territory from it; one already set is not sent again
    private function writePrice(string $id, int $price): void
    {
        $current = $this->currentPrice($id);
        if ($price === $current) {
            return;
        }

        $points = $this->call('GET', '/v2/inAppPurchases/' . $id . '/pricePoints', query: ['filter[territory]' => 'FRA', 'limit' => 8000])['data'];
        $point = self::pointAt($points, $price);
        if (self::cents($point) === $current) {
            return;
        }

        $this->call('POST', '/v1/inAppPurchasePriceSchedules', [
            'data' => [
                'type' => 'inAppPurchasePriceSchedules',
                'relationships' => [
                    'inAppPurchase' => ['data' => ['type' => 'inAppPurchases', 'id' => $id]],
                    'baseTerritory' => ['data' => ['type' => 'territories', 'id' => 'FRA']],
                    'manualPrices' => ['data' => [['type' => 'inAppPurchasePrices', 'id' => '${price}']]],
                ],
            ],
            'included' => [[
                'type' => 'inAppPurchasePrices',
                'id' => '${price}',
                'attributes' => ['startDate' => null],
                'relationships' => ['inAppPurchasePricePoint' => ['data' => ['type' => 'inAppPurchasePricePoints', 'id' => $point['id']]]],
            ]],
        ]);
    }

    // The French price a product is sold at, in cents, null when it has none yet
    private function currentPrice(string $id): ?int
    {
        $answer = $this->call('GET', '/v2/inAppPurchases/' . $id, query: ['include' => 'iapPriceSchedule']);
        $schedule = $answer['data']['relationships']['iapPriceSchedule']['data']['id'] ?? null;
        if (null === $schedule) {
            return null;
        }

        $prices = $this->call('GET', '/v1/inAppPurchasePriceSchedules/' . $schedule . '/manualPrices', query: ['filter[territory]' => 'FRA', 'include' => 'inAppPurchasePricePoint', 'limit' => 200]);
        $price = array_find($prices['data'], static fn (array $candidate): bool => null === ($candidate['attributes']['endDate'] ?? null));
        $point = array_find($prices['included'] ?? [], static fn (array $included): bool => $included['id'] === ($price['relationships']['inAppPurchasePricePoint']['data']['id'] ?? null));

        return null === $point ? null : self::cents($point);
    }

    // A screenshot already uploaded is left alone; one whose upload was interrupted is deleted and sent again, so a run left half done is repaired by the next
    private function writeScreenshot(string $id, string $path): void
    {
        $existing = $this->call('GET', '/v2/inAppPurchases/' . $id . '/appStoreReviewScreenshot')['data'] ?? null;
        if (\in_array($existing['attributes']['assetDeliveryState']['state'] ?? null, self::UPLOADED, true)) {
            return;
        }
        if (isset($existing['id'])) {
            $this->call('DELETE', '/v1/inAppPurchaseAppStoreReviewScreenshots/' . $existing['id']);
        }

        $this->uploadScreenshot($id, $path);
    }

    // Apple's upload in three moves: a reservation telling where to send the bytes, the bytes, then the reservation marked uploaded with their checksum
    private function uploadScreenshot(string $id, string $path): void
    {
        $bytes = is_readable($path) ? file_get_contents($path) : false;
        if (false === $bytes || '' === $bytes) {
            throw new \RuntimeException(sprintf('The screenshot "%s" cannot be read', $path));
        }
        $reservation = $this->call('POST', '/v1/inAppPurchaseAppStoreReviewScreenshots', ['data' => [
            'type' => 'inAppPurchaseAppStoreReviewScreenshots',
            'attributes' => ['fileSize' => \strlen($bytes), 'fileName' => basename($path)],
            'relationships' => ['inAppPurchaseV2' => ['data' => ['type' => 'inAppPurchases', 'id' => $id]]],
        ]])['data'];

        foreach ($reservation['attributes']['uploadOperations'] as $operation) {
            $headers = [];
            foreach ($operation['requestHeaders'] ?? [] as $header) {
                $headers[$header['name']] = $header['value'];
            }
            $this->httpClient->request($operation['method'], $operation['url'], ['headers' => $headers, 'body' => substr($bytes, $operation['offset'], $operation['length'])])->getContent();
        }

        $this->call('PATCH', '/v1/inAppPurchaseAppStoreReviewScreenshots/' . $reservation['id'], ['data' => [
            'type' => 'inAppPurchaseAppStoreReviewScreenshots',
            'id' => $reservation['id'],
            'attributes' => ['uploaded' => true, 'sourceFileChecksum' => md5($bytes)],
        ]]);
    }
}
