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
use c975L\PaymentBundle\Contract\StoreSubscriptionGroup;
use c975L\PaymentBundle\Contract\StoreSubscriptionProduct;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Exception\StoreReviewPendingException;
use c975L\PaymentBundle\Store\AppleCatalogWriter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;

// What App Store Connect is asked to write for one product
class AppleCatalogWriterTest extends TestCase
{
    // The answers bringing an existing product priced at 1,00 € up to date, before its screenshot
    private const array KNOWN_PRODUCT = [
        'GET /v1/apps/123/inAppPurchasesV2' => ['data' => [['id' => 'iap1']]],
        'GET /v2/inAppPurchases/iap1/inAppPurchaseLocalizations' => ['data' => []],
        'POST /v1/inAppPurchaseLocalizations' => ['data' => []],
        'GET /v2/inAppPurchases/iap1' => ['data' => ['id' => 'iap1']],
        'GET /v2/inAppPurchases/iap1/pricePoints' => ['data' => [['id' => 'pp100', 'attributes' => ['customerPrice' => '1.00']]]],
        'POST /v1/inAppPurchasePriceSchedules' => ['data' => []],
    ];

    /** @var list<array{method: string, path: string, body: mixed}> */
    private array $calls = [];

    // A product Apple does not have yet is created, sold everywhere, named in each language and priced on the French price point matching the asked price
    public function testANewProductIsCreatedNamedAndPriced(): void
    {
        $this->writer([
            'GET /v1/apps/123/inAppPurchasesV2' => ['data' => []],
            'POST /v2/inAppPurchases' => ['data' => ['id' => 'iap1']],
            'GET /v1/territories' => ['data' => [['id' => 'FRA'], ['id' => 'USA']]],
            'POST /v1/inAppPurchaseAvailabilities' => ['data' => []],
            'GET /v2/inAppPurchases/iap1/inAppPurchaseLocalizations' => ['data' => [['id' => 'loc-fr', 'attributes' => ['locale' => 'fr-FR']]]],
            'PATCH /v1/inAppPurchaseLocalizations/loc-fr' => ['data' => []],
            'POST /v1/inAppPurchaseLocalizations' => ['data' => []],
            'GET /v2/inAppPurchases/iap1' => ['data' => ['id' => 'iap1']],
            'GET /v2/inAppPurchases/iap1/pricePoints' => ['data' => [['id' => 'pp099', 'attributes' => ['customerPrice' => '0.99']], ['id' => 'pp100', 'attributes' => ['customerPrice' => '1.00']]]],
            'POST /v1/inAppPurchasePriceSchedules' => ['data' => []],
        ])->write(new InAppProduct('back.chateau_hurlton_orage', 100, ['fr' => 'Hurlton sous l\'orage, le dos animé', 'en' => 'Hurlton under the storm']));

        $byCall = array_column(array_map(static fn (array $call): array => [$call['method'] . ' ' . $call['path'], $call['body']], $this->calls), 1, 0);
        $this->assertSame('NON_CONSUMABLE', $byCall['POST /v2/inAppPurchases']['data']['attributes']['inAppPurchaseType']);
        $this->assertSame([['type' => 'territories', 'id' => 'FRA'], ['type' => 'territories', 'id' => 'USA']], $byCall['POST /v1/inAppPurchaseAvailabilities']['data']['relationships']['availableTerritories']['data']);
        $this->assertSame('Hurlton sous l\'orage, le dos a', $byCall['PATCH /v1/inAppPurchaseLocalizations/loc-fr']['data']['attributes']['name']);
        $this->assertSame('en-US', $byCall['POST /v1/inAppPurchaseLocalizations']['data']['attributes']['locale']);
        $this->assertSame('pp100', $byCall['POST /v1/inAppPurchasePriceSchedules']['included'][0]['relationships']['inAppPurchasePricePoint']['data']['id']);
    }

    // Apple's own code of each language, which Google writes longer for some, a language the stores do not know being left out
    public function testAProductIsNamedUnderApplesLanguageCodes(): void
    {
        $this->writer(self::KNOWN_PRODUCT)->write(new InAppProduct('back.a', 100, ['it' => 'Retro A', 'pt' => 'Verso A', 'no' => 'Bakside A', 'ja' => 'A']));

        $this->assertSame(['it', 'pt-PT', 'no'], array_map(static fn (array $body): string => $body['data']['attributes']['locale'], $this->body('POST', '/v1/inAppPurchaseLocalizations')));
    }

