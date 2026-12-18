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
use c975L\PaymentBundle\Store\AppleReviewSubmitter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;

// What is sent to Apple's review, and what only waits
class AppleReviewSubmitterTest extends TestCase
{
    private const string SUBMISSIONS = 'GET /v1/reviewSubmissions';

    /** @var list<array{call: string, body: mixed}> */
    private array $calls = [];

    // The products ready go in one submission, created, filled and sent, a version being created for the one that has none, what the site does not sell left out
    public function testTheReadyProductsGoInOneSubmission(): void
    {
        $note = $this->submitter($this->products(['back.a' => 'READY_TO_SUBMIT', 'back.b' => 'READY_TO_SUBMIT', 'other.c' => 'READY_TO_SUBMIT']) + [
            self::SUBMISSIONS => ['data' => []],
            'POST /v1/reviewSubmissions' => ['data' => ['id' => 'R1']],
            'GET /v2/inAppPurchases/id.back.a/versions' => ['data' => [['id' => 'VA']]],
            'GET /v2/inAppPurchases/id.back.b/versions' => ['data' => []],
            'POST /v1/inAppPurchaseVersions' => ['data' => ['id' => 'VB']],
            'POST /v1/reviewSubmissionItems' => ['data' => []],
            'PATCH /v1/reviewSubmissions/R1' => ['data' => []],
        ])->submit(['back.a', 'back.b']);

        $this->assertSame('Sent to review: back.a, back.b', $note);
        $this->assertSame(['VA', 'VB'], $this->submittedVersions());
        $this->assertTrue(end($this->calls)['body']['data']['attributes']['submitted']);
    }

    // Nothing left to review, nothing said; a product Apple holds incomplete is named
    public function testOnlyWhatIsReadyIsSent(): void
    {
        $this->assertNull($this->submitter($this->products([]))->submit(['back.a']));
        $this->assertStringContainsString('back.a (MISSING_METADATA)', (string) $this->submitter($this->products(['back.a' => 'MISSING_METADATA']))->submit(['back.a']));
    }

    // The first product of an app goes with a version of the app: the refusal is told, and the next day finds the submission prepared without filling it twice
    public function testARefusalWaitsForTheNextVersionOfTheApp(): void
    {
        $note = $this->submitter($this->products(['back.a' => 'READY_TO_SUBMIT']) + [
            self::SUBMISSIONS => ['data' => [['id' => 'R1']]],
            'GET /v1/reviewSubmissions/R1/items' => ['data' => [['relationships' => ['inAppPurchaseVersion' => ['data' => ['id' => 'VA']]]]]],
            'GET /v2/inAppPurchases/id.back.a/versions' => ['data' => [['id' => 'VA']]],
            'PATCH /v1/reviewSubmissions/R1' => new MockResponse('{"errors":[{"detail":"A version is needed"}]}', ['http_code' => 409]),
        ])->submit(['back.a']);

        $this->assertSame('Waiting, as the first product does for the next version of the app, Apple answering "A version is needed": back.a', $note);
        $this->assertSame([], $this->submittedVersions());
    }

    // A submission somebody prepares with a version of the app is never sent for them
    public function testASubmissionHoldingTheAppIsLeftAlone(): void
    {
        $note = $this->submitter($this->products(['back.a' => 'READY_TO_SUBMIT']) + [
            self::SUBMISSIONS => ['data' => [['id' => 'R1']]],
            'GET /v1/reviewSubmissions/R1/items' => ['data' => [['relationships' => ['inAppPurchaseVersion' => ['data' => null]]]]],
        ])->submit(['back.a']);

        $this->assertStringStartsWith('Waiting, a submission', (string) $note);
    }

    // Any other refusal, a key revoked, is an error
    public function testAnotherRefusalIsAnError(): void
    {
        $this->expectException(ClientExceptionInterface::class);

        $this->submitter($this->products(['back.a' => 'READY_TO_SUBMIT']) + [
            self::SUBMISSIONS => ['data' => []],
            'POST /v1/reviewSubmissions' => new MockResponse('{}', ['http_code' => 403]),
        ])->submit(['back.a']);
    }

    /**
     * @param array<string, string> $states Apple's state by product id
     *
     * @return array<string, mixed>
     */
    private function products(array $states): array
    {
        return ['GET /v1/apps/123/inAppPurchasesV2' => ['data' => array_map(static fn (string $productId, string $state): array => ['id' => 'id.' . $productId, 'attributes' => ['productId' => $productId, 'state' => $state]], array_keys($states), $states)]];
    }

    /** @return list<string> */
    private function submittedVersions(): array
    {
        $items = array_filter($this->calls, static fn (array $call): bool => 'POST /v1/reviewSubmissionItems' === $call['call']);

        return array_values(array_map(static fn (array $call): string => $call['body']['data']['relationships']['inAppPurchaseVersion']['data']['id'], $items));
    }

    /** @param array<string, mixed> $answers by method and path */
    private function submitter(array $answers): AppleReviewSubmitter
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($answers): MockResponse {
            $call = $method . ' ' . parse_url($url, \PHP_URL_PATH);
            $this->calls[] = ['call' => $call, 'body' => json_decode($options['body'] ?? 'null', true)];
            $answer = $answers[$call] ?? throw new \LogicException('Unexpected call ' . $call);

            return $answer instanceof MockResponse ? $answer : new MockResponse((string) json_encode($answer));
        });
        openssl_pkey_export(openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']), $pem);
        $values = ['apple-app-id' => '123', 'apple-issuer-id' => 'issuer', 'apple-key-id' => 'K2', 'apple-private-key' => $pem];
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturnCallback(static fn (string $slug) => $values[$slug] ?? null);

        return new AppleReviewSubmitter($configService, $client);
    }
}
