<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Gateway;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Contract\CheckoutRequest;
use c975L\PaymentBundle\Contract\CheckoutSession;
use c975L\PaymentBundle\Contract\ExpirableGatewayInterface;
use c975L\PaymentBundle\Contract\PaymentGatewayInterface;
use c975L\PaymentBundle\Contract\PaymentNotification;
use c975L\PaymentBundle\Contract\ReturnAwareGatewayInterface;
use c975L\PaymentBundle\Contract\VerifiableGatewayInterface;
use c975L\PaymentBundle\Exception\InvalidNotificationException;
use c975L\PaymentBundle\Exception\PaymentUnavailableException;
use c975L\PaymentBundle\Service\PaymentTestModeInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

// Revolut has no PHP SDK, so its Merchant API is called here over HTTP, only this class choosing keys (PaymentTestMode)
class RevolutGateway implements ExpirableGatewayInterface, PaymentGatewayInterface, ReturnAwareGatewayInterface, VerifiableGatewayInterface
{
    public const string SLUG = 'revolut';

    // Merchant API version pinned, as responses differ by version and this class reads that date's shape
    private const string API_VERSION = '2024-05-01';
    // First version giving "related_order_id" and disputes, used for webhook reads, checkout and return keeping theirs
    private const string REFUND_API_VERSION = '2024-09-01';

    // The sandbox is a separate space with its own keys and its own orders, exactly as Stripe's test dashboard is
    private const string LIVE_API = 'https://merchant.revolut.com/api';

    private const string TEST_API = 'https://sandbox-merchant.revolut.com/api';

    // The five minutes Revolut asks a receiver to enforce: a signature stays valid for as long as the secret does, so replaying an old event is only stopped by refusing an old timestamp
    private const int TIMESTAMP_TOLERANCE = 300;

    // How long a refund whose order shows zero refunded is refused for replay, events arriving out of order or cancelled
    private const int REFUND_REPLAY_WINDOW = 86400;

    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly HttpClientInterface $httpClient,
        private readonly PaymentTestModeInterface $testMode,
        private readonly RevolutOrderReader $orderReader,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function getSlug(): string
    {
        return self::SLUG;
    }

    public function isConfigured(): bool
    {
        return '' !== $this->getSecret();
    }

    // Revolut charges one total, so lines are summed and named in the description shown at checkout
    /** @return array{0: int, 1: string} */
    private function totalAndDescription(CheckoutRequest $request): array
    {
        $amount = 0;
        $names = [];

        foreach ($request->lines as $line) {
            $amount += $line['amount'] * $line['quantity'];
            $names[] = $line['quantity'] > 1 ? $line['quantity'] . ' x ' . $line['name'] : $line['name'];
        }

        return [$amount, mb_substr(implode(', ', $names), 0, 1000)];
    }

    public function createCheckout(CheckoutRequest $request): CheckoutSession
    {
        [$amount, $description] = $this->totalAndDescription($request);

        $payload = [
            'amount' => $amount,
            'currency' => strtoupper($request->currency),
            'description' => $description,
            // The one thing of ours Revolut hands back with its events, under the name "merchant_order_ext_ref": the basket is written there because a notification carrying no basket settles nothing
            'merchant_order_data' => ['reference' => (string) ($request->metadata['basket_id'] ?? '')],
            // Where the customer is sent once they have paid. Revolut offers no counterpart for the customer who gives up, who is left on the checkout page with the site's own link out of it
            'redirect_url' => $request->successUrl,
        ];

        if (null !== $request->email && '' !== $request->email) {
            $payload['customer'] = ['email' => $request->email];
        }

        $order = $this->call('POST', '/orders', $payload);

        // An answer accepted by Revolut but naming no page to pay on would redirect the customer nowhere: the basket page says the shop cannot charge, rather than sending them to a blank url
        $checkoutUrl = $order['checkout_url'] ?? null;
        $orderId = $order['id'] ?? null;
        if (!is_string($checkoutUrl) || '' === $checkoutUrl || !is_string($orderId) || '' === $orderId) {
            throw new PaymentUnavailableException('Revolut opened no checkout for this order');
        }

        return new CheckoutSession($checkoutUrl, $orderId);
    }

