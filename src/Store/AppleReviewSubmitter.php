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
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

// Sends the products written by AppleCatalogWriter to Apple's review, all in one submission. Apple takes the first one-off product of an app with a version of the app only: its refusal leaves the submission prepared, for the next version to go with it
class AppleReviewSubmitter
{
    use AppStoreConnectTrait;

    // The state of a product Apple holds complete, waiting to be sent to review
    private const string READY = 'READY_TO_SUBMIT';

    // The states of a product somebody must act on before Apple reviews it
    private const array BLOCKED = ['MISSING_METADATA', 'REJECTED', 'DEVELOPER_ACTION_NEEDED'];

    // The states of a product's version no review has taken yet
    private const array UNSENT = ['PREPARE_FOR_SUBMISSION', 'READY_FOR_REVIEW'];

    // Apple's answers to a request well formed but not possible for now
    private const array NOT_YET = [409, 422];

    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    // Submits the products Apple holds ready, and names those it holds incomplete
    /**
     * @param list<string> $productIds
     *
     * @return string|null null when Apple has nothing left to review
     */
    public function submit(array $productIds): ?string
    {
        $ready = $blocked = [];
        $found = $this->call('GET', '/v1/apps/' . $this->config('apple-app-id') . '/inAppPurchasesV2', query: ['filter[state]' => implode(',', [self::READY, ...self::BLOCKED]), 'limit' => 200]);
        foreach ($found['data'] as $product) {
            ['productId' => $productId, 'state' => $state] = $product['attributes'];
            if (!\in_array($productId, $productIds, true)) {
                continue;
            }
            if (self::READY === $state) {
                $ready[$productId] = $product['id'];
            } else {
                $blocked[] = $productId . ' (' . $state . ')';
            }
        }

        $notes = [];
        if ([] !== $ready) {
            $notes[] = $this->send(array_values($ready)) . ': ' . implode(', ', array_keys($ready));
        }
        if ([] !== $blocked) {
            $notes[] = 'Held by Apple, a review screenshot missing or a change asked: ' . implode(', ', $blocked);
        }

        return [] === $notes ? null : implode('. ', $notes);
    }

    // Puts the products in a submission and sends it, a refusal of Apple being told rather than failing the run
    /** @param list<string> $ids */
    private function send(array $ids): string
    {
        $submission = $this->openSubmission();
        $held = null === $submission ? [] : $this->heldVersions($submission);
        if (null === $held) {
            return 'Waiting, a submission holding something else being prepared at Apple';
        }

        try {
            $submission ??= $this->call('POST', '/v1/reviewSubmissions', ['data' => [
                'type' => 'reviewSubmissions',
                'attributes' => ['platform' => 'IOS'],
                'relationships' => ['app' => ['data' => ['type' => 'apps', 'id' => $this->config('apple-app-id')]]],
            ]])['data']['id'];
            foreach ($ids as $id) {
                $version = $this->version($id);
                if (!\in_array($version, $held, true)) {
                    $this->call('POST', '/v1/reviewSubmissionItems', ['data' => [
                        'type' => 'reviewSubmissionItems',
                        'relationships' => [
                            'reviewSubmission' => ['data' => ['type' => 'reviewSubmissions', 'id' => $submission]],
                            'inAppPurchaseVersion' => ['data' => ['type' => 'inAppPurchaseVersions', 'id' => $version]],
                        ],
                    ]]);
                }
            }
            $this->call('PATCH', '/v1/reviewSubmissions/' . $submission, ['data' => ['type' => 'reviewSubmissions', 'id' => $submission, 'attributes' => ['submitted' => true]]]);
        } catch (ClientExceptionInterface $e) {
            if (!\in_array($e->getResponse()->getStatusCode(), self::NOT_YET, true)) {
                throw $e;
            }

            return 'Waiting, as the first product does for the next version of the app, Apple answering "' . ($e->getResponse()->toArray(false)['errors'][0]['detail'] ?? 'not yet') . '"';
        }

        return 'Sent to review';
    }

    // Apple's id of the submission being prepared, null when there is none
    private function openSubmission(): ?string
    {
        $found = $this->call('GET', '/v1/reviewSubmissions', query: ['filter[app]' => $this->config('apple-app-id'), 'filter[state]' => 'READY_FOR_REVIEW', 'filter[platform]' => 'IOS']);

        return $found['data'][0]['id'] ?? null;
    }

    // The product versions a submission holds, null when it holds anything else - a version of the app somebody prepares is never sent for them
    /** @return list<string>|null */
    private function heldVersions(string $submission): ?array
    {
        $versions = [];
        foreach ($this->call('GET', '/v1/reviewSubmissions/' . $submission . '/items', query: ['include' => 'inAppPurchaseVersion', 'limit' => 200])['data'] as $item) {
            $version = $item['relationships']['inAppPurchaseVersion']['data']['id'] ?? null;
            if (null === $version) {
                return null;
            }
            $versions[] = $version;
        }

        return $versions;
    }

    // The version of a product to be reviewed, created when it has none
    private function version(string $id): string
    {
        $found = $this->call('GET', '/v2/inAppPurchases/' . $id . '/versions', query: ['filter[state]' => implode(',', self::UNSENT), 'limit' => 1]);

        return $found['data'][0]['id'] ?? $this->call('POST', '/v1/inAppPurchaseVersions', ['data' => [
            'type' => 'inAppPurchaseVersions',
            'relationships' => ['inAppPurchase' => ['data' => ['type' => 'inAppPurchases', 'id' => $id]]],
        ]])['data']['id'];
    }
}