    // A language the site speaks and the App Store does not offer is left out rather than sent under a code Apple refuses
    public function testALanguageAppleDoesNotOfferIsLeftOut(): void
    {
        $this->writer(self::KNOWN_PRODUCT)->write(new InAppProduct('back.a', 100, ['bg' => 'Гръб A', 'sl' => 'Hrbet A', 'is' => 'Bak A']));

        $this->assertSame(['sl-SI'], array_map(static fn (array $body): string => $body['data']['attributes']['locale'], $this->body('POST', '/v1/inAppPurchaseLocalizations')));
    }

    // A product bought again and again is created as such, Apple never letting its type change afterwards
    public function testAConsumableProductIsCreatedAsOne(): void
    {
        $this->writer([
            ...self::KNOWN_PRODUCT,
            'GET /v1/apps/123/inAppPurchasesV2' => ['data' => []],
            'POST /v2/inAppPurchases' => ['data' => ['id' => 'iap1']],
            'GET /v1/territories' => ['data' => [['id' => 'FRA']]],
            'POST /v1/inAppPurchaseAvailabilities' => ['data' => []],
        ])->write(new InAppProduct('pack.a', 100, ['fr' => 'A'], consumable: true));

        $created = array_find($this->calls, static fn (array $call): bool => 'POST' === $call['method'] && '/v2/inAppPurchases' === $call['path']);
        $this->assertSame('CONSUMABLE', $created['body']['data']['attributes']['inAppPurchaseType'] ?? null);
    }

    // Declared consumable, or no longer, once Apple holds it: said rather than left to differ, and nothing written
    public function testAProductWhoseTypeChangedIsRefused(): void
    {
        foreach (['NON_CONSUMABLE' => true, 'CONSUMABLE' => false] as $held => $consumable) {
            $this->calls = [];
            try {
                $this->writer(['GET /v1/apps/123/inAppPurchasesV2' => ['data' => [['id' => 'iap1', 'attributes' => ['inAppPurchaseType' => $held]]]]])->write(new InAppProduct('pack.a', 100, ['fr' => 'A'], consumable: $consumable));
                $this->fail('A type Apple never changes was let through');
            } catch (\LogicException $e) {
                $this->assertStringContainsString('another product id', $e->getMessage());
                $this->assertCount(1, $this->calls);
            }
        }
    }

    // A product already there is only brought up to date, never created twice
    public function testAKnownProductIsNotCreatedAgain(): void
    {
        $this->writer(self::KNOWN_PRODUCT)->write(new InAppProduct('back.a', 100, ['fr' => 'A']));

        $this->assertNotContains('POST /v2/inAppPurchases', array_map(static fn (array $call): string => $call['method'] . ' ' . $call['path'], $this->calls));
    }

    // Run every day: a price Apple already sells at is not sent again, a new one is
    public function testOnlyANewPriceIsSent(): void
    {
        $answers = [
            'GET /v2/inAppPurchases/iap1' => ['data' => ['id' => 'iap1', 'relationships' => ['iapPriceSchedule' => ['data' => ['id' => 'iap1']]]]],
            'GET /v1/inAppPurchasePriceSchedules/iap1/manualPrices' => [
                'data' => [
                    ['id' => 'old', 'attributes' => ['endDate' => '2026-01-01'], 'relationships' => ['inAppPurchasePricePoint' => ['data' => ['id' => 'pp200']]]],
                    ['id' => 'now', 'attributes' => ['endDate' => null], 'relationships' => ['inAppPurchasePricePoint' => ['data' => ['id' => 'pp100']]]],
                ],
                'included' => [['id' => 'pp200', 'attributes' => ['customerPrice' => '2.0']], ['id' => 'pp100', 'attributes' => ['customerPrice' => '1.0']]],
            ],
            'GET /v2/inAppPurchases/iap1/pricePoints' => ['data' => [['id' => 'pp200', 'attributes' => ['customerPrice' => '2.00']]]],
        ] + self::KNOWN_PRODUCT;

        $this->writer($answers)->write(new InAppProduct('back.a', 100, ['fr' => 'A']));
        $this->assertSame([], $this->body('POST', '/v1/inAppPurchasePriceSchedules'));

        $this->writer($answers)->write(new InAppProduct('back.a', 200, ['fr' => 'A']));
        $this->assertCount(1, $this->body('POST', '/v1/inAppPurchasePriceSchedules'));
    }

    // Apple refuses any write on a product it reviews: nothing is tried
    public function testAProductInReviewIsLeftAlone(): void
    {
        $this->expectException(StoreReviewPendingException::class);

        $this->writer(['GET /v1/apps/123/inAppPurchasesV2' => ['data' => [['id' => 'iap1', 'attributes' => ['state' => 'WAITING_FOR_REVIEW']]]]])->write(new InAppProduct('back.a', 100, ['fr' => 'A']));
    }