    // An order stays payable at Revolut until it expires, and the customer editing their basket still has it open in a tab: cancelling it is what stops them paying for a basket that no longer exists
    public function expireCheckout(string $reference): void
    {
        $this->call('POST', '/orders/' . $reference . '/cancel');
    }

    // Only "ORDER_COMPLETED" says a basket is paid; every other event the webhook is subscribed to is authentic and of no interest here, hence a null rather than a refusal
    public function readNotification(Request $request): ?PaymentNotification
    {
        $payload = $request->getContent();
        if ($this->isRehearsal($request, $payload)) {
            return null;
        }

        $event = json_decode($payload, true);

        return match (is_array($event) ? ($event['event'] ?? null) : null) {
            'ORDER_COMPLETED' => $this->readCompletedOrder($event),
            'DISPUTE_LOST' => $this->readLostDispute($event),
            default => null,
        };
    }

    // Return url has nothing to look up, so the payment's stored order id is used to re-read the order from Revolut
    public function readReturn(Request $request, ?string $reference): ?PaymentNotification
    {
        if (null === $reference || '' === $reference) {
            return null;
        }

        return $this->orderReader->read($this->call('GET', '/orders/' . $reference));
    }

    // Revolut has no stable portal address for an order, so the back office shows the id without link
    public function getTransactionUrl(string $transactionId): ?string
    {
        return null;
    }

    // Hosted checkout hosts, sandbox and live, an extra form-action host authorising nothing the site does not open
    public function getCheckoutDomains(): array
    {
        return ['checkout.revolut.com', 'sandbox-checkout.revolut.com'];
    }

    // Asks Revolut for a single order: the cheapest authenticated call the Merchant API offers, and the only one that tells a revoked or mistyped key from a well-formed one
    public function verifyCredentials(): ?string
    {
        if (!$this->isConfigured()) {
            return 'No secret key is set for the ' . ($this->testMode->isEnabled() ? 'test' : 'live') . ' mode';
        }

        try {
            $this->call('GET', '/orders?limit=1');
        } catch (HttpExceptionInterface $e) {
            return $e->getMessage();
        }

        return null;
    }

    // Declares the webhook and returns its secret, given once, called only by c975l:payment:revolut:webhook, never by web requests
    /**
     * @throws HttpExceptionInterface      when Revolut refuses the call or cannot be reached
     * @throws PaymentUnavailableException when Revolut accepts the call but answers no secret to check events with
     */
    public function registerWebhook(string $url): string
    {
        $webhook = $this->call('POST', '/webhooks', [
            'url' => $url,
            // The only events a site acts on - a payment or a refund completing, and a dispute lost; every other one would be authentic, read, and answered with a null
            'events' => ['ORDER_COMPLETED', 'DISPUTE_LOST'],
        ]);

        $secret = $webhook['signing_secret'] ?? null;
        if (!is_string($secret) || '' === $secret) {
            throw new PaymentUnavailableException('Revolut declared the webhook but answered no signing secret');
        }

        return $secret;
    }

    // Existing webhooks of the space, checked first since Revolut adds duplicates, each then delivering every event
    /**
     * @return list<array{id?: string, url?: string, events?: list<string>}> as Revolut answers them
     *
     * @throws HttpExceptionInterface when Revolut refuses the call or cannot be reached
     */
    public function listWebhooks(): array
    {
        return array_values($this->call('GET', '/webhooks'));
    }

    // Stops a webhook being delivered to, which is the only way to take back a url declared twice: Revolut has no call that replaces one
    public function deleteWebhook(string $id): void
    {
        // Answered with no content, so the status is what is read - and reading it is also what makes the client send the request at all
        $this->send('DELETE', '/webhooks/' . $id)->getStatusCode();
    }

    // Event has only order id and reference, so the order is read back, on the version naming a refund's original order
    private function readCompletedOrder(array $event): ?PaymentNotification
    {
        $orderId = $event['order_id'] ?? null;
        if (!is_string($orderId) || '' === $orderId) {
            throw new InvalidNotificationException('Order id is missing from the event');
        }

        $order = $this->call('GET', '/orders/' . $orderId, null, self::REFUND_API_VERSION);
        if ('refund' !== ($order['type'] ?? null)) {
            return $this->orderReader->read($order);
        }

        // A refund naming no original will name none on a replay either: logged and dropped rather than refused for days
        $originalId = $order['related_order_id'] ?? null;
        if (!is_string($originalId) || '' === $originalId) {
            $this->logger->error('Revolut refund {id} names no order it was taken from', ['id' => $orderId]);

            return null;
        }

        $notification = $this->orderReader->readRefund($this->call('GET', '/orders/' . $originalId, null, self::REFUND_API_VERSION), $this->isReplayable($order));
        if (null === $notification) {
            $this->logger->error('Revolut refund {id} is still counted on no order a day after it was made', ['id' => $orderId, 'order' => $originalId]);
        }

        return $notification;
    }

