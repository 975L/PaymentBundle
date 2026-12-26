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
use c975L\PaymentBundle\Contract\StoreReviewInterface;
use c975L\PaymentBundle\Contract\StoreSubscriptionInterface;
use c975L\PaymentBundle\Contract\StoreSubscriptionProduct;
use c975L\PaymentBundle\Contract\SubscriptionState;
use c975L\PaymentBundle\Enum\PaymentEvent;
use c975L\PaymentBundle\Exception\InvalidNotificationException;
use c975L\PaymentBundle\Exception\PaymentUnavailableException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

// Apple's App Store: a purchase or a subscription is looked up by its transaction id through the App Store Server API, with the "In-App Purchase" key, and the catalogue is written through the App Store Connect API with the team key (see AppleCatalogWriter)
class AppleStore implements InAppStoreInterface, StoreSubscriptionInterface, StoreReviewInterface
{
    use StoreConfigTrait;

    private const string PRODUCTION = 'https://api.storekit.itunes.apple.com';
    private const string SANDBOX = 'https://api.storekit-sandbox.itunes.apple.com';

    // The notifications taking back what was bought: a refund, and a family sharing access withdrawn
    private const array REVOKING = ['REFUND', 'REVOKE'];

    // A refund Apple reversed, the dispute won by the developer: what was taken back is given back
    private const string REFUND_REVERSED = 'REFUND_REVERSED';

    // The type Apple gives a transaction of an auto-renewable subscription
    private const string AUTO_RENEWABLE = 'Auto-Renewable Subscription';

    // Apple's subscription statuses, as the site's own: active, expired, billing retry (no access), grace period (access kept), revoked
    private const array STATUSES = [1 => 'active', 2 => 'canceled', 3 => 'unpaid', 4 => 'past_due', 5 => 'canceled'];

