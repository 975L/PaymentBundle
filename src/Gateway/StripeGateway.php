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
use c975L\PaymentBundle\Contract\ChangeableSubscriptionGatewayInterface;
use c975L\PaymentBundle\Contract\CheckoutRequest;
use c975L\PaymentBundle\Contract\CheckoutSession;
use c975L\PaymentBundle\Contract\ExpirableGatewayInterface;
use c975L\PaymentBundle\Contract\PaymentGatewayInterface;
use c975L\PaymentBundle\Contract\PaymentNotification;
use c975L\PaymentBundle\Contract\PostponableSubscriptionGatewayInterface;
use c975L\PaymentBundle\Contract\ReturnAwareGatewayInterface;
use c975L\PaymentBundle\Contract\ReturnAwareSubscriptionGatewayInterface;
use c975L\PaymentBundle\Contract\SubscriptionChangeRequest;
use c975L\PaymentBundle\Contract\SubscriptionCharge;
use c975L\PaymentBundle\Contract\SubscriptionCheckoutRequest;
use c975L\PaymentBundle\Contract\SubscriptionNotification;
use c975L\PaymentBundle\Contract\SubscriptionState;
use c975L\PaymentBundle\Contract\VerifiableGatewayInterface;
use c975L\PaymentBundle\Exception\InvalidNotificationException;
use c975L\PaymentBundle\Service\PaymentTestModeInterface;
use Stripe\BillingPortal\Session as StripePortalSession;
use Stripe\Checkout\Session as StripeSession;
use Stripe\Event;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Invoice as StripeInvoice;
use Stripe\Product as StripeProduct;
use Stripe\Stripe;
use Stripe\Subscription as StripeSubscription;
use Stripe\Webhook;
use Symfony\Component\HttpFoundation\Request;

// The one place of the bundle importing Stripe\*, which is what makes a second provider a matter of adding a class next to this one. Which pair of keys it uses is decided here and nowhere else: nothing outside reads a key to guess whether the site charges for real (see PaymentTestMode)
class StripeGateway implements ChangeableSubscriptionGatewayInterface, ExpirableGatewayInterface, PaymentGatewayInterface, PostponableSubscriptionGatewayInterface, ReturnAwareGatewayInterface, ReturnAwareSubscriptionGatewayInterface, VerifiableGatewayInterface
{
    public const string SLUG = 'stripe';

    // How long the checkout of a subscription starting later stays payable, Stripe's default of a day eating into the member's 14 days
    private const int DEFERRED_CHECKOUT_SECONDS = 3600;

    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly PaymentTestModeInterface $testMode,
        private readonly StripeSessionReader $sessionReader,
        private readonly StripeChargeReader $chargeReader,
        private readonly StripeSubscriptionReader $subscriptionReader,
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

    public function createCheckout(CheckoutRequest $request): CheckoutSession
    {
        $lineItems = [];
        foreach ($request->lines as $line) {
            $lineItems[] = [
                'price_data' => [
                    'currency' => $request->currency,
                    'product_data' => ['name' => $line['name']],
                    'unit_amount' => $line['amount'],
                ],
                'quantity' => $line['quantity'],
            ];
        }

        Stripe::setApiKey($this->getSecret());
        $checkoutSession = StripeSession::create([
            'line_items' => $lineItems,
            'mode' => 'payment',
            'success_url' => $this->returnUrl($request->successUrl),
            'cancel_url' => $request->cancelUrl,
            'customer_email' => $request->email,
            'metadata' => $request->metadata,
        ]);

        return new CheckoutSession($checkoutSession->url, $checkoutSession->id);
    }

    // A Checkout Session stays payable at Stripe for 24 hours, and the customer editing their basket still has it open in a tab: expiring it is what stops them paying for a basket that no longer exists
    public function expireCheckout(string $reference): void
    {
        Stripe::setApiKey($this->getSecret());

        // Expiring is a call on the session itself, so it is fetched first - two round-trips on a path only an abandoned checkout reaches, against a customer able to pay for a basket that no longer exists
        StripeSession::retrieve($reference)->expire();
    }

