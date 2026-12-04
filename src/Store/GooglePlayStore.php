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
use c975L\PaymentBundle\Contract\InAppStoreInterface;
use c975L\PaymentBundle\Contract\InAppTransaction;
use c975L\PaymentBundle\Contract\StoreSubscriptionInterface;
use c975L\PaymentBundle\Contract\StoreSubscriptionProduct;
use c975L\PaymentBundle\Contract\SubscriptionState;
use c975L\PaymentBundle\Enum\PaymentEvent;
use c975L\PaymentBundle\Exception\InvalidNotificationException;
use c975L\PaymentBundle\Exception\PaymentUnavailableException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

// Google Play, through the Android Publisher API and one service account doing it all - verifying, acknowledging, writing the catalogue - once it is invited on the app in the Play Console. Its notifications come by Pub/Sub push, the subscription's url carrying the token of google-play-notification-token, the payload itself being signed by nobody
class GooglePlayStore implements InAppStoreInterface, StoreSubscriptionInterface
{
    use StoreConfigTrait;

    private const string API = 'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/';

    // Google's purchase states, only the first of which is a sale
    private const int PURCHASED = 0;

    // Google's subscription states, as the site's own: a subscription whose renewal was stopped stays active to the end of the period paid
    private const array STATES = [
        'SUBSCRIPTION_STATE_ACTIVE' => 'active',
        'SUBSCRIPTION_STATE_CANCELED' => 'active',
        'SUBSCRIPTION_STATE_IN_GRACE_PERIOD' => 'past_due',
        'SUBSCRIPTION_STATE_ON_HOLD' => 'unpaid',
        'SUBSCRIPTION_STATE_PAUSED' => 'paused',
        'SUBSCRIPTION_STATE_EXPIRED' => 'canceled',
        'SUBSCRIPTION_STATE_PENDING_PURCHASE_CANCELED' => 'canceled',
    ];

    // Google's duration of each period a subscription is sold by
    private const array PERIODS = ['month' => 'P1M', 'year' => 'P1Y'];

    private ?string $accessToken = null;

    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    public function getSlug(): string
    {
        return 'google';
    }

    public function isConfigured(): bool
    {
        return '' !== $this->config('google-play-package-name') && null !== $this->serviceAccount();
    }

    public function verifyPurchase(array $proof): ?InAppTransaction
    {
        $productId = $proof['productId'] ?? null;
        $token = $proof['purchaseToken'] ?? null;
        if (!\is_string($productId) || !\is_string($token) || '' === $token) {
            throw new InvalidNotificationException('No product id and purchase token to look up');
        }

        try {
            $response = $this->call('GET', 'purchases/products/' . rawurlencode($productId) . '/tokens/' . rawurlencode($token));
            if (\in_array($response->getStatusCode(), [400, 404, 410], true)) {
                throw new InvalidNotificationException('Google knows no such purchase');
            }
            $purchase = $response->toArray();
        } catch (HttpClientException $e) {
            throw $this->unreachable($e);
        }
        if (self::PURCHASED !== ($purchase['purchaseState'] ?? null)) {
            return null;
        }

        return new InAppTransaction(
            store: $this->getSlug(),
            productId: $productId,
            transactionId: self::transactionId($token),
            accountToken: $purchase['obfuscatedExternalAccountId'] ?? null,
            environment: 0 === ($purchase['purchaseType'] ?? null) ? 'sandbox' : 'production',
            purchaseToken: $token,
            acknowledged: 1 === ($purchase['acknowledgementState'] ?? null),
        );
    }

    public function acknowledge(InAppTransaction $transaction): void
    {
        if ($transaction->acknowledged || null === $transaction->purchaseToken) {
            return;
        }

        try {
            $this->call('POST', 'purchases/products/' . rawurlencode($transaction->productId) . '/tokens/' . rawurlencode($transaction->purchaseToken) . ':acknowledge')->getContent();
        } catch (HttpClientException $e) {
            throw $this->unreachable($e);
        }
    }

    // Only a voided one-off purchase is acted on, found back by its purchase token since the notification names no product
    public function readNotification(Request $request): ?InAppTransaction
    {
        $data = $this->notification($request);
        $voided = $data['voidedPurchaseNotification'] ?? null;
        if (!\is_array($voided) || !\is_string($voided['purchaseToken'] ?? null) || '' === $voided['purchaseToken']) {
            return null;
        }

        return new InAppTransaction(store: $this->getSlug(), productId: '', transactionId: self::transactionId($voided['purchaseToken']), event: PaymentEvent::Refunded, purchaseToken: $voided['purchaseToken']);
    }

    public function verifySubscription(array $proof): SubscriptionState
    {
        $token = $proof['purchaseToken'] ?? null;
        if (!\is_string($token) || '' === $token) {
            throw new InvalidNotificationException('No purchase token to look up');
        }

        return $this->subscriptionState($token);
    }

