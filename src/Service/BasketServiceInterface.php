<?php

/*
 * (c) 2025: 975L <contact@975l.com>
 * (c) 2025: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Service;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\PaymentBundle\Contract\CheckoutSession;
use c975L\PaymentBundle\Contract\PaymentNotification;
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Exception\BasketNotOrderableException;
use c975L\PaymentBundle\Exception\PaymentUnavailableException;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

interface BasketServiceInterface
{
    // Adds the {id, quantity, type} of the JSON body to the session's basket, creating it if needed: a negative quantity decrements, 0 removes the line, a line its provider flags digital stays at 1
    /**
     * @return array{error: string}|array{basket: array<string, mixed>} the translated refusal from the
     *                                                                  provider's validateAddition(), or the updated basket
     *
     * @throws \Exception              when no item matches the submitted id
     * @throws BadRequestHttpException when the body cannot be read, or carries no id, quantity and known type
     */
    public function addItem(Request $request): array;

    /**
     * Applies the one code the basket page asks for - a promotional code or a gift card, told apart by the service.
     *
     * @return array{basket?: array<string, mixed>, error?: string} the refused reason, translated, or the basket as it now stands
     *
     * @throws BadRequestHttpException when the body cannot be read
     */
    public function applyCode(Request $request): array;

    /**
     * Takes that code back off the basket.
     *
     * @return array{basket?: array<string, mixed>}
     */
    public function removeCode(): array;

    // Creates an empty basket and stores its id in the session.
    public function create(): Basket;

    // Builds the checkout form (delivery address, options) bound to $basket.
    public function createForm(string $name, Basket $basket): FormInterface;

    // Records the Payment row for the basket being validated.
    public function createPayment(?string $gatewayReference = null): void;

    /**
     * Opens a checkout session with the active payment provider for the current basket, one line per
     * basket entry plus one for the shipping when there is any.
     *
     * @return CheckoutSession the url to redirect the customer to, and what the provider calls that checkout by
     */
    public function createCheckout(?string $successUrl = null): CheckoutSession;

    /**
     * Deletes the whole basket and clears it from the session; an order the session still names stays, the session only letting go of it.
     *
     * @return array{total: int, quantity: int} always zeroed, for the front-end to reset its counters
     */
    public function delete(): array;

    // Calls off the checkout a basket about to be deleted still has open and gives its code back; false when that checkout turns out to be paid, the order then being settled and to be kept
    public function callOffCheckout(Basket $basket): bool;

    /**
     * Removes one line from the basket, the request body carrying {id, type}.
     *
     * @return array{basket: array<string, mixed>}|array{} same shape as getJson()
     *
     * @throws BadRequestHttpException when the body cannot be read, or carries no id and type
     */
    public function deleteItem(Request $request): array;

    // Generates the token guarding the "basket paid" url against being guessed from an order number.
    public function generateSecurityToken(): string;

    // The session's current basket, or null when there is none.
    public function get(): ?Basket;

    /**
     * The current basket as the front-end consumes it.
     *
     * @return array{basket: array<string, mixed>}|array{} an empty array when there is no basket at all
     */
    public function getJson(): array;

    // Applies a provider's notification from the webhook: a payment settles and delivers its basket, a full refund or a lost chargeback takes it back (see BasketRefundService), and what names no known basket or the wrong amount is logged and dropped rather than replayed for days
    public function applyNotification(PaymentNotification $notification): void;

    /**
     * Marks the basket's items of that kind as shipped and emails the customer their tracking number.
     *
     * @param string $number the basket's own order number
     * @param string $type   the item kind being shipped
     */
    public function itemsShipped(string $number, string $type): Basket;

    /**
     * Recomputes the basket's totals, VAT and shipping from its current lines.
     *
     * The lines themselves are read again off their providers first, as long as the basket has not been validated:
     * a basket sits for days, and it is charged at the price it is showing today, not at the one that stood when it
     * was filled. An order's lines are never touched again.
     */
    public function updateTotals(): void;

    /**
     * Validates the basket, assigns it an order number and a security token, and lets each item kind's
     * provider stash its own pre-payment data.
     *
     * @return string the absolute url to send the customer to - the provider's checkout page, or straight
     *                to the "paid" page when the total is zero and no payment is needed
     *
     * @throws BasketNotOrderableException when a provider says its own entries can no longer be ordered as the
     *                                     basket holds them - the basket is left untouched - when a line holds less
     *                                     than one, when its code no longer holds, or when it is an order already
     * @throws PaymentUnavailableException when the basket is to be charged and the active gateway holds no
     *                                     usable key - the basket is left untouched
     */
    public function validate(Request $request, bool $forSharing = false): string;

    /**
     * Opens the checkout of an order somebody else is settling, and hands back the page to send them to.
     *
     * @throws PaymentUnavailableException when the order is not waiting for a payment, or no gateway can take one
     */
    public function payShared(Basket $basket): string;

    /**
     * Writes the order a payment link stands for, and hands back the address to send whoever is going to settle it.
     *
     * The same frozen order payShared() charges, its single line typed by the shop instead of read from a
     * catalogue - a deposit, a repair, an invoice settled online. The e-mail is required: the confirmation is what
     * tells the customer their payment went through, and its blind copy is what tells the shop.
     *
     * @param string      $label       what the line is called, on the payer's page as at the provider
     * @param int         $amount      in the currency's smallest unit (cents), VAT included as every basket amount is
     * @param string      $email       whoever the link is sent to, the address the confirmation goes to
     * @param string|null $description shown under the label on the payer's page, when there is more to say
     *
     * @return string the absolute url of the payer's page, in its short form - a link sent by text message has
     *                160 characters to live in (see BasketController::shortPay())
     *
     * @throws \InvalidArgumentException   when the amount is not worth charging
     * @throws PaymentUnavailableException when the active gateway holds no usable key - nothing is written
     */
    public function createPaymentLink(string $label, int $amount, string $email, ?string $description = null): string;

    /**
     * Writes a frozen order of one line, sold by a page of the site rather than through the basket: a sum the member types, a day they pick.
     *
     * The visitor's own basket is left alone. The line is built by the provider of its kind, whose
     * onBasketPaid() delivers it as any other. No delivery is charged nor any address asked: nothing to ship is sold this way.
     *
     * @param string             $kind      the kind of the BasketItemProviderInterface selling it
     * @param object             $item      what that provider's toBasketData() reads
     * @param string             $email     the address the confirmation goes to
     * @param UserInterface|null $user      the member paying, whose order history lists it once paid
     * @param string|null        $returnUrl absolute url of the site's own page the payer comes back to, paid or not
     *
     * @return string the absolute url of the page showing the order and its payment button
     *
     * @throws \InvalidArgumentException   when the line is worth nothing
     * @throws PaymentUnavailableException when no gateway holds a usable key - nothing is written
     */
    public function createOrder(string $kind, object $item, string $email, ?UserInterface $user = null, ?string $returnUrl = null): string;

    /**
     * Delivers a validated basket whose payment is settled - every provider's own post-payment effects, then the
     * confirmation email.
     *
     * Does nothing when the basket is not "validated", and nothing when it has something to pay and no payment
     * recorded as finished: the url the customer returns on is handed to them before they pay, and proves nothing.
     *
     * A code that no longer covers what it took off, or a provider that throws, leaves the order "validated" with its
     * payment finished (see Basket::isChargedUndelivered()): flagged for the shop and delivered by the next attempt.
     *
     * @throws \Throwable whatever the provider threw, the webhook answering 500 so the payment provider replays
     */
    public function paid(Basket $basket): void;

    /**
     * Confirms the customer's return to the site with the provider itself, then delivers the basket.
     *
     * The webhook confirms the same payment on its own, so this only shortens the wait for the customer standing
     * in front of the page; a provider that cannot be reached leaves the basket for the webhook to settle.
     */
    public function confirmReturn(Basket $basket, Request $request): void;
}