    // Names locked by a prepared submission wait without failing, the price still written, for the product to go on to review
    public function testNamesLockedByAPreparedSubmissionWait(): void
    {
        $this->writer($this->refusedNames([['id' => 'V1']]))->write(new InAppProduct('back.a', 100, ['fr' => 'A']));

        $this->assertCount(1, $this->body('POST', '/v1/inAppPurchasePriceSchedules'));
    }

    // The same refusal without a prepared submission is an error
    public function testNamesRefusedWithoutAPreparedSubmissionAreAnError(): void
    {
        $this->expectException(ClientExceptionInterface::class);

        $this->writer($this->refusedNames([]))->write(new InAppProduct('back.a', 100, ['fr' => 'A']));
    }

    // Any refusal other than a conflict is an error, even with a prepared submission
    public function testNamesRefusedForAnotherReasonAreAnError(): void
    {
        $this->expectException(ClientExceptionInterface::class);

        $this->writer($this->refusedNames([['id' => 'V1']], 403))->write(new InAppProduct('back.a', 100, ['fr' => 'A']));
    }

    // The answers of a known product whose names Apple refuses
    /**
     * @param list<array<string, string>> $versions those Apple holds in a prepared submission
     *
     * @return array<string, mixed>
     */
    private function refusedNames(array $versions, int $status = 409): array
    {
        return [
            'POST /v1/inAppPurchaseLocalizations' => new MockResponse('{"errors":[]}', ['http_code' => $status]),
            'GET /v2/inAppPurchases/iap1/versions' => static fn (string $url): array => ['data' => str_contains(urldecode($url), 'filter[state]=READY_FOR_REVIEW&') ? $versions : []],
        ] + self::KNOWN_PRODUCT;
    }

    public function testAPriceWithoutAPricePointIsReported(): void
    {
        $this->expectExceptionMessageIsOrContains('no price point at 1.50');

        $this->writer(self::KNOWN_PRODUCT)->write(new InAppProduct('back.a', 150, ['fr' => 'A']));
    }

    // A price Apple does not sell at takes the price point a cent below, sent once and not every day
    public function testAPriceIsRoundedDownByACentAtMost(): void
    {
        $answers = ['GET /v2/inAppPurchases/iap1/pricePoints' => ['data' => [['id' => 'pp13799', 'attributes' => ['customerPrice' => '137.99']], ['id' => 'pp13899', 'attributes' => ['customerPrice' => '138.99']]]]] + self::KNOWN_PRODUCT;
        $this->writer($answers)->write(new InAppProduct('back.a', 13800, ['fr' => 'A']));
        $this->assertSame('pp13799', $this->body('POST', '/v1/inAppPurchasePriceSchedules')[0]['included'][0]['relationships']['inAppPurchasePricePoint']['data']['id']);

        $this->calls = [];
        $this->writer([
            'GET /v2/inAppPurchases/iap1' => ['data' => ['id' => 'iap1', 'relationships' => ['iapPriceSchedule' => ['data' => ['id' => 'iap1']]]]],
            'GET /v1/inAppPurchasePriceSchedules/iap1/manualPrices' => [
                'data' => [['id' => 'now', 'attributes' => ['endDate' => null], 'relationships' => ['inAppPurchasePricePoint' => ['data' => ['id' => 'pp13799']]]]],
                'included' => [['id' => 'pp13799', 'attributes' => ['customerPrice' => '137.99']]],
            ],
        ] + $answers)->write(new InAppProduct('back.a', 13800, ['fr' => 'A']));
        $this->assertSame([], $this->body('POST', '/v1/inAppPurchasePriceSchedules'));
    }

