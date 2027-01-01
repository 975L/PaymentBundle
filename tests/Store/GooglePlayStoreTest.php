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
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;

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

    // Google sells a consumable again only once told it was used up, whether or not the purchase was acknowledged
    public function testAPurchaseIsConsumed(): void
    {
        $this->store([])->consume(new InAppTransaction('google', 'pack.a', 'GPA.1', purchaseToken: 'tok'));

        $this->assertStringEndsWith('/purchases/products/pack.a/tokens/tok:consume', $this->calls[1]['url']);
    }

    // Read from Google as consumed, it is not told again
    public function testAConsumedPurchaseIsLeftAlone(): void
    {
        $store = $this->store(['purchaseState' => 0, 'consumptionState' => 1]);
        $transaction = $store->verifyPurchase(['productId' => 'pack.a', 'purchaseToken' => 'tok']);
        $this->assertTrue($transaction?->consumed);

        $asked = \count($this->calls);
        $store->consume($transaction);
        $this->assertCount($asked, $this->calls);
    }

    public function testAFailedConsumptionMakesTheStoreUnavailable(): void
    {
        $this->expectException(PaymentUnavailableException::class);

        $this->store(['error' => 'unavailable'], 503)->consume(new InAppTransaction('google', 'pack.a', 'token.x', purchaseToken: 'tok'));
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

    // Google's own code of each language, which Apple shortens for some, a language the stores do not know being left out
    public function testAProductIsListedUnderGooglesLanguageCodes(): void
    {
        $this->catalog(null, ['purchaseOptions' => [['purchaseOptionId' => 'buy', 'state' => 'DRAFT']]])->publishProduct(new InAppProduct('back.a', 900, ['it' => 'Retro A', 'no' => 'Bakside A', 'bg' => 'Гръб A', 'is' => 'Bak A', 'ja' => 'A']));

        $this->assertSame(['it-IT', 'no-NO', 'bg', 'is-IS'], array_column($this->calls[3]['body']['listings'], 'languageCode'));
    }

    // A product Google does not have is created with one option to buy it, the French price exact and Google converting the others from a price before its own VAT, then activated
    public function testANewProductIsWrittenPricedAndActivated(): void
    {
        $this->catalog(null, ['purchaseOptions' => [['purchaseOptionId' => 'buy', 'state' => 'DRAFT']]])->publishProduct(new InAppProduct('back.a', 900, ['fr' => 'Dos A', 'en' => 'Back A'], ['fr' => 'Le dos']));

        $this->assertSame(['GET oneTimeProducts/back.a', 'POST pricing:convertRegionPrices', 'PATCH onetimeproducts/back.a', 'POST oneTimeProducts/back.a/purchaseOptions:batchUpdateStates'], $this->catalogCalls());
        $this->assertSame(['currencyCode' => 'EUR', 'units' => '7', 'nanos' => 500000000], $this->calls[2]['body']['price']);
        $this->assertStringContainsString('?allowMissing=true&updateMask=listings%2CpurchaseOptions&regionsVersion.version=2026/01', $this->calls[3]['url']);
        $this->assertSame([['languageCode' => 'fr-FR', 'title' => 'Dos A', 'description' => 'Le dos'], ['languageCode' => 'en-US', 'title' => 'Back A', 'description' => 'Back A']], $this->calls[3]['body']['listings']);
        $option = $this->calls[3]['body']['purchaseOptions'][0];
        $this->assertSame(['buy', ['legacyCompatible' => true]], [$option['purchaseOptionId'], $option['buyOption']]);
        $this->assertSame([
            ['regionCode' => 'FR', 'price' => ['currencyCode' => 'EUR', 'units' => '9', 'nanos' => 0], 'availability' => 'AVAILABLE'],
            ['regionCode' => 'US', 'price' => ['currencyCode' => 'USD', 'units' => '9', 'nanos' => 990000000], 'availability' => 'AVAILABLE'],
        ], $option['regionalPricingAndAvailabilityConfigs']);
        $this->assertSame(['usdPrice', 'eurPrice', 'availability'], array_keys($option['newRegionsConfig']));
        $this->assertSame('buy', $this->calls[4]['body']['requests'][0]['activatePurchaseOptionRequest']['purchaseOptionId']);
    }

    // Run every day: a product Google already sells so is left alone, the zero part of its price left out by Google, its other regions never compared
    public function testAnUnchangedProductIsNotWritten(): void
    {
        $this->catalog(self::heldProduct())->publishProduct(new InAppProduct('back.a', 900, ['fr' => 'Dos A']));

        $this->assertSame(['GET oneTimeProducts/back.a'], $this->catalogCalls());
    }

    // A new price, a new name, an option left inactive by a run cut short: each is written, under the option id Google already holds
    public function testAChangedProductIsWrittenUnderItsOption(): void
    {
        $inactive = self::heldProduct();
        $inactive['purchaseOptions'][0]['state'] = 'DRAFT';
        foreach ([[self::heldProduct(), 950, 'Dos A'], [self::heldProduct(), 900, 'Dos B'], [$inactive, 900, 'Dos A']] as [$held, $price, $name]) {
            $this->calls = [];
            $this->catalog($held, ['purchaseOptions' => [['purchaseOptionId' => 'legacy-base', 'state' => 'ACTIVE']]])->publishProduct(new InAppProduct('back.a', $price, ['fr' => $name]));

            $this->assertSame(['GET oneTimeProducts/back.a', 'POST pricing:convertRegionPrices', 'PATCH onetimeproducts/back.a'], $this->catalogCalls());
            $this->assertSame('legacy-base', $this->calls[3]['body']['purchaseOptions'][0]['purchaseOptionId']);
        }
    }

    // Google down is an error, never a product it does not have
    public function testAnUnreachableGoogleIsNoMissingProduct(): void
    {
        $this->expectException(HttpExceptionInterface::class);

        $this->store([], 500)->publishProduct(new InAppProduct('back.a', 900, ['fr' => 'Dos A']));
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
        $this->catalog(null, ['basePlans' => [['basePlanId' => 'month', 'state' => 'DRAFT']]])->publishSubscription(self::subscription(900));

        $this->assertSame(['GET subscriptions/sub.item_1.month', 'POST pricing:convertRegionPrices', 'PATCH subscriptions/sub.item_1.month', 'POST subscriptions/sub.item_1.month/basePlans/month:activate'], $this->catalogCalls());
        $this->assertSame(['currencyCode' => 'EUR', 'units' => '7', 'nanos' => 500000000], $this->calls[2]['body']['price']);
        $this->assertStringContainsString('?allowMissing=true&updateMask=listings%2CbasePlans&regionsVersion.version=2026/01', $this->calls[3]['url']);
        $plan = $this->calls[3]['body']['basePlans'][0];
        $this->assertSame(['month', 'P1M'], [$plan['basePlanId'], $plan['autoRenewingBasePlanType']['billingPeriodDuration']]);
        $this->assertSame([['FR', ['currencyCode' => 'EUR', 'units' => '9', 'nanos' => 0], true], ['US', ['currencyCode' => 'USD', 'units' => '9', 'nanos' => 990000000], true]], array_map(static fn (array $region): array => [$region['regionCode'], $region['price'], $region['newSubscriberAvailability']], $plan['regionalConfigs']));
    }

    // A subscription unchanged is left alone every day, a new price written
    public function testOnlyAChangedSubscriptionIsWritten(): void
    {
        $held = [
            'listings' => [['languageCode' => 'fr-FR', 'title' => 'Item', 'description' => 'Item']],
            'basePlans' => [['basePlanId' => 'month', 'state' => 'ACTIVE', 'regionalConfigs' => [['regionCode' => 'FR', 'price' => ['currencyCode' => 'EUR', 'units' => '9']]]]],
        ];
        $this->catalog($held)->publishSubscription(self::subscription(900));
        $this->assertSame(['GET subscriptions/sub.item_1.month'], $this->catalogCalls());

        $this->calls = [];
        $this->catalog($held, $held)->publishSubscription(self::subscription(990));
        $this->assertSame(['GET subscriptions/sub.item_1.month', 'POST pricing:convertRegionPrices', 'PATCH subscriptions/sub.item_1.month'], $this->catalogCalls());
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

    private static function subscription(int $price): StoreSubscriptionProduct
    {
        return new StoreSubscriptionProduct('sub.item_1.month', 'item-1', SubscriptionInterval::Month, $price, ['fr' => 'Item'], vatRate: 20.0);
    }

    // A product on sale at 9,00 €, as Google answers it
    /** @return array<string, mixed> */
    private static function heldProduct(): array
    {
        return [
            'listings' => [['languageCode' => 'fr-FR', 'title' => 'Dos A', 'description' => 'Dos A']],
            'purchaseOptions' => [['purchaseOptionId' => 'legacy-base', 'state' => 'ACTIVE', 'buyOption' => ['legacyCompatible' => true], 'regionalPricingAndAvailabilityConfigs' => [
                ['regionCode' => 'US', 'price' => ['currencyCode' => 'USD', 'units' => '8', 'nanos' => 490000000]],
                ['regionCode' => 'FR', 'price' => ['currencyCode' => 'EUR', 'units' => '9']],
            ]]],
        ];
    }

    // The store over a catalogue holding $held, null for nothing, and answering $written to a write
    /**
     * @param array<string, mixed>|null $held
     * @param array<string, mixed>      $written
     */
    private function catalog(?array $held, array $written = []): GooglePlayStore
    {
        $converted = [
            'convertedRegionPrices' => ['FR' => ['regionCode' => 'FR', 'price' => ['currencyCode' => 'EUR', 'units' => '8', 'nanos' => 990000000]], 'US' => ['regionCode' => 'US', 'price' => ['currencyCode' => 'USD', 'units' => '9', 'nanos' => 990000000]]],
            'convertedOtherRegionsPrice' => ['usdPrice' => ['currencyCode' => 'USD', 'units' => '9'], 'eurPrice' => ['currencyCode' => 'EUR', 'units' => '9']],
            'regionVersion' => ['version' => '2026/01'],
        ];

        return $this->answering(static fn (string $method, string $url): MockResponse => match (true) {
            'GET' === $method => new MockResponse((string) json_encode($held ?? []), ['http_code' => null === $held ? 404 : 200]),
            str_ends_with($url, 'convertRegionPrices') => new MockResponse((string) json_encode($converted)),
            default => new MockResponse((string) json_encode($written)),
        });
    }

    // The calls made to the API after the access token, by method and path inside the app
    /** @return list<string> */
    private function catalogCalls(): array
    {
        return array_map(static fn (array $call): string => $call['method'] . ' ' . explode('?', explode('/com.example.app/', $call['url'])[1])[0], \array_slice($this->calls, 1));
    }

    /** @param array<string, mixed> $answer what the API answers after the access token */
    private function store(array $answer, int $status = 200): GooglePlayStore
    {
        return $this->answering(static fn (): MockResponse => new MockResponse((string) json_encode($answer), ['http_code' => $status]));
    }

    /** @param \Closure(string, string): MockResponse $answer what the API answers a method and a url, after the access token */
    private function answering(\Closure $answer): GooglePlayStore
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($answer) {
            $this->calls[] = ['method' => $method, 'url' => $url, 'body' => json_decode($options['body'] ?? 'null', true)];

            return str_contains($url, 'oauth2') ? new MockResponse('{"access_token":"at"}') : $answer($method, $url);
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
