<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Gateway;

use c975L\PaymentBundle\Exception\InvalidNotificationException;
use c975L\PaymentBundle\Gateway\StripeGateway;
use c975L\PaymentBundle\Gateway\StripeSubscriptionReader;
use PHPUnit\Framework\TestCase;

// What a Stripe subscription and the invoices it pays come down to, decided on the objects alone
class StripeSubscriptionReaderTest extends TestCase
{
    // The subscription each kind of event is about, none for a basket's checkout or a charge
    public function testTheSubscriptionAnEventIsAbout(): void
    {
        $reader = new StripeSubscriptionReader();

        $this->assertSame('sub_1', $reader->subscriptionIdOf('checkout.session.completed', ['mode' => 'subscription', 'subscription' => 'sub_1']));
        $this->assertNull($reader->subscriptionIdOf('checkout.session.completed', ['mode' => 'payment', 'payment_intent' => 'pi_1']));
        $this->assertSame('sub_1', $reader->subscriptionIdOf('customer.subscription.updated', ['id' => 'sub_1']));
        $this->assertSame('sub_1', $reader->subscriptionIdOf('invoice.paid', ['parent' => ['subscription_details' => ['subscription' => 'sub_1']]]));
        $this->assertSame('sub_1', $reader->subscriptionIdOf('invoice.paid', ['parent' => ['subscription_details' => ['subscription' => ['id' => 'sub_1']]]]));
        // An endpoint still on an API older than 2025-03-31 sends it at the top of the invoice
        $this->assertSame('sub_1', $reader->subscriptionIdOf('invoice.paid', ['parent' => null, 'subscription' => 'sub_1']));
        $this->assertNull($reader->subscriptionIdOf('invoice.paid', ['parent' => null]));
        $this->assertNull($reader->subscriptionIdOf('charge.refunded', ['payment_intent' => 'pi_1']));
    }

    // The state as it stands, the period end read on the item and the stop at period end on either field
    public function testTheStateOfASubscription(): void
    {
        $state = new StripeSubscriptionReader()->state([
            'id' => 'sub_1',
            'customer' => 'cus_1',
            'status' => 'active',
            'cancel_at_period_end' => false,
            'cancel_at' => 1800000000,
            'items' => ['data' => [['current_period_end' => 1800000000]]],
            'metadata' => ['offer' => 'item-1', 'interval' => 'month'],
        ]);

        $this->assertSame(StripeGateway::SLUG, $state->gateway);
        $this->assertSame('cus_1', $state->customerId);
        $this->assertSame(1800000000, $state->periodEnd);
        $this->assertTrue($state->cancelAtPeriodEnd);
        $this->assertSame(['offer' => 'item-1', 'interval' => 'month'], $state->metadata);
    }

    // A subscription naming no customer cannot be told apart from another's
    public function testASubscriptionWithoutACustomerIsRefused(): void
    {
        $this->expectException(InvalidNotificationException::class);

        new StripeSubscriptionReader()->state(['id' => 'sub_1', 'status' => 'active']);
    }

    // The period paid carries the payment intent a refund will name, through the invoice's payments
    public function testAPaidInvoiceIsAPeriodCharged(): void
    {
        $charge = new StripeSubscriptionReader()->charge([
            'id' => 'in_1',
            'amount_paid' => 900,
            'currency' => 'eur',
            'lines' => ['data' => [['period' => ['start' => 1700000000, 'end' => 1702592000]]]],
            'payments' => ['data' => [['status' => 'paid', 'payment' => ['payment_intent' => 'pi_1']]]],
        ]);

        $this->assertSame('in_1', $charge?->reference);
        $this->assertSame('pi_1', $charge?->transactionId);
        $this->assertSame(900, $charge?->amount);
        $this->assertSame('EUR', $charge?->currency);
        $this->assertSame(1702592000, $charge?->periodEnd);
    }

    // An invoice of nothing, such as a free trial's, records no order
    public function testAnInvoiceOfNothingIsNoCharge(): void
    {
        $this->assertNull(new StripeSubscriptionReader()->charge(['id' => 'in_1', 'amount_paid' => 0]));
    }

    // A paid invoice without a payment intent leaves nothing a refund could find
    public function testAPaidInvoiceWithoutAPaymentIntentIsRefused(): void
    {
        $this->expectException(InvalidNotificationException::class);

        new StripeSubscriptionReader()->charge(['id' => 'in_1', 'amount_paid' => 900, 'payments' => ['data' => []]]);
    }

    // A change of offer lists the time given back first: the period paid is the one running furthest
    public function testTheInvoiceOfAChangeNamesTheNewPeriod(): void
    {
        $charge = new StripeSubscriptionReader()->charge([
            'id' => 'in_1',
            'amount_paid' => 600,
            'currency' => 'eur',
            'lines' => ['data' => [['period' => ['start' => 1700000000, 'end' => 1702592000]], ['period' => ['start' => 1700000000, 'end' => 1731536000]]]],
            'payments' => ['data' => [['status' => 'paid', 'payment' => ['payment_intent' => 'pi_1']]]],
        ]);

        $this->assertSame(1731536000, $charge?->periodEnd);
    }

    // The item a subscription bills, its product expanded or not
    public function testTheItemOfASubscription(): void
    {
        foreach (['prod_1', ['id' => 'prod_1']] as $product) {
            $item = new StripeSubscriptionReader()->item(['items' => ['data' => [['id' => 'si_1', 'price' => ['product' => $product, 'recurring' => ['interval' => 'month']]]]]]);

            $this->assertSame(['si_1', 'prod_1', 'month'], [$item->id, $item->product, $item->interval]);
        }
    }

    // A subscription billing nothing has no item to move
    public function testASubscriptionWithoutAnItemIsRefused(): void
    {
        $this->expectException(InvalidNotificationException::class);

        new StripeSubscriptionReader()->item(['items' => ['data' => []]]);
    }

    // On the same period the next renewal is left out, a period of another length is billed whole
    public function testWhatAChangeChargesNow(): void
    {
        $invoice = ['lines' => ['data' => [
            ['amount' => -300, 'parent' => ['subscription_item_details' => ['proration' => true]]],
            ['amount' => 500, 'parent' => ['subscription_item_details' => ['proration' => true]]],
            ['amount' => 6000, 'parent' => ['subscription_item_details' => ['proration' => false]]],
        ]]];

        $this->assertSame(200, new StripeSubscriptionReader()->changeAmount($invoice, false));
        $this->assertSame(6200, new StripeSubscriptionReader()->changeAmount($invoice, true));
    }
}