    public function acknowledgeSubscription(SubscriptionState $state): void
    {
        $token = $state->metadata['purchase_token'] ?? '';
        if ('1' === ($state->metadata['acknowledged'] ?? '1') || '' === $token) {
            return;
        }

        try {
            $this->call('POST', 'purchases/subscriptions/' . rawurlencode($state->metadata['product'] ?? '') . '/tokens/' . rawurlencode($token) . ':acknowledge')->getContent();
        } catch (HttpClientException $e) {
            throw $this->unreachable($e);
        }
    }

    // A notification only says a subscription changed: what it now is gets read back from Google
    public function readSubscriptionNotification(Request $request): ?SubscriptionState
    {
        $token = $this->notification($request)['subscriptionNotification']['purchaseToken'] ?? null;

        return \is_string($token) && '' !== $token ? $this->subscriptionState($token) : null;
    }

    // A subscription of its own per period, its one base plan named after the period, priced in France and converted by Google for every other region, then activated
    public function publishSubscription(StoreSubscriptionProduct $product): void
    {
        $euros = self::money($product->price);
        // Google converts from a price before tax and gives each region's price tax included
        $converted = $this->call('POST', 'pricing:convertRegionPrices', ['json' => ['price' => self::money((int) round($product->price / (1 + $product->vatRate / 100)))]])->toArray();
        $regions = [];
        foreach ($converted['convertedRegionPrices'] ?? [] as $code => $region) {
            $regions[] = ['regionCode' => $code, 'newSubscriberAvailability' => true, 'price' => 'FR' === $code ? $euros : $region['price']];
        }

        $listings = [];
        foreach ($product->names as $locale => $name) {
            if (isset(InAppProduct::STORE_LOCALES[$locale])) {
                $listings[] = ['languageCode' => InAppProduct::STORE_LOCALES[$locale], 'title' => mb_substr($name, 0, 55), 'description' => mb_substr($product->descriptions[$locale] ?? $name, 0, 200)];
            }
        }

        $basePlan = $product->interval->value;
        $written = $this->call('PATCH', 'subscriptions/' . $product->productId, [
            'query' => ['allowMissing' => 'true', 'updateMask' => 'listings,basePlans', 'regionsVersion.version' => $converted['regionVersion']['version'] ?? ''],
            'json' => [
                'packageName' => $this->config('google-play-package-name'),
                'productId' => $product->productId,
                'listings' => $listings,
                'basePlans' => [[
                    'basePlanId' => $basePlan,
                    'autoRenewingBasePlanType' => ['billingPeriodDuration' => self::PERIODS[$basePlan], 'legacyCompatible' => true],
                    'regionalConfigs' => $regions,
                    'otherRegionsConfig' => ($converted['convertedOtherRegionsPrice'] ?? []) + ['newSubscriberAvailability' => true],
                ]],
            ],
        ])->toArray();

        if ('ACTIVE' !== ($written['basePlans'][0]['state'] ?? null)) {
            $this->call('POST', 'subscriptions/' . $product->productId . '/basePlans/' . $basePlan . ':activate')->toArray();
        }
    }

    public function manageUrl(string $productId): string
    {
        return 'https://play.google.com/store/account/subscriptions?' . http_build_query(['sku' => $productId, 'package' => $this->config('google-play-package-name')]);
    }

    public function canPublish(): bool
    {
        return $this->isConfigured();
    }

    // Created or updated in one call, allowMissing doing the creation and Google converting the French price for the other countries
    public function publishProduct(InAppProduct $product): void
    {
        $listings = [];
        foreach ($product->names as $locale => $name) {
            if (isset(InAppProduct::STORE_LOCALES[$locale])) {
                $listings[InAppProduct::STORE_LOCALES[$locale]] = ['title' => mb_substr($name, 0, 55), 'description' => mb_substr($product->descriptions[$locale] ?? $name, 0, 200)];
            }
        }

        $this->call('PUT', 'inappproducts/' . $product->productId, [
            'query' => ['allowMissing' => 'true', 'autoConvertMissingPrices' => 'true'],
            'json' => [
                'packageName' => $this->config('google-play-package-name'),
                'sku' => $product->productId,
                'status' => 'active',
                'purchaseType' => 'managedUser',
                'defaultLanguage' => InAppProduct::STORE_LOCALES['fr'],
                'defaultPrice' => ['priceMicros' => (string) ($product->price * 10000), 'currency' => 'EUR'],
                'listings' => $listings,
            ],
        ])->toArray();
    }

    // An amount in cents of euros as Google writes money
    /** @return array{currencyCode: string, units: string, nanos: int} */
    private static function money(int $cents): array
    {
        return ['currencyCode' => 'EUR', 'units' => (string) intdiv($cents, 100), 'nanos' => ($cents % 100) * 10000000];
    }