    // The same for a subscription, its other territories following the price point taken, and nothing written once France is at it
    public function testASubscriptionPriceIsRoundedDownByACentAtMost(): void
    {
        $answers = [
            'GET /v1/apps/123/subscriptionGroups' => ['data' => [['id' => 'G1']]],
            'GET /v1/subscriptionGroups/G1/subscriptionGroupLocalizations' => ['data' => [['id' => 'GL1', 'attributes' => ['locale' => 'fr-FR', 'name' => 'Item']]]],
            'GET /v1/subscriptionGroups/G1/subscriptions' => ['data' => [['id' => 'S1']]],
            'GET /v1/subscriptions/S1/subscriptionLocalizations' => ['data' => [['id' => 'L1', 'attributes' => ['locale' => 'fr-FR', 'name' => 'Item', 'description' => 'Item']]]],
            'GET /v1/subscriptions/S1/prices' => ['data' => []],
            'GET /v1/subscriptions/S1/pricePoints' => ['data' => [['id' => 'P13799', 'attributes' => ['customerPrice' => '137.99']], ['id' => 'P13899', 'attributes' => ['customerPrice' => '138.99']]]],
            'GET /v1/subscriptionPricePoints/P13799/equalizations' => ['data' => [['id' => 'U', 'attributes' => ['customerPrice' => '149.99'], 'relationships' => ['territory' => ['data' => ['type' => 'territories', 'id' => 'USA']]]]]],
            'POST /v1/subscriptionPrices' => ['data' => ['id' => 'SP']],
        ];
        $product = new StoreSubscriptionProduct('sub.item_1.year', 'item-1', SubscriptionInterval::Year, 13800, ['fr' => 'Item']);
        $this->writer($answers)->writeSubscription($product);
        $this->assertSame(['U', 'P13799'], array_map(static fn (array $body): string => $body['data']['relationships']['subscriptionPricePoint']['data']['id'], $this->body('POST', '/v1/subscriptionPrices')));

        $this->calls = [];
        $this->writer(['GET /v1/subscriptions/S1/prices' => [
            'data' => [['id' => 'SP1', 'relationships' => ['territory' => ['data' => ['id' => 'FRA']], 'subscriptionPricePoint' => ['data' => ['id' => 'P13799']]]]],
            'included' => [['type' => 'subscriptionPricePoints', 'id' => 'P13799', 'attributes' => ['customerPrice' => '137.99']]],
        ]] + $answers)->writeSubscription($product);
        $this->assertNotContains('POST', array_column($this->calls, 'method'));
    }

    // A screenshot whose upload was interrupted is deleted and sent again, so the next run repairs what the last one left half done
    public function testAnInterruptedScreenshotIsUploadedAgain(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'shot');
        file_put_contents($path, 'png-bytes');
        $this->writer(self::KNOWN_PRODUCT + [
            'GET /v2/inAppPurchases/iap1/appStoreReviewScreenshot' => ['data' => ['id' => 'shot1', 'attributes' => ['assetDeliveryState' => ['state' => 'AWAITING_UPLOAD']]]],
            'DELETE /v1/inAppPurchaseAppStoreReviewScreenshots/shot1' => [],
            'POST /v1/inAppPurchaseAppStoreReviewScreenshots' => ['data' => ['id' => 'shot2', 'attributes' => ['uploadOperations' => [['method' => 'PUT', 'url' => 'https://upload.example/shot2', 'offset' => 0, 'length' => 9]]]]],
            'PUT /shot2' => [],
            'PATCH /v1/inAppPurchaseAppStoreReviewScreenshots/shot2' => ['data' => []],
        ])->write(new InAppProduct('back.a', 100, ['fr' => 'A'], screenshot: $path));
        unlink($path);