    // "checkout.session.completed" says a basket is paid, "charge.refunded" and "charge.dispute.closed" that money went back; every other event Stripe is configured to send is authentic and of no interest here, hence a null rather than a refusal
    public function readNotification(Request $request): ?PaymentNotification
    {
        $event = $this->event($request);
        if (null === $event) {
            return null;
        }

        // A subscription's checkout pays no basket: its periods are read by readSubscriptionNotification(), each recorded as an order of its own
        if ('checkout.session.completed' === $event->type && 'subscription' === ($event->data->object['mode'] ?? null)) {
            return null;
        }

        // A payment, a refund (partial ones included, the total decided further on) and a dispute the shop lost are the three events the site acts on - they are the ones to tick in the Stripe dashboard
        return match ($event->type) {
            'checkout.session.completed' => $this->sessionReader->read($event->data->object),
            'charge.refunded' => $this->chargeReader->readRefund($event->data->object),
            'charge.dispute.closed' => $this->chargeReader->readDispute($event->data->object),
            default => null,
        };
    }

    // Opens a checkout in subscription mode, priced inline as the baskets are: no product nor price has to be created at Stripe beforehand, the offer staying the site's own. The metadata goes on the subscription, which every later event is read from
    public function createSubscriptionCheckout(SubscriptionCheckoutRequest $request): CheckoutSession
    {
        Stripe::setApiKey($this->getSecret());
        // Anchored on its start with nothing prorated, so Stripe announces the date and charges nothing before; a trial would be announced as free days, and is kept for time already paid, Stripe refusing an anchor past the first period
        $deferral = match (true) {
            null === $request->startsAt => [],
            $request->prepaid => ['trial_end' => $request->startsAt->getTimestamp()],
            default => ['billing_cycle_anchor' => $request->startsAt->getTimestamp(), 'proration_behavior' => 'none'],
        };
        $checkoutSession = StripeSession::create([
            'mode' => 'subscription',
            'line_items' => [[
                'price_data' => [
                    'currency' => $request->currency,
                    'product_data' => ['name' => $request->name],
                    'unit_amount' => $request->amount,
                    'recurring' => ['interval' => $request->interval->value],
                ],
                'quantity' => 1,
            ]],
            'success_url' => $this->returnUrl($request->successUrl),
            'cancel_url' => $request->cancelUrl,
            'customer_email' => $request->email,
            'subscription_data' => ['metadata' => $request->metadata] + $deferral,
            'metadata' => $request->metadata,
            // The start was worked out for a contract signed now, not for a page paid the next day
        ] + ([] !== $deferral ? ['expires_at' => time() + self::DEFERRED_CHECKOUT_SECONDS] : []));

        return new CheckoutSession($checkoutSession->url, $checkoutSession->id);
    }

    // The subscription an event is about, read back from Stripe as it stands now, with the period paid when the event is a payment. Events of no subscription are readNotification()'s
    public function readSubscriptionNotification(Request $request): ?SubscriptionNotification
    {
        $event = $this->event($request);
        if (null === $event) {
            return null;
        }

        $subscriptionId = $this->subscriptionReader->subscriptionIdOf($event->type, $event->data->object);
        if (null === $subscriptionId) {
            return null;
        }

        Stripe::setApiKey($this->getSecret());
        $state = $this->subscriptionReader->state(StripeSubscription::retrieve($subscriptionId));
        $charge = 'invoice.paid' === $event->type ? $this->invoiceCharge((string) $event->data->object['id']) : null;

        return new SubscriptionNotification($state, $charge, 'invoice.payment_failed' === $event->type);
    }

    // The member coming back from Checkout, whose session is asked to Stripe. A completed session is enough, one whose first charge is put off being paid nothing yet: the subscription's own status says what it opens
    public function readSubscriptionReturn(Request $request): ?SubscriptionNotification
    {
        $sessionId = $request->query->all()['session_id'] ?? null;
        if (!\is_string($sessionId) || 1 !== preg_match('/^cs_\w+$/D', $sessionId)) {
            return null;
        }

        Stripe::setApiKey($this->getSecret());
        $session = StripeSession::retrieve($sessionId);
        $subscriptionId = $this->subscriptionReader->subscriptionIdOf('checkout.session.completed', $session);
        if (null === $subscriptionId || 'complete' !== $session->status) {
            return null;
        }

        $invoice = $session->invoice;

        return new SubscriptionNotification(
            $this->subscriptionReader->state(StripeSubscription::retrieve($subscriptionId)),
            \is_string($invoice) ? $this->invoiceCharge($invoice) : null,
        );
    }

