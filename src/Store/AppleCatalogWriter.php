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
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use Symfony\Contracts\HttpClient\HttpClientInterface;

// Writes a product or a subscription into App Store Connect with the team key (the one EAS builds with): created once with its availability everywhere, then on every run its names and descriptions, its price for France, and a one-off product's review screenshot until Apple holds a whole one. Apple caps a store name at 30 characters and a description at 45, so both are cut there
class AppleCatalogWriter
{
    use StoreConfigTrait;

    private const string API = 'https://api.appstoreconnect.apple.com';

    // The states of a screenshot whose bytes reached Apple, processed or being so; any other is an upload left half done
    private const array UPLOADED = ['UPLOAD_COMPLETE', 'COMPLETE'];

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

    // Creates the product if Apple does not have it, then brings everything else up to date
    public function write(InAppProduct $product): void
    {
        $id = $this->find($product->productId) ?? $this->create($product);
        $this->writeLocalized('/v2/inAppPurchases/' . $id . '/inAppPurchaseLocalizations', 'inAppPurchaseLocalizations', ['inAppPurchaseV2' => ['type' => 'inAppPurchases', 'id' => $id]], $product->names, $product->descriptions);
        $this->writePrice($id, $product->price);
        if (null !== $product->screenshot) {
            $this->writeScreenshot($id, $product->screenshot);
        }
    }

    // Creates the subscription, and its offer's group, if Apple does not have them, then brings names and price up to date
    public function writeSubscription(StoreSubscriptionProduct $product): void
    {
        $group = $this->group($product);
        $found = $this->call('GET', '/v1/subscriptionGroups/' . $group . '/subscriptions', query: ['filter[productId]' => $product->productId, 'limit' => 1]);
        $id = $found['data'][0]['id'] ?? $this->createSubscription($group, $product);
        $this->writeLocalized('/v1/subscriptions/' . $id . '/subscriptionLocalizations', 'subscriptionLocalizations', ['subscription' => ['type' => 'subscriptions', 'id' => $id]], $product->names, $product->descriptions);
        $this->writeSubscriptionPrice($id, $product->price);
    }

    // Apple's id of the group an offer's periods share, created with its names when missing: a member holds one subscription of a group at a time and switches period inside it
    private function group(StoreSubscriptionProduct $product): string
    {
        $found = $this->call('GET', '/v1/apps/' . $this->config('apple-app-id') . '/subscriptionGroups', query: ['filter[referenceName]' => $product->group(), 'limit' => 1]);
        $id = $found['data'][0]['id'] ?? $this->call('POST', '/v1/subscriptionGroups', ['data' => [
            'type' => 'subscriptionGroups',
            'attributes' => ['referenceName' => $product->group()],
            'relationships' => ['app' => ['data' => ['type' => 'apps', 'id' => $this->config('apple-app-id')]]],
        ]])['data']['id'];
        $this->writeLocalized('/v1/subscriptionGroups/' . $id . '/subscriptionGroupLocalizations', 'subscriptionGroupLocalizations', ['subscriptionGroup' => ['type' => 'subscriptionGroups', 'id' => $id]], $product->names);

        return $id;
    }

    // A new subscription of a group, sold in every territory and in those Apple opens later
    private function createSubscription(string $group, StoreSubscriptionProduct $product): string
    {
        $id = $this->call('POST', '/v1/subscriptions', ['data' => [
            'type' => 'subscriptions',
            'attributes' => ['name' => mb_substr(($product->names['fr'] ?? $product->offer) . ' ' . $product->interval->value, 0, 64), 'productId' => $product->productId, 'subscriptionPeriod' => self::PERIODS[$product->interval->value], 'familySharable' => false, 'groupLevel' => SubscriptionInterval::Year === $product->interval ? 1 : 2],
            'relationships' => ['group' => ['data' => ['type' => 'subscriptionGroups', 'id' => $group]]],
        ]])['data']['id'];

        $this->call('POST', '/v1/subscriptionAvailabilities', ['data' => [
            'type' => 'subscriptionAvailabilities',
            'attributes' => ['availableInNewTerritories' => true],
            'relationships' => ['subscription' => ['data' => ['type' => 'subscriptions', 'id' => $id]], 'availableTerritories' => ['data' => $this->territories()]],
        ]]);

        return $id;
    }

    // The French price as one of Apple's price points, and its equivalent in every other territory, Apple deriving none by itself for a subscription. Only a territory not at its price yet is written, France last, so a run cut short is finished by the next; members already subscribed keep the price they took out
    private function writeSubscriptionPrice(string $id, int $price): void
    {
        $points = $this->call('GET', '/v1/subscriptions/' . $id . '/pricePoints', query: ['filter[territory]' => 'FRA', 'limit' => 8000])['data'];
        $point = array_find($points, static fn (array $candidate): bool => self::cents($candidate) === $price) ?? throw new \RuntimeException(sprintf('Apple has no subscription price point at %.2f € for France', $price / 100));
        $current = $this->currentPrices($id);

        $targets = array_map(static fn (array $other): array => ['id' => $other['id'], 'territory' => $other['relationships']['territory']['data']['id'], 'cents' => self::cents($other)], $this->call('GET', '/v1/subscriptionPricePoints/' . $point['id'] . '/equalizations', query: ['include' => 'territory', 'limit' => 8000])['data']);
        $targets[] = ['id' => $point['id'], 'territory' => 'FRA', 'cents' => $price];
        foreach ($targets as $target) {
            if (\in_array($target['cents'], $current[$target['territory']] ?? [], true)) {
                continue;
            }
            $this->call('POST', '/v1/subscriptionPrices', ['data' => [
                'type' => 'subscriptionPrices',
                'attributes' => ['startDate' => null, 'preserveCurrentPrice' => true],
                'relationships' => [
                    'subscription' => ['data' => ['type' => 'subscriptions', 'id' => $id]],
                    'subscriptionPricePoint' => ['data' => ['type' => 'subscriptionPricePoints', 'id' => $target['id']]],
                    'territory' => ['data' => ['type' => 'territories', 'id' => $target['territory']]],
                ],
            ]]);
        }
    }