        $paths = array_map(static fn (array $call): string => $call['method'] . ' ' . $call['path'], $this->calls);
        $this->assertContains('DELETE /v1/inAppPurchaseAppStoreReviewScreenshots/shot1', $paths);
        $this->assertSame(md5('png-bytes'), end($this->calls)['body']['data']['attributes']['sourceFileChecksum']);
    }

    public function testAnUploadedScreenshotIsLeftAlone(): void
    {
        $this->writer(self::KNOWN_PRODUCT + [
            'GET /v2/inAppPurchases/iap1/appStoreReviewScreenshot' => ['data' => ['id' => 'shot1', 'attributes' => ['assetDeliveryState' => ['state' => 'COMPLETE']]]],
        ])->write(new InAppProduct('back.a', 100, ['fr' => 'A'], screenshot: '/nowhere.png'));

        $this->assertSame('GET /v2/inAppPurchases/iap1/appStoreReviewScreenshot', end($this->calls)['method'] . ' ' . end($this->calls)['path']);
    }

    // A wrong path is reported rather than sent to Apple as an empty file
    public function testAnUnreadableScreenshotIsReported(): void
    {
        $this->expectExceptionMessageIsOrContains('cannot be read');

        $this->writer(self::KNOWN_PRODUCT + [
            'GET /v2/inAppPurchases/iap1/appStoreReviewScreenshot' => ['data' => null],
        ])->write(new InAppProduct('back.a', 100, ['fr' => 'A'], screenshot: '/nowhere.png'));
    }

    // New subscription: group, subscription, names, prices for France and equalised territories, existing prices kept
    public function testANewSubscriptionIsCreatedInItsGroupNamedAndPriced(): void
    {
        $this->writer([
            'GET /v1/apps/123/subscriptionGroups' => ['data' => []],
            'POST /v1/subscriptionGroups' => ['data' => ['id' => 'G1']],
            'GET /v1/subscriptionGroups/G1/subscriptionGroupLocalizations' => ['data' => []],
            'POST /v1/subscriptionGroupLocalizations' => ['data' => ['id' => 'GL1']],
            'GET /v1/subscriptionGroups/G1/subscriptions' => ['data' => []],
            'POST /v1/subscriptions' => ['data' => ['id' => 'S1']],
            'GET /v1/territories' => ['data' => [['id' => 'FRA'], ['id' => 'USA']]],
            'POST /v1/subscriptionAvailabilities' => ['data' => ['id' => 'A1']],
            'GET /v1/subscriptions/S1/subscriptionLocalizations' => ['data' => []],
            'POST /v1/subscriptionLocalizations' => ['data' => ['id' => 'L1']],
            'GET /v1/subscriptions/S1/prices' => ['data' => []],
            'GET /v1/subscriptions/S1/pricePoints' => ['data' => [['id' => 'P8', 'attributes' => ['customerPrice' => '8.99']], ['id' => 'P9', 'attributes' => ['customerPrice' => '9.99']]]],
            'GET /v1/subscriptionPricePoints/P9/equalizations' => ['data' => [['id' => 'U9', 'attributes' => ['customerPrice' => '10.99'], 'relationships' => ['territory' => ['data' => ['type' => 'territories', 'id' => 'USA']]]]]],
            'POST /v1/subscriptionPrices' => ['data' => ['id' => 'SP']],
        ])->writeSubscription(new StoreSubscriptionProduct('sub.item_1.month', 'item-1', SubscriptionInterval::Month, 999, ['fr' => 'Item'], ['fr' => 'Every catalog page']));

        $group = $this->body('POST', '/v1/subscriptionGroups');
        $this->assertSame('sub.item_1', $group[0]['data']['attributes']['referenceName']);
        $created = $this->body('POST', '/v1/subscriptions')[0]['data'];
        $this->assertSame(['sub.item_1.month', 'ONE_MONTH', 'G1'], [$created['attributes']['productId'], $created['attributes']['subscriptionPeriod'], $created['relationships']['group']['data']['id']]);
        $this->assertSame(['fr-FR', 'Item', 'Every catalog page'], [$this->body('POST', '/v1/subscriptionLocalizations')[0]['data']['attributes']['locale'], $this->body('POST', '/v1/subscriptionLocalizations')[0]['data']['attributes']['name'], $this->body('POST', '/v1/subscriptionLocalizations')[0]['data']['attributes']['description']]);
        $prices = array_map(static fn (array $body): array => [$body['data']['relationships']['subscriptionPricePoint']['data']['id'], $body['data']['relationships']['territory']['data']['id'], $body['data']['attributes']['preserveCurrentPrice']], $this->body('POST', '/v1/subscriptionPrices'));
        // France last, a run cut short leaving it unwritten for the next to finish the others
        $this->assertSame([['U9', 'USA', true], ['P9', 'FRA', true]], $prices);
    }

    // Offers sharing a group are told by the group's own name, never by theirs, which would rewrite one another at every run, and created at the level of their rank
    public function testASharedGroupKeepsItsOwnName(): void
    {
        $this->writer([
            'GET /v1/apps/123/subscriptionGroups' => ['data' => [['id' => 'G1']]],
            'GET /v1/subscriptionGroups/G1/subscriptionGroupLocalizations' => ['data' => [['id' => 'GL1', 'attributes' => ['locale' => 'fr-FR', 'name' => 'Catalogue']]]],
            'GET /v1/subscriptionGroups/G1/subscriptions' => ['data' => []],
            'POST /v1/subscriptions' => ['data' => ['id' => 'S1']],
            'GET /v1/territories' => ['data' => [['id' => 'FRA']]],
            'POST /v1/subscriptionAvailabilities' => ['data' => ['id' => 'A1']],
            'GET /v1/subscriptions/S1/subscriptionLocalizations' => ['data' => []],
            'POST /v1/subscriptionLocalizations' => ['data' => ['id' => 'L1']],
            'GET /v1/subscriptions/S1/prices' => [
                'data' => [['id' => 'SP1', 'relationships' => ['territory' => ['data' => ['id' => 'FRA']], 'subscriptionPricePoint' => ['data' => ['id' => 'P9']]]]],
                'included' => [['type' => 'subscriptionPricePoints', 'id' => 'P9', 'attributes' => ['customerPrice' => '9.99']]],
            ],
        ])->writeSubscription(new StoreSubscriptionProduct('sub.item_1.month', 'item-1', SubscriptionInterval::Month, 999, ['fr' => 'Item'], storeGroup: new StoreSubscriptionGroup('catalog', ['fr' => 'Catalogue'], 2)));

        $this->assertNotContains('PATCH', array_column($this->calls, 'method'));
        $this->assertSame([4, 'Item'], [$this->body('POST', '/v1/subscriptions')[0]['data']['attributes']['groupLevel'], $this->body('POST', '/v1/subscriptionLocalizations')[0]['data']['attributes']['name']]);
    }

    // Only the territories not at their price yet are written: a run cut short is finished by the next, one already done writes nothing
    public function testOnlyTheTerritoriesNotPricedYetAreWritten(): void
    {
        $answers = [
            'GET /v1/apps/123/subscriptionGroups' => ['data' => [['id' => 'G1']]],
            'GET /v1/subscriptionGroups/G1/subscriptionGroupLocalizations' => ['data' => [['id' => 'GL1', 'attributes' => ['locale' => 'fr-FR']]]],
            'PATCH /v1/subscriptionGroupLocalizations/GL1' => ['data' => ['id' => 'GL1']],
            'GET /v1/subscriptionGroups/G1/subscriptions' => ['data' => [['id' => 'S1']]],
            'GET /v1/subscriptions/S1/subscriptionLocalizations' => ['data' => [['id' => 'L1', 'attributes' => ['locale' => 'fr-FR']]]],
            'PATCH /v1/subscriptionLocalizations/L1' => ['data' => ['id' => 'L1']],
            'GET /v1/subscriptions/S1/pricePoints' => ['data' => [['id' => 'P9', 'attributes' => ['customerPrice' => '9.99']]]],
            'GET /v1/subscriptionPricePoints/P9/equalizations' => ['data' => [
                ['id' => 'U9', 'attributes' => ['customerPrice' => '10.99'], 'relationships' => ['territory' => ['data' => ['type' => 'territories', 'id' => 'USA']]]],
                ['id' => 'J9', 'attributes' => ['customerPrice' => '1500'], 'relationships' => ['territory' => ['data' => ['type' => 'territories', 'id' => 'JPN']]]],
            ]],
            // The United States written by a run cut short before Japan and France
            'GET /v1/subscriptions/S1/prices' => [
                'data' => [['id' => 'SP1', 'relationships' => ['territory' => ['data' => ['id' => 'USA']], 'subscriptionPricePoint' => ['data' => ['id' => 'U9']]]]],
                'included' => [['type' => 'subscriptionPricePoints', 'id' => 'U9', 'attributes' => ['customerPrice' => '10.99']], ['type' => 'territories', 'id' => 'USA']],
            ],
            'POST /v1/subscriptionPrices' => ['data' => ['id' => 'SP']],
        ];
        $this->writer($answers)->writeSubscription(new StoreSubscriptionProduct('sub.item_1.year', 'item-1', SubscriptionInterval::Year, 999, ['fr' => 'Item']));

        $this->assertSame(['JPN', 'FRA'], array_map(static fn (array $body): string => $body['data']['relationships']['territory']['data']['id'], $this->body('POST', '/v1/subscriptionPrices')));
    }

    // Names Apple already holds are not sent again, even cut on a space, a pending review refusing any write on them, while the price still follows
    public function testUnchangedNamesAreNotSentAgain(): void
    {
        $this->writer([
            'GET /v1/apps/123/subscriptionGroups' => ['data' => [['id' => 'G1']]],
            'GET /v1/subscriptionGroups/G1/subscriptionGroupLocalizations' => ['data' => [['id' => 'GL1', 'attributes' => ['locale' => 'fr-FR', 'name' => 'Item', 'customAppName' => null]]]],
            'GET /v1/subscriptionGroups/G1/subscriptions' => ['data' => [['id' => 'S1']]],
            'GET /v1/subscriptions/S1/subscriptionLocalizations' => ['data' => [['id' => 'L1', 'attributes' => ['locale' => 'fr-FR', 'name' => 'Item', 'description' => 'Every catalog page and every volume of it al ']]]],
            'GET /v1/subscriptions/S1/pricePoints' => ['data' => [['id' => 'P9', 'attributes' => ['customerPrice' => '9.99']]]],
            'GET /v1/subscriptionPricePoints/P9/equalizations' => ['data' => []],
            'GET /v1/subscriptions/S1/prices' => ['data' => []],
            'POST /v1/subscriptionPrices' => ['data' => ['id' => 'SP']],
        ])->writeSubscription(new StoreSubscriptionProduct('sub.item_1.month', 'item-1', SubscriptionInterval::Month, 999, ['fr' => 'Item'], ['fr' => 'Every catalog page and every volume of it al and more']));

        $this->assertNotContains('PATCH', array_column($this->calls, 'method'));
        $this->assertCount(1, $this->body('POST', '/v1/subscriptionPrices'));
    }

    // France at its price, nothing is written however Apple's equivalents moved since; a price only kept for earlier members does not count
    public function testASubscriptionAtItsFrenchPriceIsLeftAlone(): void
    {
        $answers = [
            'GET /v1/apps/123/subscriptionGroups' => ['data' => [['id' => 'G1']]],
            'GET /v1/subscriptionGroups/G1/subscriptionGroupLocalizations' => ['data' => [['id' => 'GL1', 'attributes' => ['locale' => 'fr-FR', 'name' => 'Item']]]],
            'GET /v1/subscriptionGroups/G1/subscriptions' => ['data' => [['id' => 'S1']]],
            'GET /v1/subscriptions/S1/subscriptionLocalizations' => ['data' => [['id' => 'L1', 'attributes' => ['locale' => 'fr-FR', 'name' => 'Item', 'description' => 'Item']]]],
            'GET /v1/subscriptions/S1/prices' => [
                'data' => [
                    ['id' => 'SP0', 'attributes' => ['preserved' => true], 'relationships' => ['territory' => ['data' => ['id' => 'FRA']], 'subscriptionPricePoint' => ['data' => ['id' => 'P12']]]],
                    ['id' => 'SP1', 'attributes' => ['preserved' => false], 'relationships' => ['territory' => ['data' => ['id' => 'FRA']], 'subscriptionPricePoint' => ['data' => ['id' => 'P9']]]],
                ],
                'included' => [['type' => 'subscriptionPricePoints', 'id' => 'P9', 'attributes' => ['customerPrice' => '9.99']], ['type' => 'subscriptionPricePoints', 'id' => 'P12', 'attributes' => ['customerPrice' => '12.99']]],
            ],
            'GET /v1/subscriptions/S1/pricePoints' => ['data' => [['id' => 'P12', 'attributes' => ['customerPrice' => '12.99']]]],
            'GET /v1/subscriptionPricePoints/P12/equalizations' => ['data' => []],
            'POST /v1/subscriptionPrices' => ['data' => ['id' => 'SP']],
        ];

        $this->writer($answers)->writeSubscription(new StoreSubscriptionProduct('sub.item_1.month', 'item-1', SubscriptionInterval::Month, 999, ['fr' => 'Item']));
        $this->assertNotContains('POST', array_column($this->calls, 'method'));

        $this->writer($answers)->writeSubscription(new StoreSubscriptionProduct('sub.item_1.month', 'item-1', SubscriptionInterval::Month, 1299, ['fr' => 'Item']));
        $this->assertCount(1, $this->body('POST', '/v1/subscriptionPrices'));
    }

    // Once approved, a price is scheduled, earlier members keeping theirs only when it goes up, and one already scheduled, even on a second page, is not sent again
    public function testAnApprovedSubscriptionHasItsPriceScheduled(): void
    {
        $price = static fn (string $territory, string $point, ?string $start = null): array => ['id' => $territory . $point, 'attributes' => ['startDate' => $start, 'preserved' => false], 'relationships' => ['territory' => ['data' => ['id' => $territory]], 'subscriptionPricePoint' => ['data' => ['id' => $point]]]];
        $point = static fn (string $id, string $amount): array => ['type' => 'subscriptionPricePoints', 'id' => $id, 'attributes' => ['customerPrice' => $amount]];
        $target = static fn (string $id, string $amount, string $territory): array => $point($id, $amount) + ['relationships' => ['territory' => ['data' => ['id' => $territory]]]];
        $pages = [
            ['data' => [$price('JPN', 'J2', '2026-01-03'), $price('JPN', 'J1'), $price('USA', 'U1')], 'included' => [$point('J1', '1400'), $point('J2', '1500'), $point('U1', '9.99')], 'links' => ['next' => 'https://api.appstoreconnect.apple.com/v1/subscriptions/S1/prices?cursor=two&limit=200']],
            ['data' => [$price('CAN', 'C1'), $price('CAN', 'C2', '2026-01-03'), $price('FRA', 'P12')], 'included' => [$point('C1', '13.99'), $point('C2', '11.99'), $point('P12', '12.99')]],
        ];
        $this->writer([
            'GET /v1/apps/123/subscriptionGroups' => ['data' => [['id' => 'G1']]],
            'GET /v1/subscriptionGroups/G1/subscriptionGroupLocalizations' => ['data' => [['id' => 'GL1', 'attributes' => ['locale' => 'fr-FR', 'name' => 'Item']]]],
            'GET /v1/subscriptionGroups/G1/subscriptions' => ['data' => [['id' => 'S1', 'attributes' => ['state' => 'APPROVED']]]],
            'GET /v1/subscriptions/S1/subscriptionLocalizations' => ['data' => [['id' => 'L1', 'attributes' => ['locale' => 'fr-FR', 'name' => 'Item', 'description' => 'Item']]]],
            'GET /v1/subscriptions/S1/prices' => static fn (string $url): array => str_contains($url, 'cursor=two') ? $pages[1] : (str_contains($url, 'FRA') ? ['data' => [$price('FRA', 'P12')], 'included' => [$point('P12', '12.99')]] : $pages[0]),
            'GET /v1/subscriptions/S1/pricePoints' => ['data' => [$point('P9', '9.99')]],
            'GET /v1/subscriptionPricePoints/P9/equalizations' => ['data' => [$target('U2', '10.99', 'USA'), $target('J2', '1500', 'JPN'), $target('C2', '11.99', 'CAN')]],
            'POST /v1/subscriptionPrices' => ['data' => ['id' => 'SP']],
        ])->writeSubscription(new StoreSubscriptionProduct('sub.item_1.year', 'item-1', SubscriptionInterval::Year, 999, ['fr' => 'Item']));

        $start = new \DateTimeImmutable('+2 days', new \DateTimeZone('UTC'))->format('Y-m-d');
        $this->assertSame([['U2', $start, true], ['P9', $start, false]], array_map(static fn (array $body): array => [$body['data']['relationships']['subscriptionPricePoint']['data']['id'], $body['data']['attributes']['startDate'], $body['data']['attributes']['preserveCurrentPrice']], $this->body('POST', '/v1/subscriptionPrices')));
    }

    // A name changed during a review waits for its end, the same refusal outside a review being an error
    public function testANameRefusedByAReviewWaits(): void
    {
        foreach (['IN_REVIEW' => StoreReviewPendingException::class, 'APPROVED' => ClientExceptionInterface::class] as $state => $expected) {
            try {
                $this->writer([
                    'GET /v1/apps/123/subscriptionGroups' => ['data' => [['id' => 'G1']]],
                    'GET /v1/subscriptionGroups/G1/subscriptions' => ['data' => [['id' => 'S1', 'attributes' => ['state' => $state]]]],
                    'GET /v1/subscriptions/S1/prices' => [
                        'data' => [['id' => 'SP1', 'relationships' => ['territory' => ['data' => ['id' => 'FRA']], 'subscriptionPricePoint' => ['data' => ['id' => 'P9']]]]],
                        'included' => [['type' => 'subscriptionPricePoints', 'id' => 'P9', 'attributes' => ['customerPrice' => '9.99']]],
                    ],
                    'GET /v1/subscriptionGroups/G1/subscriptionGroupLocalizations' => ['data' => [['id' => 'GL1', 'attributes' => ['locale' => 'fr-FR', 'name' => 'Old']]]],
                    'PATCH /v1/subscriptionGroupLocalizations/GL1' => new MockResponse('{"errors":[]}', ['http_code' => 409]),
                ])->writeSubscription(new StoreSubscriptionProduct('sub.item_1.month', 'item-1', SubscriptionInterval::Month, 999, ['fr' => 'Item']));
                $this->fail('The refusal was not told');
            } catch (StoreReviewPendingException | ClientExceptionInterface $e) {
                $this->assertInstanceOf($expected, $e);
            }
        }
    }

    /** @return list<array<string, mixed>> the bodies of the calls made so */
    private function body(string $method, string $path): array
    {
        return array_values(array_map(static fn (array $call): array => $call['body'], array_filter($this->calls, static fn (array $call): bool => $call['method'] === $method && $call['path'] === $path)));
    }

    private function writer(array $answers): AppleCatalogWriter
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($answers) {
            $path = (string) parse_url($url, \PHP_URL_PATH);
            $this->calls[] = ['method' => $method, 'path' => $path, 'body' => json_decode($options['body'] ?? 'null', true)];
            if (!isset($answers[$method . ' ' . $path])) {
                throw new \LogicException('Unexpected call ' . $method . ' ' . $path);
            }

            $answer = $answers[$method . ' ' . $path];
            $answer = $answer instanceof \Closure ? $answer($url) : $answer;

            return $answer instanceof MockResponse ? $answer : new MockResponse((string) json_encode($answer));
        });
        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($key, $pem);
        $values = ['apple-app-id' => '123', 'apple-issuer-id' => 'issuer', 'apple-key-id' => 'K2', 'apple-private-key' => $pem];
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturnCallback(static fn (string $slug) => $values[$slug] ?? null);

        return new AppleCatalogWriter($configService, $client);
    }
}