    // Where a member stops or changes an Apple subscription
    private const string MANAGE_URL = 'https://apps.apple.com/account/subscriptions';

    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly HttpClientInterface $httpClient,
        private readonly AppleJwsVerifier $verifier,
        private readonly AppleCatalogWriter $catalogWriter,
        private readonly AppleReviewSubmitter $reviewSubmitter,
    ) {
    }

    public function getSlug(): string
    {
        return 'apple';
    }

    public function isConfigured(): bool
    {
        return '' !== $this->config('apple-bundle-id') && '' !== $this->config('apple-issuer-id') && '' !== $this->config('apple-iap-key-id') && '' !== $this->config('apple-iap-private-key');
    }

    // Asked of production first, then of the sandbox on a 404, or on the 401 production answers for an app never released yet: Apple's own review buys in the sandbox from the production app, so the mode cannot be told in advance (see payment-test-mode, which plays no part here, and InAppPurchaseService, which delivers a sandbox purchase only to a holder the shop named)
    public function verifyPurchase(array $proof): ?InAppTransaction
    {
        [$info] = $this->lookUp($proof);

        return $this->transaction($info);
    }

    public function acknowledge(InAppTransaction $transaction): void
    {
    }

    // App Store Server Notifications V2: one signed payload, a signed transaction inside it
    public function readNotification(Request $request): ?InAppTransaction
    {
        $notification = $this->verifier->verify($this->signedPayload($request));
        $type = $notification['notificationType'] ?? null;
        $signedTransaction = $notification['data']['signedTransactionInfo'] ?? null;
        if (!\in_array($type, [...self::REVOKING, self::REFUND_REVERSED], true) || !\is_string($signedTransaction)) {
            return null;
        }

        return $this->transaction($this->verifier->verify($signedTransaction), self::REFUND_REVERSED === $type ? PaymentEvent::Paid : PaymentEvent::Refunded);
    }

    // The transaction the app reports, then the status of its subscription asked of the same environment: the latest transaction and renewal information Apple holds, whatever renewal the app reported
    public function verifySubscription(array $proof): SubscriptionState
    {
        [$info, $host] = $this->lookUp($proof);
        $this->transaction($info);

        return $this->subscriptionState((string) ($info['originalTransactionId'] ?? ''), $host);
    }

    public function acknowledgeSubscription(SubscriptionState $state): void
    {
    }

    // Any notification about a subscription transaction - subscribed, renewed, expired, renewal stopped, refunded - reads the subscription back from Apple, a notification replayed or come out of order never writing an older state over a newer one
    public function readSubscriptionNotification(Request $request): ?SubscriptionState
    {
        $notification = $this->verifier->verify($this->signedPayload($request));
        $signedTransaction = $notification['data']['signedTransactionInfo'] ?? null;
        if (!\is_string($signedTransaction)) {
            return null;
        }

        $info = $this->verifier->verify($signedTransaction);
        if (self::AUTO_RENEWABLE !== ($info['type'] ?? null)) {
            return null;
        }
        $this->transaction($info);

        return $this->subscriptionState((string) ($info['originalTransactionId'] ?? ''), 'production' === strtolower((string) ($info['environment'] ?? 'production')) ? self::PRODUCTION : self::SANDBOX);
    }

    public function publishSubscription(StoreSubscriptionProduct $product): void
    {
        $this->catalogWriter->writeSubscription($product);
    }

    public function manageUrl(string $productId): string
    {
        return self::MANAGE_URL;
    }

    public function canPublish(): bool
    {
        return $this->catalogWriter->isConfigured();
    }

    public function publishProduct(InAppProduct $product): void
    {
        $this->catalogWriter->write($product);
    }

    public function submitForReview(array $productIds): ?string
    {
        return $this->reviewSubmitter->submit($productIds);
    }

    // The signed payload of App Store Server Notifications V2
    private function signedPayload(Request $request): string
    {
        $signed = json_decode($request->getContent(), true)['signedPayload'] ?? null;

        return \is_string($signed) ? $signed : throw new InvalidNotificationException('No signed payload');
    }

    // The transaction the app reports, asked of production then of the sandbox: its verified information and the host that knew it
    /**
     * @param array<string, mixed> $proof
     *
     * @return array{array<string, mixed>, string}
     */
    private function lookUp(array $proof): array
    {
        $transactionId = $proof['transactionId'] ?? null;
        if (!\is_string($transactionId) || 1 !== preg_match('/^\d{1,32}$/', $transactionId)) {
            throw new InvalidNotificationException('No transaction id to look up');
        }

        $refusal = null;
        foreach ([self::PRODUCTION, self::SANDBOX] as $host) {
            try {
                $answer = $this->ask($host, '/inApps/v1/transactions/' . $transactionId);
            } catch (PaymentUnavailableException $e) {
                // Production refuses the key of an app never released, whose purchases are all in the sandbox
                if (self::PRODUCTION !== $host || Response::HTTP_UNAUTHORIZED !== $e->getPrevious()?->getCode()) {
                    throw $e;
                }
                $refusal = $e;

                continue;
            }
            if (null !== $answer) {
                $signed = $answer['signedTransactionInfo'] ?? null;

                return \is_string($signed) ? [$this->verifier->verify($signed), $host] : throw new InvalidNotificationException('Apple returned no transaction');
            }
        }

        // Unknown to the sandbox alone, the purchase may be one of the production that refused to answer
        throw $refusal ?? new InvalidNotificationException('Apple knows no such transaction');
    }

    // The subscription of an original transaction as Apple holds it now: status, end of the period paid, whether it renews, the product it is on
    private function subscriptionState(string $originalTransactionId, string $host): SubscriptionState
    {
        if (1 !== preg_match('/^\d{1,32}$/', $originalTransactionId)) {
            throw new InvalidNotificationException('The transaction is no subscription');
        }

        foreach ($this->ask($host, '/inApps/v1/subscriptions/' . $originalTransactionId)['data'] ?? [] as $group) {
            foreach ($group['lastTransactions'] ?? [] as $last) {
                if ($originalTransactionId === (string) ($last['originalTransactionId'] ?? '') && \is_string($last['signedTransactionInfo'] ?? null)) {
                    return $this->state($last, $originalTransactionId);
                }
            }
        }

        throw new InvalidNotificationException('Apple knows no such subscription');
    }

    // One of Apple's last transactions of a subscription, as the site keeps it
    /** @param array<string, mixed> $last */
    private function state(array $last, string $originalTransactionId): SubscriptionState
    {
        $info = $this->verifier->verify($last['signedTransactionInfo']);
        $transaction = $this->transaction($info);
        $renewal = \is_string($last['signedRenewalInfo'] ?? null) ? $this->verifier->verify($last['signedRenewalInfo']) : [];

        return new SubscriptionState(
            gateway: $this->getSlug(),
            subscriptionId: $originalTransactionId,
            customerId: $transaction->accountToken ?? '',
            status: self::STATUSES[(int) ($last['status'] ?? 0)] ?? 'incomplete',
            periodEnd: isset($info['expiresDate']) ? intdiv((int) $info['expiresDate'], 1000) : null,
            cancelAtPeriodEnd: 0 === ($renewal['autoRenewStatus'] ?? 1),
            metadata: ['product' => $transaction->productId, 'account_token' => $transaction->accountToken ?? '', 'environment' => $transaction->environment],
        );
    }

    // A call to the App Store Server API, null when the host does not know what is asked
    /** @return array<string, mixed>|null */
    private function ask(string $host, string $path): ?array
    {
        try {
            $response = $this->httpClient->request('GET', $host . $path, ['headers' => ['Authorization' => 'Bearer ' . $this->token()]]);

            return 404 === $response->getStatusCode() ? null : $response->toArray();
        } catch (HttpClientException $e) {
            // A key revoked or Apple down is the store being unavailable, not the purchase being false
            throw new PaymentUnavailableException('Apple cannot be reached: ' . $e->getMessage(), previous: $e);
        }
    }

    // A transaction of another app, signed by Apple all the same, must not unlock anything here
    /** @param array<string, mixed> $info */
    private function transaction(array $info, PaymentEvent $event = PaymentEvent::Paid): InAppTransaction
    {
        if (($info['bundleId'] ?? null) !== $this->config('apple-bundle-id') || !\is_string($info['productId'] ?? null) || !isset($info['transactionId'])) {
            throw new InvalidNotificationException('The transaction is not one of this app');
        }

        return new InAppTransaction(
            store: $this->getSlug(),
            productId: $info['productId'],
            transactionId: (string) $info['transactionId'],
            accountToken: \is_string($info['appAccountToken'] ?? null) ? strtolower($info['appAccountToken']) : null,
            environment: strtolower((string) ($info['environment'] ?? 'production')),
            event: isset($info['revocationDate']) ? PaymentEvent::Refunded : $event,
        );
    }

    // The token of the App Store Server API, valid a few minutes, signed with the "In-App Purchase" key
    private function token(): string
    {
        return Jwt::sign(
            ['kid' => $this->config('apple-iap-key-id')],
            ['iss' => $this->config('apple-issuer-id'), 'iat' => time(), 'exp' => time() + 600, 'aud' => 'appstoreconnect-v1', 'bid' => $this->config('apple-bundle-id')],
            $this->config('apple-iap-private-key'),
        );
    }
}