    // The prices a subscription has, in cents, by territory
    /** @return array<string, list<int>> */
    private function currentPrices(string $id): array
    {
        $answer = $this->call('GET', '/v1/subscriptions/' . $id . '/prices', query: ['include' => 'subscriptionPricePoint,territory', 'limit' => 200]);
        $cents = [];
        foreach ($answer['included'] ?? [] as $included) {
            if ('subscriptionPricePoints' === ($included['type'] ?? null)) {
                $cents[$included['id']] = self::cents($included);
            }
        }

        $current = [];
        foreach ($answer['data'] ?? [] as $set) {
            $territory = $set['relationships']['territory']['data']['id'] ?? null;
            $pointId = $set['relationships']['subscriptionPricePoint']['data']['id'] ?? null;
            if (null !== $territory && isset($cents[$pointId])) {
                $current[$territory][] = $cents[$pointId];
            }
        }

        return $current;
    }

    // A price point's customer price, in cents
    /** @param array<string, mixed> $point */
    private static function cents(array $point): int
    {
        return (int) round((float) ($point['attributes']['customerPrice'] ?? 0) * 100);
    }

    // Every territory Apple sells in
    /** @return list<array{type: string, id: string}> */
    private function territories(): array
    {
        return array_map(static fn (array $territory): array => ['type' => 'territories', 'id' => $territory['id']], $this->call('GET', '/v1/territories', query: ['limit' => 200])['data']);
    }

    // The names, and descriptions where given, of each language the stores know: updated where Apple has another, created where it has none; one unchanged is not sent again, Apple refusing any write on it while a review is pending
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
            $storeLocale = InAppProduct::STORE_LOCALES[$locale] ?? null;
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

    // Apple's id of the product, null when it does not exist there yet
    private function find(string $productId): ?string
    {
        $found = $this->call('GET', '/v1/apps/' . $this->config('apple-app-id') . '/inAppPurchasesV2', query: ['filter[productId]' => $productId, 'limit' => 1]);

        return $found['data'][0]['id'] ?? null;
    }

    // A new product, sold in every territory and in those Apple opens later
    private function create(InAppProduct $product): string
    {
        $id = $this->call('POST', '/v2/inAppPurchases', ['data' => [
            'type' => 'inAppPurchases',
            'attributes' => ['name' => mb_substr($product->names['fr'] ?? $product->productId, 0, 64), 'productId' => $product->productId, 'inAppPurchaseType' => 'NON_CONSUMABLE'],
            'relationships' => ['app' => ['data' => ['type' => 'apps', 'id' => $this->config('apple-app-id')]]],
        ]])['data']['id'];

        $this->call('POST', '/v1/inAppPurchaseAvailabilities', ['data' => [
            'type' => 'inAppPurchaseAvailabilities',
            'attributes' => ['availableInNewTerritories' => true],
            'relationships' => ['inAppPurchase' => ['data' => ['type' => 'inAppPurchases', 'id' => $id]], 'availableTerritories' => ['data' => $this->territories()]],
        ]]);

        return $id;
    }

    // The price is one of Apple's price points for France, the one whose customer price is exactly the asked one - 1,00 € is one of them - Apple deriving every other territory from it
    private function writePrice(string $id, int $price): void
    {
        $points = $this->call('GET', '/v2/inAppPurchases/' . $id . '/pricePoints', query: ['filter[territory]' => 'FRA', 'limit' => 8000])['data'];
        $point = array_find($points, static fn (array $candidate): bool => self::cents($candidate) === $price);
        if (null === $point) {
            throw new \RuntimeException(sprintf('Apple has no price point at %.2f € for France', $price / 100));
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

    // A call to the App Store Connect API under the team token, its JSON answer decoded
    /**
     * @param array<string, mixed>|null $body
     * @param array<string, mixed>      $query
     *
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, ?array $body = null, array $query = []): array
    {
        $options = ['headers' => ['Authorization' => 'Bearer ' . $this->token()], 'query' => $query];
        if (null !== $body) {
            $options['json'] = $body;
        }
        $response = $this->httpClient->request($method, self::API . $path, $options);

        return 204 === $response->getStatusCode() ? [] : $response->toArray();
    }

    // The App Store Connect token, team key, twenty minutes at most
    private function token(): string
    {
        return Jwt::sign(
            ['kid' => $this->config('apple-key-id')],
            ['iss' => $this->config('apple-issuer-id'), 'iat' => time(), 'exp' => time() + 1200, 'aud' => 'appstoreconnect-v1'],
            $this->config('apple-private-key'),
        );
    }
}
