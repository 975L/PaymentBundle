<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Store;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Contract\InAppProduct;
use c975L\PaymentBundle\Contract\InAppTransaction;
use c975L\PaymentBundle\Contract\StoreSubscriptionProduct;
use c975L\PaymentBundle\Contract\SubscriptionState;
use c975L\PaymentBundle\Enum\PaymentEvent;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Exception\InvalidNotificationException;
use c975L\PaymentBundle\Exception\PaymentUnavailableException;
use c975L\PaymentBundle\Store\GooglePlayStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;

// What the site takes as Google Play's word, and what it writes there
class GooglePlayStoreTest extends TestCase
{
    /** @var list<array{method: string, url: string, body: mixed}> */
    private array $calls = [];

    // One RSA key for the whole class, generating one taking a good part of a second
    private static string $pem = '';

    // Recorded under its purchase token, the one key a purchase and its voided notification always both carry
    public function testAPurchaseIsReadFromTheAndroidPublisherApi(): void
    {
        $transaction = $this->store(['purchaseState' => 0, 'orderId' => 'GPA.1', 'obfuscatedExternalAccountId' => 'uuid-1', 'purchaseType' => 0, 'acknowledgementState' => 0])
            ->verifyPurchase(['productId' => 'back.a', 'purchaseToken' => 'tok']);

        $this->assertSame('https://androidpublisher.googleapis.com/androidpublisher/v3/applications/com.example.app/purchases/products/back.a/tokens/tok', $this->calls[1]['url']);
        $this->assertSame(['token.' . sha1('tok'), 'uuid-1', 'sandbox', 'tok', false], [$transaction->transactionId, $transaction->accountToken, $transaction->environment, $transaction->purchaseToken, $transaction->acknowledged]);
    }

    // Pending - paid in cash at a shop, say - or cancelled: nothing to deliver yet
    public function testAPurchaseNotCompletedGivesNothing(): void
    {
        $this->assertNull($this->store(['purchaseState' => 2])->verifyPurchase(['productId' => 'back.a', 'purchaseToken' => 'tok']));
    }

    public function testAnUnknownTokenIsRefused(): void
    {
        $this->expectException(InvalidNotificationException::class);

        $this->store(['error' => 'not found'], 404)->verifyPurchase(['productId' => 'back.a', 'purchaseToken' => 'tok']);
    }

    // Google refunds a purchase left unacknowledged for three days
    public function testAnUnacknowledgedPurchaseIsAcknowledged(): void
    {
        $this->store([])->acknowledge(new InAppTransaction('google', 'back.a', 'GPA.1', purchaseToken: 'tok', acknowledged: false));

        $this->assertStringEndsWith('/purchases/products/back.a/tokens/tok:acknowledge', $this->calls[1]['url']);
    }

    public function testAVoidedPurchaseNotificationIsARefund(): void
    {
        $transaction = $this->store([])->readNotification($this->notification(['packageName' => 'com.example.app', 'voidedPurchaseNotification' => ['purchaseToken' => 'tok', 'orderId' => 'GPA.1']]));

        $this->assertSame(PaymentEvent::Refunded, $transaction?->event);
        $this->assertSame('token.' . sha1('tok'), $transaction->transactionId);
    }

    // A service account not invited yet on the app: Google is unavailable, the purchase is not false
    public function testARefusedServiceAccountMakesTheStoreUnavailable(): void
    {
        $this->expectException(PaymentUnavailableException::class);

        $this->store(['error' => 'forbidden'], 403)->verifyPurchase(['productId' => 'back.a', 'purchaseToken' => 'tok']);
    }

    public function testAFailedAcknowledgementMakesTheStoreUnavailable(): void
    {
        $this->expectException(PaymentUnavailableException::class);

        $this->store(['error' => 'unavailable'], 503)->acknowledge(new InAppTransaction('google', 'back.a', 'token.x', purchaseToken: 'tok', acknowledged: false));
    }

    // The push url is public and Pub/Sub signs nothing the site checks: the token in the url is what tells Google from anybody
    public function testANotificationWithoutTheTokenIsRefused(): void
    {
        $this->expectException(InvalidNotificationException::class);

        $this->store([])->readNotification($this->notification(['packageName' => 'com.example.app'], 'wrong'));
    }

    public function testATestNotificationAsksNothing(): void
    {
        $this->assertNull($this->store([])->readNotification($this->notification(['packageName' => 'com.example.app', 'testNotification' => ['version' => '1.0']])));
    }