    // The period an invoice paid, read with its payments, which carry the payment intent a refund will name
    private function invoiceCharge(string $invoiceId): ?SubscriptionCharge
    {
        return $this->subscriptionReader->charge(StripeInvoice::retrieve(['id' => $invoiceId, 'expand' => ['payments']]));
    }

    // Stripe swaps {CHECKOUT_SESSION_ID} for the real id when it sends the customer back, which is what a return is looked up with - the url alone says nothing about whether it was paid
    private function returnUrl(string $successUrl): string
    {
        return $successUrl . (str_contains($successUrl, '?') ? '&' : '?') . 'session_id={CHECKOUT_SESSION_ID}';
    }

    // Stops the renewal at the end of the period paid, or ends the subscription at once - what an account deleted asks for
    public function cancelSubscription(string $subscriptionId, bool $atPeriodEnd = true): SubscriptionState
    {
        Stripe::setApiKey($this->getSecret());
        $subscription = $atPeriodEnd
            ? StripeSubscription::update($subscriptionId, ['cancel_at_period_end' => true])
            : StripeSubscription::retrieve($subscriptionId)->cancel();

        return $this->subscriptionReader->state($subscription);
    }

    // The subscription read back from Stripe
    public function readSubscription(string $subscriptionId): SubscriptionState
    {
        Stripe::setApiKey($this->getSecret());

        return $this->subscriptionReader->state(StripeSubscription::retrieve($subscriptionId));
    }

    // Stripe puts a charge off by a trial, whose end is the next one: the period paid is neither billed again nor credited
    public function postponeSubscription(string $subscriptionId, int $chargeAt, array $metadata): SubscriptionState
    {
        Stripe::setApiKey($this->getSecret());

        return $this->subscriptionReader->state(StripeSubscription::update($subscriptionId, [
            'trial_end' => $chargeAt,
            'proration_behavior' => 'none',
            'metadata' => $metadata,
        ]));
    }

    // What the change would charge now, read from the invoice Stripe would write: a period of another length starts a new one, billed whole, where the same length only charges the difference
    public function previewSubscriptionChange(string $subscriptionId, SubscriptionChangeRequest $request): int
    {
        Stripe::setApiKey($this->getSecret());
        $subscription = StripeSubscription::retrieve($subscriptionId);
        $item = $this->subscriptionReader->item($subscription);

        // Priced on the product already subscribed to, a preview creating nothing at Stripe
        $invoice = StripeInvoice::createPreview([
            'customer' => $this->subscriptionReader->state($subscription)->customerId,
            'subscription' => $subscriptionId,
            'subscription_details' => [
                'items' => [$this->changedItem($item->id, $item->product, $request)],
                'proration_behavior' => 'always_invoice',
            ],
        ]);

        return $this->subscriptionReader->changeAmount($invoice, $item->interval !== $request->interval->value);
    }

    // Moves the subscription's item to the new price, the difference invoiced at once and the change refused by Stripe when its charge fails
    public function changeSubscription(string $subscriptionId, SubscriptionChangeRequest $request): SubscriptionState
    {
        Stripe::setApiKey($this->getSecret());
        $item = $this->subscriptionReader->item(StripeSubscription::retrieve($subscriptionId));

        // A product of its own, an update taking no inline one: renaming the current one would rename what was credited too
        $product = StripeProduct::create(['name' => $request->name]);

        // Time already paid is moved along with the price, Stripe charging nothing before its end
        $billing = null === $request->chargeAt ? ['proration_behavior' => 'always_invoice'] : ['trial_end' => $request->chargeAt, 'proration_behavior' => 'none'];

        return $this->subscriptionReader->state(StripeSubscription::update($subscriptionId, [
            'items' => [$this->changedItem($item->id, $product->id, $request)],
            'payment_behavior' => 'error_if_incomplete',
            'cancel_at_period_end' => false,
            'metadata' => $request->metadata,
        ] + $billing));
    }