    // A refund whose date cannot be read stays replayable, the safe side being to let Revolut try again
    private function isReplayable(array $refund): bool
    {
        $createdAt = strtotime((string) ($refund['created_at'] ?? ''));

        return false === $createdAt || time() - $createdAt < self::REFUND_REPLAY_WINDOW;
    }

    // The event names the dispute alone, which is read back for its outcome and the order it was raised against
    private function readLostDispute(array $event): ?PaymentNotification
    {
        $disputeId = $event['dispute_id'] ?? null;
        if (!is_string($disputeId) || '' === $disputeId) {
            throw new InvalidNotificationException('Dispute id is missing from the event');
        }

        return $this->orderReader->readDispute($this->call('GET', '/disputes/' . $disputeId, null, self::REFUND_API_VERSION));
    }

    // Authentic sandbox event on a live site, answered rather than refused so Revolut stops retrying
    private function isRehearsal(Request $request, string $payload): bool
    {
        try {
            $this->verifySignature($request, $payload, $this->getWebhookSecret());

            return false;
        } catch (InvalidNotificationException $e) {
            $testSecret = $this->testMode->isEnabled() ? '' : (string) $this->configService->get('revolut-webhook-secret-test');
            if ('' === $testSecret) {
                throw $e;
            }

            $this->verifySignature($request, $payload, $testSecret);

            return true;
        }
    }

    // Refuses events that are not Revolut's, too old or unverifiable for lack of secret, else orders could be given away
    private function verifySignature(Request $request, string $payload, string $secret): void
    {
        $timestamp = (string) $request->headers->get('revolut-request-timestamp');
        $signatures = (string) $request->headers->get('revolut-signature');

        if ('' === $secret || '' === $timestamp || '' === $signatures) {
            throw new InvalidNotificationException('The event carries no signature to check');
        }

        // Revolut stamps its events in milliseconds
        if (abs(time() - intdiv((int) $timestamp, 1000)) > self::TIMESTAMP_TOLERANCE) {
            throw new InvalidNotificationException('The event is outside the accepted time window');
        }

        $expected = 'v1=' . hash_hmac('sha256', 'v1.' . $timestamp . '.' . $payload, $secret);

        // A secret being rotated has Revolut signing the same event with both, the one expiring and the new one, and either matching is enough
        foreach (explode(',', $signatures) as $signature) {
            if (hash_equals($expected, trim($signature))) {
                return;
            }
        }

        throw new InvalidNotificationException('The signature does not match the payload');
    }

    // Calls the Merchant API and returns what it answered.
    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     *
     * @throws HttpExceptionInterface when Revolut refuses the call or cannot be reached
     */
    private function call(string $method, string $path, ?array $body = null, string $version = self::API_VERSION): array
    {
        return $this->send($method, $path, $body, $version)->toArray();
    }

    // The call itself, kept apart from decoding it: a deletion is answered with no content at all, which toArray() reads as a broken answer
    private function send(string $method, string $path, ?array $body = null, string $version = self::API_VERSION): ResponseInterface
    {
        $options = [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->getSecret(),
                'Revolut-Api-Version' => $version,
                'Accept' => 'application/json',
            ],
        ];

        if (null !== $body) {
            $options['json'] = $body;
        }

        return $this->httpClient->request($method, $this->getApiUrl() . $path, $options);
    }

    private function getApiUrl(): string
    {
        return $this->testMode->isEnabled() ? self::TEST_API : self::LIVE_API;
    }

    private function getSecret(): string
    {
        return (string) $this->configService->get($this->testMode->isEnabled() ? 'revolut-secret-test' : 'revolut-secret');
    }

    private function getWebhookSecret(): string
    {
        return (string) $this->configService->get($this->testMode->isEnabled() ? 'revolut-webhook-secret-test' : 'revolut-webhook-secret');
    }
}