    // One upsert call: allowMissing creates, the French price in micros, Google converting the rest
    public function testAProductIsWrittenInOneCall(): void
    {
        $this->store([])->publishProduct(new InAppProduct('back.a', 200, ['fr' => 'Dos A', 'en' => 'Back A']));

        $this->assertSame('PUT', $this->calls[1]['method']);
        $this->assertStringContainsString('/inappproducts/back.a?allowMissing=true&autoConvertMissingPrices=true', $this->calls[1]['url']);
        $this->assertSame(['priceMicros' => '2000000', 'currency' => 'EUR'], $this->calls[1]['body']['defaultPrice']);
        $this->assertSame(['fr-FR', 'en-US'], array_keys($this->calls[1]['body']['listings']));
    }

    // A subscription is read from the subscriptions API under its purchase token, kept as the key across renewals, a stopped renewal staying active to the end of the period
    public function testASubscriptionIsReadFromTheSubscriptionsApi(): void
    {
        $state = $this->store([
            'subscriptionState' => 'SUBSCRIPTION_STATE_CANCELED',
            'lineItems' => [['productId' => 'sub.item_1.month', 'expiryTime' => '2027-01-04T10:00:00Z', 'autoRenewingPlan' => ['autoRenewEnabled' => false]]],
            'externalAccountIdentifiers' => ['obfuscatedExternalAccountId' => 'uuid-1'],
            'acknowledgementState' => 'ACKNOWLEDGEMENT_STATE_PENDING',
            'linkedPurchaseToken' => 'old',
        ])->verifySubscription(['productId' => 'sub.item_1.month', 'purchaseToken' => 'tok']);

        $this->assertStringEndsWith('/purchases/subscriptionsv2/tokens/tok', $this->calls[1]['url']);
        $this->assertSame(['google', 'token.' . sha1('tok'), 'active', strtotime('2027-01-04T10:00:00Z'), true], [$state->gateway, $state->subscriptionId, $state->status, $state->periodEnd, $state->cancelAtPeriodEnd]);
        $this->assertSame(['product' => 'sub.item_1.month', 'account_token' => 'uuid-1', 'environment' => 'production', 'purchase_token' => 'tok', 'acknowledged' => '0', 'replaces' => 'token.' . sha1('old')], $state->metadata);
    }

    // Bought again from Google Play once expired: no account token of its own, the expired subscription's naming its buyer and the token it replaces
    public function testASubscriptionBoughtAgainInTheStoreNamesTheExpiredOne(): void
    {
        $state = $this->store([
            'subscriptionState' => 'SUBSCRIPTION_STATE_ACTIVE',
            'lineItems' => [['productId' => 'sub.item_1.month']],
            'outOfAppPurchaseContext' => ['expiredExternalAccountIdentifiers' => ['obfuscatedExternalAccountId' => 'uuid-1'], 'expiredPurchaseToken' => 'old'],
        ])->verifySubscription(['purchaseToken' => 'tok']);

        $this->assertSame(['uuid-1', 'uuid-1', 'token.' . sha1('old')], [$state->customerId, $state->metadata['account_token'], $state->metadata['replaces']]);
    }

    // Google's states read as the site's own: a grace period keeps access, an account hold does not, an expiry ends it
    public function testSubscriptionStatesAreReadAsTheSitesOwn(): void
    {
        foreach (['SUBSCRIPTION_STATE_IN_GRACE_PERIOD' => 'past_due', 'SUBSCRIPTION_STATE_ON_HOLD' => 'unpaid', 'SUBSCRIPTION_STATE_EXPIRED' => 'canceled', 'SUBSCRIPTION_STATE_PENDING' => 'incomplete'] as $google => $site) {
            $this->assertSame($site, $this->store(['subscriptionState' => $google, 'testPurchase' => []])->verifySubscription(['purchaseToken' => 'tok'])->status);
        }
    }

    // Google refunds a subscription left unacknowledged for three days; one already acknowledged is left alone
    public function testAnUnacknowledgedSubscriptionIsAcknowledged(): void
    {
        $store = $this->store([]);
        $store->acknowledgeSubscription(new SubscriptionState('google', 'token.1', 'uuid-1', 'active', null, false, ['product' => 'sub.item_1.month', 'purchase_token' => 'tok', 'acknowledged' => '1']));
        $store->acknowledgeSubscription(new SubscriptionState('google', 'token.1', 'uuid-1', 'active', null, false, ['product' => 'sub.item_1.month', 'purchase_token' => 'tok', 'acknowledged' => '0']));

        $this->assertCount(2, $this->calls);
        $this->assertStringEndsWith('/purchases/subscriptions/sub.item_1.month/tokens/tok:acknowledge', $this->calls[1]['url']);
    }