    // The subscription's item at its new price, named by its id so Stripe replaces it rather than adding a second one
    /** @return array<string, mixed> */
    private function changedItem(string $itemId, string $productId, SubscriptionChangeRequest $request): array
    {
        return [
            'id' => $itemId,
            'price_data' => [
                'currency' => $request->currency,
                'product' => $productId,
                'unit_amount' => $request->amount,
                'recurring' => ['interval' => $request->interval->value],
            ],
            'quantity' => 1,
        ];
    }

    // Stripe's customer portal, configured in its dashboard: the card, the past charges, the cancellation
    public function createCustomerPortalUrl(string $customerId, string $returnUrl): string
    {
        Stripe::setApiKey($this->getSecret());

        return (string) StripePortalSession::create(['customer' => $customerId, 'return_url' => $returnUrl])->url;
    }

    // The customer coming back from Stripe, whose answer is read off the session the payment keeps: a session id typed in the url, one already paid included, confirms nothing, and one that is not the session kept is refused outright. A kept session the url does not name is the url losing it along the way
    public function readReturn(Request $request, ?string $reference): ?PaymentNotification
    {
        $sessionId = $request->query->get('session_id');
        if (null === $reference || '' === $reference || (\is_string($sessionId) && '' !== $sessionId && $sessionId !== $reference)) {
            return null;
        }

        Stripe::setApiKey($this->getSecret());

        return $this->sessionReader->read(StripeSession::retrieve($reference));
    }

    // The test dashboard and the live one are two distinct spaces at Stripe, and a live payment id is not found in the test one
    public function getTransactionUrl(string $transactionId): ?string
    {
        return 'https://dashboard.stripe.com/' . ($this->testMode->isEnabled() ? 'test/' : '') . 'payments/' . $transactionId;
    }

    // Where Checkout hosts its payment page, the same host in test mode as live: the redirection leaving the basket form lands there, and the site's form-action has to name it. The customer portal a subscription's member is sent to by a form too lives on its own host
    public function getCheckoutDomains(): array
    {
        return ['checkout.stripe.com', 'billing.stripe.com'];
    }

    // Lists a single Checkout Session, which tells a revoked or mistyped key from a well-formed one while asking for nothing the bundle does not already need: a restricted key scoped to Checkout alone answers this, where reading the account would be refused for lack of a permission no payment ever uses
    public function verifyCredentials(): ?string
    {
        if (!$this->isConfigured()) {
            return 'No secret key is set for the ' . ($this->testMode->isEnabled() ? 'test' : 'live') . ' mode';
        }

        try {
            Stripe::setApiKey($this->getSecret());
            StripeSession::all(['limit' => 1]);
        } catch (ApiErrorException $e) {
            return $e->getMessage();
        }

        return null;
    }

    // The event Stripe signed, refused when the signature does not check out. A live site also hears from the endpoint of its test dashboard, whose rehearsals are authentic but concern nothing here: they come back null, so Stripe stops retrying, rather than refused
    private function event(Request $request): ?Event
    {
        try {
            return $this->constructEvent($request, $this->getWebhookSecret());
        } catch (InvalidNotificationException $e) {
            $testSecret = $this->testMode->isEnabled() ? '' : (string) $this->configService->get('stripe-webhook-secret-test');
            if ('' === $testSecret) {
                throw $e;
            }

            $this->constructEvent($request, $testSecret);

            return null;
        }
    }

    // Checks the signature against one secret, refused here when the secret is empty rather than left to the Stripe library, as RevolutGateway does
    private function constructEvent(Request $request, string $secret): Event
    {
        if ('' === $secret) {
            throw new InvalidNotificationException('No webhook signing secret is set');
        }

        try {
            return Webhook::constructEvent($request->getContent(), (string) $request->headers->get('stripe-signature'), $secret);
        } catch (SignatureVerificationException | \UnexpectedValueException $e) {
            throw new InvalidNotificationException($e->getMessage(), 0, $e);
        }
    }

    private function getSecret(): string
    {
        return (string) $this->configService->get($this->testMode->isEnabled() ? 'stripe-secret-test' : 'stripe-secret');
    }

    private function getWebhookSecret(): string
    {
        return (string) $this->configService->get($this->testMode->isEnabled() ? 'stripe-webhook-secret-test' : 'stripe-webhook-secret');
    }
}
