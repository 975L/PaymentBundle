<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Gateway;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Contract\SubscriptionChangeRequest;
use c975L\PaymentBundle\Contract\SubscriptionCheckoutRequest;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Exception\InvalidNotificationException;
use c975L\PaymentBundle\Gateway\StripeChargeReader;
use c975L\PaymentBundle\Gateway\StripeGateway;
use c975L\PaymentBundle\Gateway\StripeSessionReader;
use c975L\PaymentBundle\Gateway\StripeSubscriptionReader;
use c975L\PaymentBundle\Service\PaymentTestModeInterface;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Symfony\Component\HttpFoundation\Request;

// Which pair of keys Stripe is called with, and what a customer's payment links to in the back-office, both following the stated test mode alone
class StripeGatewayTest extends TestCase
{
    // ApiRequestor holds its client statically, so a stub left in place would silently answer the next Stripe test rather than its own
    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);

        parent::tearDown();
    }

    public function testTestModeChargesWithTheTestKeys(): void
    {
        $configService = $this->configService(['stripe-secret' => 'sk_live_1', 'stripe-secret-test' => 'sk_test_1']);

        $this->assertTrue($this->gateway($configService, true)->isConfigured());
    }

    // The live key being set is no help when the test one is missing: the checkout would open on the wrong account
    public function testTestModeWithoutATestKeyIsNotConfigured(): void
    {
        $configService = $this->configService(['stripe-secret' => 'sk_live_1', 'stripe-secret-test' => null]);

        $this->assertFalse($this->gateway($configService, true)->isConfigured());
        $this->assertTrue($this->gateway($configService, false)->isConfigured());
    }

    // The test dashboard and the live one are two distinct spaces at Stripe, and a payment id is only found in its own
    public function testTheTransactionLinksToTheDashboardOfTheModeInUse(): void
    {
        $configService = $this->configService([]);

        $this->assertSame('https://dashboard.stripe.com/test/payments/pi_1', $this->gateway($configService, true)->getTransactionUrl('pi_1'));
        $this->assertSame('https://dashboard.stripe.com/payments/pi_1', $this->gateway($configService, false)->getTransactionUrl('pi_1'));
    }

    // Both hosts a form of the site sends the customer to, Checkout and the customer portal of a subscription, so the site's form-action names them
    public function testTheCheckoutAndThePortalHostsAreDeclared(): void
    {
        $this->assertSame(['checkout.stripe.com', 'billing.stripe.com'], $this->gateway($this->configService([]), false)->getCheckoutDomains());
    }

    // An unsigned payload is anybody's, and marking a basket paid on it would hand the order away
    public function testAPayloadWithoutAValidSignatureIsRefused(): void
    {
        $configService = $this->configService(['stripe-webhook-secret' => 'whsec_1']);

        $this->expectException(InvalidNotificationException::class);

        $this->gateway($configService, false)->readNotification(new Request([], [], [], [], [], [], '{"type":"checkout.session.completed"}'));
    }

    // A site holding no signing secret cannot tell Stripe from anybody signing with an empty key
    public function testAnEventSignedWithAnEmptySecretIsRefusedWhenNoSecretIsSet(): void
    {
        $this->expectException(InvalidNotificationException::class);
        $this->expectExceptionMessage('No webhook signing secret is set');

        $this->gateway($this->configService([]), false)->readNotification($this->signed(['type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_1', 'object' => 'checkout.session']]], ''));
    }

    // A live site hearing from its test dashboard's endpoint answers the rehearsal rather than refusing it, so Stripe stops retrying
    public function testARehearsalReachingALiveSiteIsIgnored(): void
    {
        $gateway = $this->gateway($this->configService(['stripe-webhook-secret' => 'whsec_live', 'stripe-webhook-secret-test' => 'whsec_1']), false);
        $request = $this->signed(['type' => 'customer.subscription.deleted', 'data' => ['object' => ['id' => 'sub_1', 'object' => 'subscription']]]);

        $this->assertNull($gateway->readNotification($request));
        $this->assertNull($gateway->readSubscriptionNotification($request));
    }

    // A site in test mode keeps refusing what its live secret signed, a real payment being retried by Stripe until the site goes live again
    public function testALiveEventReachingASiteInTestModeIsRefused(): void
    {
        $gateway = $this->gateway($this->configService(['stripe-webhook-secret' => 'whsec_1', 'stripe-webhook-secret-test' => 'whsec_test']), true);

        $this->expectException(InvalidNotificationException::class);

        $gateway->readNotification($this->signed(['type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_1', 'object' => 'checkout.session']]]));
    }

    // Without a key there is nothing to authenticate, and saying so beats letting Stripe answer a request made with an empty string
    public function testCredentialsAreNotVerifiedWhenNoKeyIsSet(): void
    {
        $configService = $this->configService(['stripe-secret' => null]);

        $this->assertSame('No secret key is set for the live mode', $this->gateway($configService, false)->verifyCredentials());
    }

    // A key restricted to Checkout alone is refused on the account endpoint, so verifying there would report a working key as broken: the check must ask for nothing a payment does not already need
    public function testCredentialsAreVerifiedOnCheckoutAndNotOnTheAccount(): void
    {
        $client = new class implements ClientInterface {
            public array $urls = [];

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $this->urls[] = $absUrl;

                return ['{"object":"list","data":[],"has_more":false,"url":"/v1/checkout/sessions"}', 200, []];
            }
        };
        ApiRequestor::setHttpClient($client);

        $configService = $this->configService(['stripe-secret' => 'rk_live_1']);

        $this->assertNull($this->gateway($configService, false)->verifyCredentials());
        $this->assertCount(1, $client->urls);
        $this->assertStringContainsString('/v1/checkout/sessions', $client->urls[0]);
        $this->assertStringNotContainsString('/v1/account', $client->urls[0]);
    }

    // The session in the url is the customer's to type: one that is not the one kept on the payment settles nothing, and Stripe is not even asked about it
    public function testASessionOtherThanTheOneKeptOnThePaymentIsRefused(): void
    {
        $httpClient = $this->createMock(ClientInterface::class);
        $httpClient->expects($this->never())->method('request');
        ApiRequestor::setHttpClient($httpClient);

        $gateway = $this->gateway($this->configService(['stripe-secret' => 'sk_live_1']), false);

        $this->assertNull($gateway->readReturn(new Request(['session_id' => 'cs_paid_once']), 'cs_current'));
    }

    // A payment keeping no session has none to compare with, and the url alone proves nothing
    public function testASessionInTheUrlWithNoneKeptOnThePaymentIsRefused(): void
    {
        $httpClient = $this->createMock(ClientInterface::class);
        $httpClient->expects($this->never())->method('request');
        ApiRequestor::setHttpClient($httpClient);

        $this->assertNull($this->gateway($this->configService(['stripe-secret' => 'sk_live_1']), false)->readReturn(new Request(['session_id' => 'cs_paid_once']), null));
    }

    // The session kept on the payment is what is read back, whether the url names it too or not
    public function testTheSessionKeptOnThePaymentIsReadBack(): void
    {
        foreach ([new Request(['session_id' => 'cs_current']), new Request()] as $request) {
            $urls = [];
            $httpClient = $this->createStub(ClientInterface::class);
            $httpClient->method('request')->willReturnCallback(function (string $method, string $url) use (&$urls): array {
                $urls[] = $url;

                return [json_encode(['id' => 'cs_current', 'object' => 'checkout.session', 'payment_status' => 'unpaid']), 200, []];
            });
            ApiRequestor::setHttpClient($httpClient);

            $this->assertNull($this->gateway($this->configService(['stripe-secret' => 'sk_live_1']), false)->readReturn($request, 'cs_current'));
            $this->assertStringEndsWith('/checkout/sessions/cs_current', $urls[0]);
        }
    }

    // A subscription's checkout pays no basket, its periods being recorded from the subscription's own events
    public function testASubscriptionsCheckoutPaysNoBasket(): void
    {
        $request = $this->signed(['type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_1', 'object' => 'checkout.session', 'mode' => 'subscription', 'subscription' => 'sub_1']]]);

        $this->assertNull($this->gateway($this->configService(['stripe-webhook-secret' => 'whsec_1']), false)->readNotification($request));
    }

    // An event of no subscription is readNotification()'s, and Stripe is not asked about it
    public function testAnEventOfNoSubscriptionIsNotReadAsOne(): void
    {
        $httpClient = $this->createMock(ClientInterface::class);
        $httpClient->expects($this->never())->method('request');
        ApiRequestor::setHttpClient($httpClient);

        $request = $this->signed(['type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_1', 'object' => 'checkout.session', 'mode' => 'payment']]]);

        $this->assertNull($this->gateway($this->configService(['stripe-webhook-secret' => 'whsec_1', 'stripe-secret' => 'sk_live_1']), false)->readSubscriptionNotification($request));
    }

    // The subscription an event names is read back from Stripe as it stands, whatever the event carried
    public function testASubscriptionEventReadsTheSubscriptionBack(): void
    {
        $urls = [];
        $httpClient = $this->createStub(ClientInterface::class);
        $httpClient->method('request')->willReturnCallback(static function (string $method, string $url) use (&$urls): array {
            $urls[] = $url;

            return [json_encode(['id' => 'sub_1', 'object' => 'subscription', 'customer' => 'cus_1', 'status' => 'active', 'cancel_at_period_end' => true, 'items' => ['object' => 'list', 'data' => [['id' => 'si_1', 'object' => 'subscription_item', 'current_period_end' => 1731536000]]], 'metadata' => ['offer' => 'item-1']]), 200, []];
        });
        ApiRequestor::setHttpClient($httpClient);

        $request = $this->signed(['type' => 'customer.subscription.updated', 'data' => ['object' => ['id' => 'sub_1', 'object' => 'subscription', 'status' => 'past_due']]]);
        $notification = $this->gateway($this->configService(['stripe-webhook-secret' => 'whsec_1', 'stripe-secret' => 'sk_live_1']), false)->readSubscriptionNotification($request);

        $this->assertNotNull($notification);
        $this->assertStringEndsWith('/subscriptions/sub_1', $urls[0]);
        $this->assertSame('active', $notification->state->status);
        $this->assertSame(1731536000, $notification->state->periodEnd);
        $this->assertTrue($notification->state->cancelAtPeriodEnd);
        $this->assertSame(['offer' => 'item-1'], $notification->state->metadata);
        $this->assertNull($notification->charge);
        $this->assertFalse($notification->paymentFailed);
    }

    // A member back from a completed checkout has the subscription and its first charge read from Stripe, a start put off charging nothing yet
    #[TestWith([9000])]
    #[TestWith([0])]
    public function testACompletedCheckoutIsReadOnReturn(int $paid): void
    {
        ApiRequestor::setHttpClient($this->returnClient('complete', $paid));

        $notification = $this->gateway($this->configService(['stripe-secret' => 'sk_live_1']), false)->readSubscriptionReturn(new Request(['session_id' => 'cs_live_1']));

        $this->assertNotNull($notification);
        $this->assertSame('sub_1', $notification->state->subscriptionId);
        $this->assertSame(['user' => '1'], $notification->state->metadata);
        $this->assertSame($paid > 0 ? 'pi_1' : null, $notification->charge?->transactionId);
    }

    // A checkout still open confirms nothing
    public function testAnOpenCheckoutConfirmsNothingOnReturn(): void
    {
        ApiRequestor::setHttpClient($this->returnClient('open', 0));

        $this->assertNull($this->gateway($this->configService(['stripe-secret' => 'sk_live_1']), false)->readSubscriptionReturn(new Request(['session_id' => 'cs_live_1'])));
    }

    // Stripe is asked nothing about what is no session id
    /** @param array<string, mixed> $query */
    #[TestWith([[]])]
    #[TestWith([['session_id' => '../customers/cus_1']])]
    #[TestWith([['session_id' => ['cs_live_1']]])]
    public function testAUrlNamingNoSessionIsNotLookedUp(array $query): void
    {
        $httpClient = $this->createMock(ClientInterface::class);
        $httpClient->expects($this->never())->method('request');
        ApiRequestor::setHttpClient($httpClient);

        $this->assertNull($this->gateway($this->configService(['stripe-secret' => 'sk_live_1']), false)->readSubscriptionReturn(new Request($query)));
    }

    // Stripe holding the session of a subscription, in that status and with that first invoice
    private function returnClient(string $status, int $paid): ClientInterface
    {
        $client = $this->createStub(ClientInterface::class);
        $client->method('request')->willReturnCallback(static function (string $method, string $url) use ($status, $paid): array {
            $answer = match (true) {
                str_contains($url, '/checkout/sessions/') => ['id' => 'cs_live_1', 'object' => 'checkout.session', 'mode' => 'subscription', 'status' => $status, 'subscription' => 'sub_1', 'invoice' => 'in_1'],
                str_contains($url, '/invoices/') => ['id' => 'in_1', 'object' => 'invoice', 'amount_paid' => $paid, 'currency' => 'eur', 'payments' => ['object' => 'list', 'data' => $paid > 0 ? [['object' => 'invoice_payment', 'status' => 'paid', 'payment' => ['payment_intent' => 'pi_1']]] : []]],
                default => ['id' => 'sub_1', 'object' => 'subscription', 'customer' => 'cus_1', 'status' => 'active', 'metadata' => ['user' => '1']],
            };

            return [json_encode($answer), 200, []];
        });

        return $client;
    }

    // A subscription's checkout is priced inline on the offer's cadence, its metadata set on the subscription every later event is read from
    public function testASubscriptionsCheckoutIsOpenedOnTheOffersCadence(): void
    {
        $params = [];
        $httpClient = $this->createStub(ClientInterface::class);
        $httpClient->method('request')->willReturnCallback(static function (string $method, string $url, array $headers, array $sent) use (&$params): array {
            $params = $sent;

            return [json_encode(['id' => 'cs_1', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/cs_1']), 200, []];
        });
        ApiRequestor::setHttpClient($httpClient);

        $checkout = $this->gateway($this->configService(['stripe-secret' => 'sk_live_1']), false)->createSubscriptionCheckout(new SubscriptionCheckoutRequest('EUR', 'Item', 900, SubscriptionInterval::Month, 'https://example.test/ok', 'https://example.test/back', 'item-1@example.test', ['offer' => 'item-1']));

        $this->assertSame('https://checkout.stripe.com/c/cs_1', $checkout->url);
        $this->assertSame('subscription', $params['mode']);
        $this->assertSame('https://example.test/ok?session_id={CHECKOUT_SESSION_ID}', $params['success_url']);
        $this->assertSame('month', $params['line_items'][0]['price_data']['recurring']['interval']);
        $this->assertSame(900, $params['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame(['offer' => 'item-1'], $params['subscription_data']['metadata']);
        $this->assertArrayNotHasKey('billing_cycle_anchor', $params['subscription_data']);

        // A start put off is the cycle's anchor, nothing being charged for the days before it, and the page closes before eating into them
        $startsAt = new \DateTimeImmutable('+15 days');
        $this->gateway($this->configService(['stripe-secret' => 'sk_live_1']), false)->createSubscriptionCheckout(new SubscriptionCheckoutRequest('EUR', 'Item', 900, SubscriptionInterval::Month, 'https://example.test/ok', 'https://example.test/back', 'item-1@example.test', ['offer' => 'item-1'], $startsAt));

        $this->assertSame($startsAt->getTimestamp(), $params['subscription_data']['billing_cycle_anchor']);
        $this->assertSame('none', $params['subscription_data']['proration_behavior']);
        $this->assertSame(['offer' => 'item-1'], $params['subscription_data']['metadata']);
        $this->assertLessThanOrEqual(time() + 3600, $params['expires_at']);
    }

    // Time already paid may end past the first period, which an anchor cannot say: a trial does
    public function testACheckoutOfTimeAlreadyPaidIsATrial(): void
    {
        $calls = [];
        ApiRequestor::setHttpClient($this->subscriptionClient($calls));
        $startsAt = new \DateTimeImmutable('+400 days');

        $this->gateway($this->configService(['stripe-secret' => 'sk_live_1']), false)->createSubscriptionCheckout(new SubscriptionCheckoutRequest('EUR', 'Item', 900, SubscriptionInterval::Month, 'https://example.test/ok', 'https://example.test/back', 'item-1@example.test', [], $startsAt, true));

        $data = $calls[0]['params']['subscription_data'];
        $this->assertSame($startsAt->getTimestamp(), $data['trial_end']);
        $this->assertArrayNotHasKey('billing_cycle_anchor', $data);
        $this->assertArrayNotHasKey('proration_behavior', $data);
    }

    // A charge is put off with nothing billed nor credited, the metadata in the same call
    public function testAChargeIsPutOff(): void
    {
        $calls = [];
        ApiRequestor::setHttpClient($this->subscriptionClient($calls));
        $gateway = $this->gateway($this->configService(['stripe-secret' => 'sk_live_1']), false);

        $this->assertSame('item-1', $gateway->readSubscription('sub_1')->metadata['offer']);
        $this->assertSame('active', $gateway->postponeSubscription('sub_1', 1731536000, ['postponed' => 'item-1'])->status);

        $this->assertCount(2, $calls);
        $this->assertStringEndsWith('/subscriptions/sub_1', $calls[1]['url']);
        $this->assertSame(['trial_end' => 1731536000, 'proration_behavior' => 'none', 'metadata' => ['postponed' => 'item-1']], $calls[1]['params']);
    }

    // Moved while time is paid ahead, the new price waits for its day, nothing being invoiced
    public function testAChangeOfPaidTimeChargesNothing(): void
    {
        $calls = [];
        ApiRequestor::setHttpClient($this->subscriptionClient($calls));

        $this->gateway($this->configService(['stripe-secret' => 'sk_live_1']), false)->changeSubscription('sub_1', new SubscriptionChangeRequest('EUR', 'Item 2', 1500, SubscriptionInterval::Year, ['offer' => 'item-2'], 1731536000));

        $this->assertSame(1731536000, $calls[2]['params']['trial_end']);
        $this->assertSame('none', $calls[2]['params']['proration_behavior']);
    }

    // A preview prices the new offer on the product subscribed to, nothing being created or moved at Stripe
    public function testAPreviewCreatesNothing(): void
    {
        $calls = [];
        ApiRequestor::setHttpClient($this->subscriptionClient($calls));

        $due = $this->gateway($this->configService(['stripe-secret' => 'sk_live_1']), false)->previewSubscriptionChange('sub_1', $this->changeRequest(SubscriptionInterval::Month));

        $this->assertSame(250, $due);
        $this->assertCount(2, $calls);
        $this->assertStringEndsWith('/invoices/create_preview', $calls[1]['url']);
        $this->assertSame('prod_1', $calls[1]['params']['subscription_details']['items'][0]['price_data']['product']);
    }

    // The change replaces the item it names, charged at once or refused whole, the metadata naming the new offer
    public function testAChangeReplacesTheItem(): void
    {
        $calls = [];
        ApiRequestor::setHttpClient($this->subscriptionClient($calls));

        $state = $this->gateway($this->configService(['stripe-secret' => 'sk_live_1']), false)->changeSubscription('sub_1', $this->changeRequest(SubscriptionInterval::Year));

        $params = $calls[2]['params'];
        $this->assertStringEndsWith('/products', $calls[1]['url']);
        $this->assertStringEndsWith('/subscriptions/sub_1', $calls[2]['url']);
        $this->assertSame('si_1', $params['items'][0]['id']);
        $this->assertSame('prod_2', $params['items'][0]['price_data']['product']);
        $this->assertSame('year', $params['items'][0]['price_data']['recurring']['interval']);
        $this->assertSame('error_if_incomplete', $params['payment_behavior']);
        $this->assertSame('always_invoice', $params['proration_behavior']);
        $this->assertSame(['offer' => 'item-2'], $params['metadata']);
        $this->assertSame('active', $state->status);
    }

    // A renewal Stripe could not charge refuses the change before anything is created
    public function testAPastDueSubscriptionIsNotChanged(): void
    {
        $calls = [];
        ApiRequestor::setHttpClient($this->subscriptionClient($calls, 'past_due'));

        try {
            $this->gateway($this->configService(['stripe-secret' => 'sk_live_1']), false)->changeSubscription('sub_1', $this->changeRequest(SubscriptionInterval::Year));
            $this->fail('A past due subscription was changed');
        } catch (\InvalidArgumentException) {
            $this->assertCount(1, $calls);
        }
    }

    private function changeRequest(SubscriptionInterval $interval): SubscriptionChangeRequest
    {
        return new SubscriptionChangeRequest('EUR', 'Item 2', 1500, $interval, ['offer' => 'item-2']);
    }

    // Stripe holding one monthly subscription, each call kept
    /** @param list<array{url: string, params: array<string, mixed>}> $calls */
    private function subscriptionClient(array &$calls, string $status = 'active'): ClientInterface
    {
        $client = $this->createStub(ClientInterface::class);
        $client->method('request')->willReturnCallback(static function (string $method, string $url, array $headers, array $params) use (&$calls, $status): array {
            $calls[] = ['url' => $url, 'params' => $params];
            $answer = match (true) {
                str_ends_with($url, '/sessions') => ['id' => 'cs_1', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/cs_1'],
                str_ends_with($url, '/products') => ['id' => 'prod_2', 'object' => 'product'],
                str_ends_with($url, '/create_preview') => ['id' => 'upcoming_1', 'object' => 'invoice', 'lines' => ['object' => 'list', 'data' => [['object' => 'line_item', 'amount' => 250, 'parent' => ['subscription_item_details' => ['proration' => true]]], ['object' => 'line_item', 'amount' => 1500]]]],
                default => ['id' => 'sub_1', 'object' => 'subscription', 'customer' => 'cus_1', 'status' => $status, 'items' => ['object' => 'list', 'data' => [['id' => 'si_1', 'object' => 'subscription_item', 'current_period_end' => 1731536000, 'price' => ['object' => 'price', 'product' => 'prod_1', 'recurring' => ['interval' => 'month']]]]], 'metadata' => ['offer' => 'item-1']],
            };

            return [json_encode($answer), 200, []];
        });

        return $client;
    }

    private function gateway(ConfigServiceInterface $configService, bool $testMode): StripeGateway
    {
        $mode = $this->createStub(PaymentTestModeInterface::class);
        $mode->method('isEnabled')->willReturn($testMode);

        return new StripeGateway($configService, $mode, new StripeSessionReader(), new StripeChargeReader(), new StripeSubscriptionReader());
    }

    private function configService(array $values): ConfigServiceInterface
    {
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturnCallback(fn (string $slug) => $values[$slug] ?? null);

        return $configService;
    }

    // A webhook request Stripe would have signed with "whsec_1"
    /** @param array<string, mixed> $event */
    private function signed(array $event, string $secret = 'whsec_1'): Request
    {
        $payload = (string) json_encode(['id' => 'evt_1', 'object' => 'event'] + $event);
        $timestamp = time();

        return new Request([], [], [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $payload, $secret)], $payload);
    }
}