    // A subscription notification is read back from Google; a voided purchase is not a subscription's
    public function testASubscriptionNotificationReadsTheSubscriptionBack(): void
    {
        $state = $this->store(['subscriptionState' => 'SUBSCRIPTION_STATE_EXPIRED', 'lineItems' => [['productId' => 'sub.item_1.year']]])
            ->readSubscriptionNotification($this->notification(['packageName' => 'com.example.app', 'subscriptionNotification' => ['notificationType' => 13, 'purchaseToken' => 'tok']]));

        $this->assertSame(['token.' . sha1('tok'), 'canceled'], [$state?->subscriptionId, $state?->status]);
        $this->assertNull($this->store([])->readSubscriptionNotification($this->notification(['packageName' => 'com.example.app', 'voidedPurchaseNotification' => ['purchaseToken' => 'tok']])));
    }

    // One subscription per period, its base plan priced in France exactly and converted by Google elsewhere, then activated
    public function testASubscriptionIsWrittenPricedAndActivated(): void
    {
        $this->store([
            'convertedRegionPrices' => ['FR' => ['regionCode' => 'FR', 'price' => ['currencyCode' => 'EUR', 'units' => '8', 'nanos' => 990000000]], 'US' => ['regionCode' => 'US', 'price' => ['currencyCode' => 'USD', 'units' => '9', 'nanos' => 990000000]]],
            'convertedOtherRegionsPrice' => ['usdPrice' => ['currencyCode' => 'USD', 'units' => '9'], 'eurPrice' => ['currencyCode' => 'EUR', 'units' => '9']],
            'regionVersion' => ['version' => '2022/02'],
            'basePlans' => [['basePlanId' => 'month', 'state' => 'DRAFT']],
        ])->publishSubscription(new StoreSubscriptionProduct('sub.item_1.month', 'item-1', SubscriptionInterval::Month, 900, ['fr' => 'Item', 'en' => 'Item'], vatRate: 20.0));

        // Google converts from the price before tax
        $this->assertStringEndsWith('/pricing:convertRegionPrices', $this->calls[1]['url']);
        $this->assertSame(['currencyCode' => 'EUR', 'units' => '7', 'nanos' => 500000000], $this->calls[1]['body']['price']);
        $this->assertSame('PATCH', $this->calls[2]['method']);
        $this->assertStringContainsString('/subscriptions/sub.item_1.month?allowMissing=true&updateMask=listings%2CbasePlans&regionsVersion.version=2022/02', $this->calls[2]['url']);
        $plan = $this->calls[2]['body']['basePlans'][0];
        $this->assertSame(['month', 'P1M'], [$plan['basePlanId'], $plan['autoRenewingBasePlanType']['billingPeriodDuration']]);
        $this->assertSame([['FR', ['currencyCode' => 'EUR', 'units' => '9', 'nanos' => 0]], ['US', ['currencyCode' => 'USD', 'units' => '9', 'nanos' => 990000000]]], array_map(static fn (array $region): array => [$region['regionCode'], $region['price']], $plan['regionalConfigs']));
        $this->assertStringEndsWith('/subscriptions/sub.item_1.month/basePlans/month:activate', $this->calls[3]['url']);
    }

    // The member stops it on Google Play, on the page of the app's subscription
    public function testTheManagePageNamesTheSubscriptionAndTheApp(): void
    {
        $this->assertSame('https://play.google.com/store/account/subscriptions?sku=sub.item_1.month&package=com.example.app', $this->store([])->manageUrl('sub.item_1.month'));
    }

    /** @param array<string, mixed> $data */
    private function notification(array $data, string $token = 'secret'): Request
    {
        return Request::create('/payment/store/google?token=' . $token, 'POST', content: (string) json_encode(['message' => ['data' => base64_encode((string) json_encode($data))]]));
    }

    /** @param array<string, mixed> $answer what the API answers after the access token */
    private function store(array $answer, int $status = 200): GooglePlayStore
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($answer, $status) {
            $this->calls[] = ['method' => $method, 'url' => $url, 'body' => json_decode($options['body'] ?? 'null', true)];

            return str_contains($url, 'oauth2') ? new MockResponse('{"access_token":"at"}') : new MockResponse((string) json_encode($answer), ['http_code' => $status]);
        });
        if ('' === self::$pem) {
            openssl_pkey_export(openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]), self::$pem);
        }
        $values = [
            'google-play-package-name' => 'com.example.app',
            'google-play-service-account' => json_encode(['client_email' => 'play@example.iam.gserviceaccount.com', 'private_key' => self::$pem, 'token_uri' => 'https://oauth2.googleapis.com/token']),
            'google-play-notification-token' => 'secret',
        ];
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturnCallback(static fn (string $slug) => $values[$slug] ?? null);

        return new GooglePlayStore($configService, $client);
    }
}