    // A Pub/Sub push of Google Play, its token and its app checked
    /** @return array<string, mixed> */
    private function notification(Request $request): array
    {
        $expected = $this->config('google-play-notification-token');
        if ('' === $expected || !hash_equals($expected, (string) $request->query->get('token'))) {
            throw new InvalidNotificationException('The notification does not carry the expected token');
        }

        $data = json_decode(base64_decode((string) (json_decode($request->getContent(), true)['message']['data'] ?? ''), true) ?: '', true);
        if (!\is_array($data) || ($data['packageName'] ?? null) !== $this->config('google-play-package-name')) {
            throw new InvalidNotificationException('The notification is not one of this app');
        }

        return $data;
    }

    // A subscription as Google holds it now, keyed by its purchase token, which stays the same across renewals; a token replacing another (a resubscription, a switch of period, one bought again from Google Play) names the one it replaced
    private function subscriptionState(string $token): SubscriptionState
    {
        try {
            $response = $this->call('GET', 'purchases/subscriptionsv2/tokens/' . rawurlencode($token));
            if (\in_array($response->getStatusCode(), [400, 404, 410], true)) {
                throw new InvalidNotificationException('Google knows no such subscription');
            }
            $subscription = $response->toArray();
        } catch (HttpClientException $e) {
            throw $this->unreachable($e);
        }
        $item = $subscription['lineItems'][0] ?? [];
        $expiry = \is_string($item['expiryTime'] ?? null) ? strtotime($item['expiryTime']) : false;
        // Bought again from Google Play once expired, outside the app: no account token of its own, the expired one's naming its buyer
        $outOfApp = $subscription['outOfAppPurchaseContext'] ?? [];
        $linked = $subscription['linkedPurchaseToken'] ?? $outOfApp['expiredPurchaseToken'] ?? null;
        $accountToken = (string) ($subscription['externalAccountIdentifiers']['obfuscatedExternalAccountId'] ?? $outOfApp['expiredExternalAccountIdentifiers']['obfuscatedExternalAccountId'] ?? '');

        return new SubscriptionState(
            gateway: $this->getSlug(),
            subscriptionId: self::transactionId($token),
            customerId: $accountToken,
            status: self::STATES[$subscription['subscriptionState'] ?? ''] ?? 'incomplete',
            periodEnd: false === $expiry ? null : $expiry,
            cancelAtPeriodEnd: true !== ($item['autoRenewingPlan']['autoRenewEnabled'] ?? false),
            metadata: [
                'product' => (string) ($item['productId'] ?? ''),
                'account_token' => $accountToken,
                'environment' => isset($subscription['testPurchase']) ? 'sandbox' : 'production',
                'purchase_token' => $token,
                'acknowledged' => 'ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED' === ($subscription['acknowledgementState'] ?? null) ? '1' : '0',
                'replaces' => \is_string($linked) && '' !== $linked ? self::transactionId($linked) : '',
            ],
        );
    }

    // The purchase token is what both a purchase and its voided notification always carry - an order id may be missing from either - hashed to fit the column
    private static function transactionId(string $purchaseToken): string
    {
        return 'token.' . sha1($purchaseToken);
    }

    // A service account not invited yet, a key revoked or Google down is the store being unavailable, not the purchase being false
    private function unreachable(HttpClientException $e): PaymentUnavailableException
    {
        return new PaymentUnavailableException('Google Play cannot be reached: ' . $e->getMessage(), previous: $e);
    }

    // A call to the Android Publisher API of the app, under the service account's access token
    /** @param array<string, mixed> $options */
    private function call(string $method, string $path, array $options = []): ResponseInterface
    {
        $options['headers'] = ['Authorization' => 'Bearer ' . $this->accessToken()];

        return $this->httpClient->request($method, self::API . rawurlencode($this->config('google-play-package-name')) . '/' . $path, $options);
    }

    // The service account's assertion traded for an access token, kept for the rest of the request
    private function accessToken(): string
    {
        if (null !== $this->accessToken) {
            return $this->accessToken;
        }

        $account = $this->serviceAccount() ?? throw new \RuntimeException('No Google Play service account is set');
        $assertion = Jwt::sign([], [
            'iss' => $account['client_email'],
            'scope' => 'https://www.googleapis.com/auth/androidpublisher',
            'aud' => $account['token_uri'],
            'iat' => time(),
            'exp' => time() + 3600,
        ], $account['private_key']);

        return $this->accessToken = $this->httpClient->request('POST', $account['token_uri'], [
            'body' => ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $assertion],
        ])->toArray()['access_token'];
    }

    // The JSON key file Google hands out for the service account, pasted whole into the setting
    /** @return array{client_email: string, private_key: string, token_uri: string}|null */
    private function serviceAccount(): ?array
    {
        $account = json_decode($this->config('google-play-service-account'), true);
        if (!\is_array($account) || !\is_string($account['client_email'] ?? null) || !\is_string($account['private_key'] ?? null)) {
            return null;
        }

        return ['client_email' => $account['client_email'], 'private_key' => $account['private_key'], 'token_uri' => \is_string($account['token_uri'] ?? null) ? $account['token_uri'] : 'https://oauth2.googleapis.com/token'];
    }
}
