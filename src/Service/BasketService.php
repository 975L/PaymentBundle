<?php

/*
 * (c) 2025: 975L <contact@975l.com>
 * (c) 2025: Laurent Marquet <laurent.marquet@laposte.net>
 */

namespace c975L\PaymentBundle\Service;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Contract\BasketItemProviderInterface;
use c975L\PaymentBundle\Contract\BasketLine;
use c975L\PaymentBundle\Contract\CheckoutRequest;
use c975L\PaymentBundle\Contract\CheckoutSession;
use c975L\PaymentBundle\Contract\ExpirableGatewayInterface;
use c975L\PaymentBundle\Contract\PaymentGatewayInterface;
use c975L\PaymentBundle\Contract\PaymentLinkItem;
use c975L\PaymentBundle\Contract\PaymentNotification;
use c975L\PaymentBundle\Contract\ReturnAwareGatewayInterface;
use c975L\PaymentBundle\Contract\SubscriptionCharge;
use c975L\PaymentBundle\Contract\SubscriptionPeriod;
use c975L\PaymentBundle\Contract\WeighableBasketItemProviderInterface;
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Entity\Payment;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\BasketStatus;
use c975L\PaymentBundle\Enum\PaymentEvent;
use c975L\PaymentBundle\Exception\BasketNotOrderableException;
use c975L\PaymentBundle\Exception\PaymentUnavailableException;
use c975L\PaymentBundle\Form\PaymentFormFactoryInterface;
use c975L\PaymentBundle\Message\ConfirmOrderMessage;
use c975L\PaymentBundle\Message\GiftCardRecipientMessage;
use c975L\PaymentBundle\Message\ItemsShippedMessage;
use c975L\PaymentBundle\Message\ShopOrderMessage;
use c975L\PaymentBundle\Provider\PaymentLinkItemProvider;
use c975L\PaymentBundle\Provider\SubscriptionItemProvider;
use c975L\PaymentBundle\Registry\BasketItemProviderRegistry;
use c975L\PaymentBundle\Registry\PaymentGatewayRegistry;
use c975L\PaymentBundle\Repository\BasketRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class BasketService implements BasketServiceInterface
{
    // The most one line holds: far past any real order, and within the smallint the providers' stock columns count in
    public const int MAX_LINE_QUANTITY = 9999;

    private $basket;
    private $user;

    // The provider this order is being charged with, resolved once per run: the checkout is opened with it and the payment row records it, so what the customer picked cannot drift from what they are sent to
    private ?PaymentGatewayInterface $gateway = null;

    public function __construct(
        private readonly BasketRepository $basketRepository,
        private readonly ConfigServiceInterface $configService,
        private readonly EntityManagerInterface $entityManager,
        private readonly RequestStack $requestStack,
        private readonly PaymentFormFactoryInterface $paymentFormFactory,
        private readonly TranslatorInterface $translator,
        private readonly MessageBusInterface $messageBus,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly LoggerInterface $logger,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly BasketItemProviderRegistry $itemProviderRegistry,
        private readonly PaymentGatewayRegistry $gatewayRegistry,
        private readonly PaymentTestModeInterface $testMode,
        private readonly BasketCodeService $basketCodeService,
        private readonly VatCalculator $vatCalculator,
        private readonly InvoiceService $invoiceService,
        private readonly ShippingRateResolverInterface $shippingRateResolver,
        private readonly BasketRefundService $refundService,
    ) {
        $this->getUser();
    }

    // Takes the business details of the user's last business order, so a company buying again types nothing - left untouched in the form, a buyer ordering for themselves this time just empties the company
    private function prefillBusiness(Basket $basket): void
    {
        $last = null !== $this->user ? $this->basketRepository->findLastBusinessByUser($this->user) : null;
        if (null === $last) {
            return;
        }

        $basket
            ->setCompany($last->getCompany())
            ->setVatNumber($last->getVatNumber())
            ->setAddress($last->getAddress())
            ->setZip($last->getZip())
            ->setCity($last->getCity())
            ->setCountry($last->getCountry());
    }

    // Creates basket
    public function create(): Basket
    {
        $basket = new Basket();
        $basket->setTotal(0);
        $basket->setQuantity(0);
        $basket->setCurrency($this->configService->get('shop-currency'));
        $basket->setShipping(0);
        $basket->setCreation(new \DateTimeImmutable());
        $basket->setModification(new \DateTimeImmutable());
        $basket->setStatus(BasketStatus::New);
        $basket->setUser($this->user);
        $this->prefillBusiness($basket);
        // Posed at creation and not at validation like the two other tokens: this one is what gets the basket back to a visitor whose session has been recycled, which happens long before they order anything
        $basket->setRecoveryToken($this->generateSecurityToken());

        $this->entityManager->persist($basket);
        $this->entityManager->flush();
        $this->session()?->set('basket', $basket->getId());

        return $basket;
    }

    // Deletes basket
    public function delete(): array
    {
        $this->basket = $this->get();

        // An order is the shop's record, a charged one included: the visitor lets go of it and the row stays. A checkout still open goes back to being a basket on the way out, so its code is given back and its session called off
        if (null !== $this->basket && !$this->basket->isOrder() && $this->reopen($this->basket)) {
            $this->entityManager->remove($this->basket);
            $this->entityManager->flush();
        }

        $this->session()?->remove('basket');

        return [
            'total' => 0,
            'quantity' => 0,
        ];
    }

    // The visitor's session, read at each call since the service can be built before any request has one
    private function session(): ?SessionInterface
    {
        try {
            return $this->requestStack->getSession();
        } catch (SessionNotFoundException) {
            return null;
        }
    }

    // Returns current basket
    public function get(): ?Basket
    {
        $id = $this->session()?->get('basket');

        return null === $id ? null : $this->basketRepository->find($id);
    }

    // Gets total and quantity
    public function getJson(): array
    {
        $this->basket = $this->get();

        return null === $this->basket ? [] : $this->payload();
    }

    // What every answer of this service hands the basket page: the basket as it stands, and the VAT it carries, which is read back from the lines rather than kept in a column of its own (see VatCalculator)
    /**
     * @return array{basket: array<string, mixed>}
     */
    private function payload(): array
    {
        return ['basket' => $this->basket->toArray() + [
            'vat' => $this->vatCalculator->breakdown($this->basket)['amount'],
            // The weight alone: a country outside the grid is said at the checkout, in its own words
            'shippingTooHeavy' => $this->tooHeavy() && $this->shippingRateResolver->shipsTo($this->country()),
        ]];
    }

    // Updates total
    public function updateTotals(): void
    {
        $shippingFree = $this->configService->get('shop-shipping-free');

        // Read again before anything is counted, so what is summed below is what the catalogue says today
        $this->refreshItems();

        $items = $this->basket->getItems();

        $total = 0;
        $quantity = 0;
        $contentFlags = 0;
        // What of the basket is money bought in advance, which a promotional code is never taken off (see Basket::CONTENT_FLAG_GIFT_CARD)
        $giftCardTotal = 0;

        foreach ($items as $type => $item) {
            $provider = $this->itemProviderRegistry->get($type);

            foreach ($item as $itemContent) {
                $total += $itemContent['total'];
                $quantity += $itemContent['quantity'];
                $flags = $provider->getContentFlags($itemContent);
                $contentFlags |= $flags;

                if (($flags & Basket::CONTENT_FLAG_GIFT_CARD) > 0) {
                    $giftCardTotal += $itemContent['total'];
                }
            }
        }

        $this->basket->setContentFlags($contentFlags);
        $this->basket->setTotal($total);

        // Shipping only for physical items, weighed against what the basket holds and not what is paid: a code must not cost the customer the free shipping they had earned
        // A threshold left unset is no threshold at all, and no longer "free from zero": read as an amount it made "$total < null" false on every basket, so a shop that had not set one was charging no delivery whatever its rate said - which the grid would have inherited, written in full and applied to nobody
        $requiresShipping = ($contentFlags & Basket::FLAG_NEEDS_SHIPPING) > 0;
        $freeFrom = (int) $shippingFree;
        $applyShipping = $requiresShipping && (0 === $freeFrom || $total < $freeFrom);
        $this->basket->setShipping($applyShipping ? $this->shipping($this->weight()) : 0);
        $this->basket->setQuantity($quantity);

        // Read again on every change of the basket rather than kept as it was resolved: removing an article can take the basket under a code's minimum, and a card is worth what is left on it today
        $this->refreshCode($giftCardTotal);
    }

    // What the grid charges to post this parcel, nothing when it says nothing: priced on the shop's default country until validate() runs again with the address bound
    private function shipping(int $weight): int
    {
        return $this->shippingRateResolver->resolve($this->country(), $weight) ?? 0;
    }

    // What the parcel weighs, in grams - only the providers that say so contribute, the others leaving it where it stands (see WeighableBasketItemProviderInterface)
    private function weight(): int
    {
        $weight = 0;

        foreach ($this->basket->getItems() as $type => $item) {
            $provider = $this->itemProviderRegistry->get($type);
            if (!$provider instanceof WeighableBasketItemProviderInterface) {
                continue;
            }

            foreach ($item as $itemContent) {
                $weight += $provider->getWeight($itemContent) ?? 0;
            }
        }

        return $weight;
    }

    // Whether the grid stops short of this parcel, free shipping or not: a carrier that does not take it does not take it because the basket is large. Read on the basket page as on validate(), the json the page loads with never running updateTotals()
    private function tooHeavy(): bool
    {
        return ($this->basket->getContentFlags() & Basket::FLAG_NEEDS_SHIPPING) > 0
            && $this->shippingRateResolver->exceeds($this->country(), $this->weight());
    }

    // The country the parcel goes to, the shop's default one until the address is given
    private function country(): ?string
    {
        $country = $this->basket->getCountry() ?: $this->configService->get('shop-shipping-country');

        return \is_string($country) ? $country : null;
    }

    /**
     * Reads the lines again off their own providers, while the basket is still a basket.
     *
     * A basket sits for days, and what it says an article costs, is called or looks like has to be what the catalogue
     * says today - the customer is charged the price they are shown, not the one that stood the evening they filled it.
     *
     * The snapshot only stops moving when validate() numbers the order: freezing a line is an event, and not the state
     * it is born in (see the frozen "discountCode" and "invoiceNumber" the same order carries).
     */
    private function refreshItems(): void
    {
        // Nothing is read again once the order is numbered: what it holds is what was sold, and what its invoice and its emails still read years later
        if (BasketStatus::New !== $this->basket->getStatus()) {
            return;
        }

        $items = $this->basket->getItems();

        foreach ($items as $type => $itemsOfThisKind) {
            $provider = $this->itemProviderRegistry->get($type);

            foreach ($itemsOfThisKind as $id => $itemContent) {
                $item = $provider->findItem($id);

                // A line whose provider resolves nothing is left exactly as it stands: a payment link is minted once and never found again (see PaymentLinkItemProvider::findItem()), and saying whether an article ran out is validateCheckout()'s job at the checkout, not this pass's
                if (null === $item) {
                    continue;
                }

                // Union rather than assignment: the fresh line wins on every key it holds, and whatever a provider keeps beside the documented shape - an engraving, an option chosen at the time - survives a refresh it knows nothing about
                $items[$type][$id] = $this->line($provider, $item, $itemContent['quantity']) + $itemContent;
            }
        }

        $this->basket->setItems($items);
    }

    // The one place a line is built, so the shape it was written in is written down with it and no caller has to remember to (see BasketLine::VERSION). It also says whether it is digital, as its provider flags it, for the basket page to offer no "+" on what is held once (see Basket:AddOneButton)
    private function line(BasketItemProviderInterface $provider, object $item, int $quantity): array
    {
        $line = $provider->toBasketData($item, $quantity);
        $line['item']['digital'] = 0 !== ($provider->getContentFlags($line) & Basket::CONTENT_FLAG_DIGITAL);

        return BasketLine::stamp($line);
    }

    /**
     * Re-resolves the code the basket is carrying, and drops it when it no longer applies.
     *
     * Silent on purpose: this runs on every add and every removal, where the customer is looking at the basket and not at a form they just submitted. The line simply disappears from the totals - BasketController::applyCode() is where a refusal is spelled out, because that is where one was asked for.
     */
    private function refreshCode(int $giftCardTotal): void
    {
        $code = $this->basket->getDiscountCode();

        if (null === $code) {
            return;
        }

        $this->basketCodeService->apply($this->basket, $this->basketCodeService->resolveForBasket($code, $this->basket, $giftCardTotal));
    }

    // What of the basket a promotional code is never taken off, for whoever needs it outside updateTotals() - the same rule read from the same providers
    public function giftCardTotal(?Basket $basket = null): int
    {
        $basket ??= $this->basket;
        $giftCardTotal = 0;

        foreach ($basket->getItems() as $type => $itemsOfThisKind) {
            $provider = $this->itemProviderRegistry->get($type);

            foreach ($itemsOfThisKind as $itemContent) {
                if (($provider->getContentFlags($itemContent) & Basket::CONTENT_FLAG_GIFT_CARD) > 0) {
                    $giftCardTotal += $itemContent['total'];
                }
            }
        }

        return $giftCardTotal;
    }

    // The code was last read when the basket was last touched, which can be days ago: one deactivated, expired or drained since then must not still be lowering what this order is charged. Dropped from the basket and refused rather than dropped silently, the customer having clicked "pay" on a total they were shown - and dropped first, so the basket they come back to says the true price instead of refusing again forever
    private function assertCodeStillHolds(): void
    {
        $code = $this->basket->getDiscountCode();
        if (null === $code) {
            return;
        }

        $resolution = $this->basketCodeService->resolveForBasket($code, $this->basket, $this->giftCardTotal());
        if ($resolution['amount'] === $this->basket->getDiscountAmount()) {
            return;
        }

        $this->basketCodeService->apply($this->basket, $resolution);
        $this->entityManager->flush();

        throw new BasketNotOrderableException($resolution['error'] ?? $this->translator->trans('error.code_changed', [], 'payment'));
    }

    // Whether every line holds at least one of what it sells, whatever its provider: addItem() opens none below that, which leaves the baskets stored before it did
    private function holdsOnlyWholeLines(Basket $basket): bool
    {
        foreach ($basket->getItems() as $itemsOfThisKind) {
            foreach ($itemsOfThisKind as $itemContent) {
                if ((int) ($itemContent['quantity'] ?? 0) < 1) {
                    return false;
                }
            }
        }

        return true;
    }

    // Asked first, and for the same reason as the gateway: a basket holding something that ran out, was withdrawn or was taken offline while it sat there takes no order at all, rather than being numbered and charged for what cannot be delivered. Every path of validate() is behind it, the free one included
    private function assertItemsOrderable(): void
    {
        foreach ($this->basket->getItems() as $type => $itemsOfThisKind) {
            // A kind whose bundle has gone could not be delivered, and would leave the order charged for nothing
            try {
                $provider = $this->itemProviderRegistry->get($type);
            } catch (\InvalidArgumentException) {
                throw new BasketNotOrderableException($this->translator->trans('flash.payment_unavailable', [], 'payment'));
            }

            $error = $provider->validateCheckout($this->basket, $itemsOfThisKind);
            if (null !== $error) {
                throw new BasketNotOrderableException($error);
            }
        }
    }

    // What updateTotals() has just written against what the customer was last shown. Flushed before it refuses, so the basket they come back to says the true price instead of refusing again forever - the same rule as assertCodeStillHolds()
    private function assertUnchanged(?int $displayed, ?int $counted, string $error): void
    {
        // Cast: a basket never counted yet carries no shipping at all, which is the same promise as a shipping of zero
        if ((int) $displayed === (int) $counted) {
            return;
        }

        $this->entityManager->flush();

        throw new BasketNotOrderableException($this->translator->trans($error, [], 'payment'));
    }

    // Each provider hands over what it will need back once the basket is delivered, which is kept on the basket rather than in the visitor's session - the webhook that confirms the payment carries no session of theirs. Asked before the free path returns: an order covered in full is delivered just like a paid one, and paid() reads the same data back
    private function collectCheckoutData(Request $request): array
    {
        $requestData = $request->request->all();
        $checkoutData = [];

        foreach ($this->basket->getItems() as $type => $itemsOfThisKind) {
            $handedOver = $this->itemProviderRegistry->get($type)->onBasketValidated($this->basket, $itemsOfThisKind, $requestData);
            if ([] !== $handedOver) {
                $checkoutData[$type] = $handedOver;
            }
        }

        return $checkoutData;
    }

    // Validates basket; $forSharing freezes the numbered order without opening a checkout, returning a link to hand to whoever settles it
    // The code is asserted first, then the items, both before anything is written: a basket refused leaves nothing half-persisted behind
    public function validate(Request $request, bool $forSharing = false): string
    {
        $this->basket = $this->get();

        // An order the session still names, its customer having paid and never come back: the session lets go of it and the visitor starts over, rather than numbering a sale a second time and having it charged or delivered again
        if ($this->basket->isOrder()) {
            $this->session()?->remove('basket');

            throw new BasketNotOrderableException($this->translator->trans('error.already_ordered', [], 'payment'));
        }

        // Refused before anything else is read: quantity 0 is a free order and a negative one a reduced total, and no provider is asked whether it minds
        if (!$this->holdsOnlyWholeLines($this->basket)) {
            throw new BasketNotOrderableException($this->translator->trans('error.quantity_invalid', [], 'payment'));
        }

        // The same order posted again goes back to being a basket first: the checkout it opened is called off and what it held of its code given back, before the code is read against the card. Flushed apart so a refusal below comes back to a basket that says so
        if (BasketStatus::Validated === $this->basket->getStatus()) {
            // Opened in the other payment mode, its checkout may still be paid: the order is kept as it stands and the visitor starts a new basket, never told it is paid
            if ($this->isCheckoutOfTheOtherMode($this->basket)) {
                $this->session()?->remove('basket');

                throw new BasketNotOrderableException($this->translator->trans('error.checkout_other_mode', [], 'payment'));
            }

            // The customer came back from the provider by the browser's back button, having paid: their order is what they are shown, and nothing is opened to charge them again
            if (!$this->reopen($this->basket)) {
                $this->entityManager->flush();

                return $this->paidUrl($this->basket);
            }

            $this->entityManager->flush();
        }

        $this->assertCodeStillHolds();
        $this->assertItemsOrderable();

        // What the customer was last shown, kept before the basket is counted again: the two totals below are compared to these, and not to what the fresh pass writes over them
        $displayedShipping = $this->basket->getShipping();
        $displayedDiscount = $this->basket->getDiscountAmount();

        // Counted again now that the address is bound, and this is the last pass: the coordinates form has just written the country on the basket, and until it did, the delivery was priced on the zone the shop posts to by default. What is charged has to be what the parcel actually costs to where it goes - the status turns to "validated" three lines below, after which refreshItems() lets nothing move again
        $this->updateTotals();

        // Refused rather than posted free: the grid stops short of this parcel, or names no zone for its country, and only the shop can say what it costs. Flushed before it refuses, so the basket they come back to shows the delivery of the country it was refused for - the same rule as assertUnchanged()
        if ($this->tooHeavy()) {
            $this->entityManager->flush();

            throw new BasketNotOrderableException($this->translator->trans($this->shippingRateResolver->shipsTo($this->country()) ? 'error.shipping_too_heavy' : 'error.shipping_unavailable', [], 'payment'));
        }

        // Refused rather than charged silently: the total the customer clicked "pay" on was the one estimated on the shop's default country, and no page of the site ever showed them this one
        $this->assertUnchanged($displayedShipping, $this->basket->getShipping(), 'error.shipping_changed');

        // The same for the promotional code, which updateTotals() has just resolved again: assertCodeStillHolds() reads the totals of before the refresh, so a code falling short only on the fresh ones is caught here
        $this->assertUnchanged($displayedDiscount, $this->basket->getDiscountAmount(), 'error.code_changed');

        // Asked before anything is written, and on what is left to charge: an order covered in full needs no gateway, and a shop able to charge with none leaves the basket as it was rather than half-persisted
        $this->gateway = $this->resolveGateway($request->request->getString('gateway') ?: null);
        if ($this->basket->getPayable() > 0 && null === $this->gateway) {
            throw new PaymentUnavailableException('No payment gateway holds a key');
        }

        $this->claimCode();

        // Whatever stops the order from here on, a checkout the provider refuses to open included, the amount taken just above does not stay taken
        try {
            return $this->freeze($request, $forSharing);
        } catch (\Throwable $exception) {
            $this->basketCodeService->release($this->basket);

            throw $exception;
        }
    }

    // Sets aside what the order uses of its code, the database refusing what another order took first: the code leaves the basket and the customer comes back to the true price, before paying anything
    private function claimCode(): void
    {
        if ($this->basketCodeService->claim($this->basket)) {
            return;
        }

        $this->basketCodeService->clear($this->basket);
        $this->entityManager->flush();

        throw new BasketNotOrderableException($this->translator->trans('error.code_changed', [], 'payment'));
    }

    // Numbers the order and opens its checkout, the basket having passed every check of validate()
    private function freeze(Request $request, bool $forSharing): string
    {
        $this->basket->setStatus(BasketStatus::Validated);
        // The last change this order sees: the nightly pass counts from here how long its checkout has been given up on (see BasketRepository::findStaleClaims())
        $this->basket->setModification(new \DateTimeImmutable());
        // The one moment the customer's own request is here to be asked: everything sent afterwards is sent from somewhere else
        $this->basket->setLocale($this->requestStack->getCurrentRequest()?->getLocale());
        $this->basket->setNumber($this->generateOrderNumber());
        $this->basket->setSecurityToken($this->generateSecurityToken());
        // The mode the checkout is being opened in, kept on the order: the toggle can be flipped back before this one is paid, and it is what tells a rehearsal from a sale afterwards
        $this->basket->setTestMode($this->testMode->isEnabled());
        // The waiver the coordinates form has just made the customer tick, dated as the proof of it; an order shared is waived by whoever pays it (see payShared())
        if (!$forSharing && $this->basket->asksWithdrawalWaiver()) {
            $this->basket->setWithdrawalWaived(new \DateTimeImmutable());
        }
        $this->entityManager->persist($this->basket);

        // Written now, and flushed by whichever path this method leaves through
        $this->basket->setCheckoutData($this->collectCheckoutData($request));

        // Nothing left to pay - the free path, which a code covering the whole order now takes too
        if (0 === $this->basket->getPayable()) {
            $this->entityManager->flush();

            return $this->paidUrl($this->basket);
        }

        // An order somebody else is going to settle opens no checkout here: the payer opens their own when they follow the link (see payShared())
        $checkout = $forSharing ? null : $this->createCheckout();
        if (null !== $checkout) {
            $this->createPayment($checkout->reference);
        }

        if ($forSharing) {
            $this->basket->setShareToken($this->generateSecurityToken());
        }

        $this->entityManager->flush();

        if ($forSharing) {
            // The order stops being the customer's basket: they go on browsing with a new one, and what they shared can no longer be edited under the payer's feet (see reopen(), which only ever touches the basket the session names)
            $this->session()?->remove('basket');

            return $this->urlGenerator->generate(
                'basket_shared',
                [
                    'number' => $this->basket->getNumber(),
                    'securityToken' => $this->basket->getSecurityToken(),
                ],
                $this->urlGenerator::ABSOLUTE_URL
            );
        }

        // Redirects to payment
        return $checkout->url;
    }

    // Where a customer reads their order, once there is nothing left for them to pay
    private function paidUrl(Basket $basket): string
    {
        return $this->urlGenerator->generate(
            'basket_paid',
            [
                'number' => $basket->getNumber(),
                'securityToken' => $basket->getSecurityToken(),
            ],
            $this->urlGenerator::ABSOLUTE_URL
        );
    }

    /**
     * Opens the checkout of an order somebody else is settling, and hands back the page to send them to.
     *
     * The success url is the payer's own and not the customer's: the one the customer gets back shows the delivery page, i.e. the name and the address the order is going to, which is the one thing a gift must not disclose.
     */
    public function payShared(Basket $basket): string
    {
        // Only an order still waiting for its money: one already settled, or one the customer took back to a basket, has nothing to charge
        if (BasketStatus::Validated !== $basket->getStatus() || $basket->isChargedUndelivered() || null === $basket->getShareToken() || $basket->getPayable() <= 0) {
            throw new PaymentUnavailableException('This order is not waiting for a payment');
        }

        // Paid in the mode it was frozen in: a rehearsal order is never charged for real, nor a real one settled with a test card
        if ($basket->isTestMode() !== $this->testMode->isEnabled()) {
            throw new PaymentUnavailableException('This order was placed in the other payment mode');
        }

        // The provider the order was opened with, which is the one the customer chose; the payer is given no choice of their own, and falls back on the shop's default when that provider no longer charges
        $this->gateway = $this->resolveGateway($basket->getPayment()?->getGateway());
        if (null === $this->gateway) {
            throw new PaymentUnavailableException('No payment gateway holds a key');
        }

        $this->basket = $basket;

        // Frozen for days, what it holds may have run out or been withdrawn since: asked again of each provider, as validate() asks it
        try {
            $this->assertItemsOrderable();
        } catch (BasketNotOrderableException $e) {
            throw new PaymentUnavailableException($e->getMessage(), 0, $e);
        }

        // A reminder comes back after the nightly pass let go of the code, which may have been spent since: nobody is charged for an order the code can no longer cover, the money would only be held undelivered
        if (!$this->basketCodeService->claim($basket)) {
            throw new PaymentUnavailableException('The code of this order no longer covers it');
        }

        // The payer is the one contracting, so the waiver is theirs: the page asked for it before calling this (see BasketController::sharedPay())
        if ($basket->asksWithdrawalWaiver()) {
            $basket->setWithdrawalWaived(new \DateTimeImmutable());
        }

        $paidUrl = $this->urlGenerator->generate(
            'basket_shared_paid',
            [
                'number' => $basket->getNumber(),
                'shareToken' => $basket->getShareToken(),
            ],
            $this->urlGenerator::ABSOLUTE_URL
        );

        // A link followed twice opens a second checkout, and the first is called off rather than left payable: two sessions on one order is two charges for it. The first found paid, the payer is done
        if ($this->expireCheckout($basket)) {
            $this->entityManager->flush();

            return $paidUrl;
        }

        $checkout = $this->createCheckout($paidUrl);
        $this->createPayment($checkout->reference);

        $this->entityManager->flush();

        return $checkout->url;
    }

    /**
     * Writes the order a payment link stands for, and hands back the address to send whoever is going to settle it.
     *
     * The same frozen order payShared() charges, with the shop typing the line in place of a catalogue: nothing of
     * the checkout, the webhook, the payment row or the back-office is duplicated for it. It is written here rather
     * than in a service of its own because the numbering, the tokens and what is flushed when all live in this
     * class - three internals a second service would have to be handed.
     */
    public function createPaymentLink(string $label, int $amount, string $email, ?string $description = null): string
    {
        return $this->createOrder(PaymentLinkItemProvider::KIND, new PaymentLinkItem($label, $amount, $description), $email);
    }

    // Writes a frozen order of one line, of the kind a provider sells, and hands back the page it is settled on (see BasketServiceInterface)
    public function createOrder(string $kind, object $item, string $email, ?UserInterface $user = null, ?string $returnUrl = null): string
    {
        // Built by the provider and not here, so the payer's page, the checkout and the confirmation email all read the shape they read for every other kind
        $provider = $this->itemProviderRegistry->get($kind);
        $line = $this->line($provider, $item, 1);
        if ($line['total'] <= 0) {
            throw new \InvalidArgumentException('An order to settle is worth more than nothing');
        }

        // Asked before anything is written, as validate() asks it: a link nobody can open a checkout from is a link nobody can settle. Nobody is standing in front of a basket page to pick a provider here, so the shop's default is what the payer will be sent to
        $this->gateway = $this->resolveGateway(null);
        if (null === $this->gateway) {
            throw new PaymentUnavailableException('No payment gateway holds a key');
        }

        // Written even when null: the key alone tells a line written here from one of the catalogue (see BasketIntegrityHealthCheckProvider)
        $line['returnUrl'] = $returnUrl;

        $basket = new Basket()
            ->setItems([$kind => [$line['item']['id'] => $line]])
            ->setTotal($line['total'])
            ->setQuantity(1)
            // Nothing to ship is sold this way, so no delivery is charged for it whatever the shop's own shipping costs
            ->setShipping(0)
            ->setCurrency((string) $this->configService->get('shop-currency'))
            ->setContentFlags($provider->getContentFlags($line))
            // Already validated: this order is never a basket somebody browses with, and no session names it
            ->setStatus(BasketStatus::Validated)
            ->setNumber($this->generateOrderNumber())
            ->setSecurityToken($this->generateSecurityToken())
            ->setShareToken($this->generateSecurityToken())
            // Written frozen, so stamped here rather than at a checkout it never passes through
            ->setTestMode($this->testMode->isEnabled())
            // Required, unlike on an order taken at the counter: the confirmation e-mail is what tells the customer their payment went through, and its blind copy is what tells the shop
            ->setEmail($email)
            // Nobody for a payment link: the admin writing it is not the customer buying it, and an order filed under their account would show up in their own order history
            ->setUser($user)
            // Stamped from the request writing it, the e-mails that follow being sent from a webhook that knows no language
            ->setLocale($this->requestStack->getCurrentRequest()?->getLocale())
            ->setCreation(new \DateTimeImmutable())
            ->setModification(new \DateTimeImmutable())
        ;

        $this->entityManager->persist($basket);
        $this->entityManager->flush();

        // The short address and not the long one: a payment link is sent by text message as often as by e-mail, and the number in the long address names nothing the token does not (see BasketController::shortPay())
        return $this->urlGenerator->generate(
            'basket_short_pay',
            ['shareToken' => $basket->getShareToken()],
            $this->urlGenerator::ABSOLUTE_URL
        );
    }

    // Records one period of a subscription paid as an order of its own, numbered, invoiced and confirmed like any other, a refund naming the same transaction finding it back. Written here beside createPaymentLink() as the numbering, the tokens and the delivery are this class's internals; the caller holds a lock on the subscription (see SubscriptionService), and a period already recorded is answered with its order
    public function recordSubscriptionCharge(Subscription $subscription, SubscriptionCharge $charge, SubscriptionPeriod $period): Basket
    {
        // Recorded already: delivered again, paid() being a no-op on an order delivered and the retry of one that failed
        $existing = $this->entityManager->getRepository(Payment::class)->findOneBy(['gateway' => $subscription->getGateway(), 'transactionId' => $charge->transactionId])?->getBasket();
        if (null !== $existing) {
            $this->paid($existing);

            return $existing;
        }

        $line = $this->line($this->itemProviderRegistry->get(SubscriptionItemProvider::KIND), $period, 1);

        $basket = new Basket()
            ->setItems([SubscriptionItemProvider::KIND => [SubscriptionPeriod::ID => $line]])
            ->setTotal($charge->amount)
            ->setQuantity(1)
            ->setShipping(0)
            ->setCurrency($charge->currency)
            ->setContentFlags(Basket::CONTENT_FLAG_DIGITAL)
            ->setStatus(BasketStatus::Validated)
            ->setNumber($this->generateOrderNumber())
            ->setSecurityToken($this->generateSecurityToken())
            ->setTestMode($subscription->isTestMode())
            ->setEmail($subscription->getEmail())
            ->setLocale($subscription->getLocale())
            ->setUser($subscription->getUser())
            // The waiver given at subscription covers every period, and the confirmation of each says so on a durable medium; none for a member who kept their right of withdrawal, run out before the first charge
            ->setWithdrawalWaived($subscription->getWithdrawalWaived())
            ->setCreation(new \DateTimeImmutable())
            ->setModification(new \DateTimeImmutable())
        ;

        $payment = new Payment()
            ->setCreation(new \DateTimeImmutable())
            ->setModification(new \DateTimeImmutable())
            ->setBasket($basket)
            ->setUser($subscription->getUser())
            ->setFinished(true)
            ->setAmount($charge->amount)
            ->setCurrency($charge->currency)
            ->setGateway($subscription->getGateway())
            ->setTransactionId($charge->transactionId)
            ->setPaymentMethod($charge->paymentMethod)
            ->setGatewayReference($charge->reference);
        $basket->setPayment($payment);

        $this->entityManager->persist($basket);
        $this->entityManager->persist($payment);
        $this->entityManager->flush();

        $this->paid($basket);

        return $basket;
    }

    // Delivers a basket whose payment is settled - stock, tickets, downloads and the confirmation email. Reached from the provider's webhook and from the customer's own return, never from a url alone
    public function paid(Basket $basket): void
    {
        if (BasketStatus::Validated !== $basket->getStatus()) {
            return;
        }

        // Nothing is delivered on the strength of the url the customer came back on: that url is handed to them before they pay. A basket with something to pay is only delivered once a provider's confirmation has recorded its payment as finished - a basket with nothing to pay has no payment at all, and is the one case that goes through on its own
        if ($basket->getPayable() > 0 && true !== $basket->getPayment()?->isFinished()) {
            return;
        }

        // An order numbered before addItem() refused them, whose line below one made it free or brought its total down: charged or not, it is not delivered, and a charged one stands on the dashboard as charged and undelivered
        if (!$this->holdsOnlyWholeLines($basket)) {
            $this->logger->critical('Basket {number}: a line below one, the order is not delivered', ['number' => $basket->getNumber()]);

            return;
        }

        // The webhook and the customer's return confirm the same payment within the same second, and both would read "validated" and deliver. Only the request the database hands the basket to goes on to decrement stock and send the email
        if (!$this->basketRepository->claimPaid($basket)) {
            return;
        }

        // The claim went round the unit of work, which still holds the basket as it was read
        $basket->setStatus(BasketStatus::Paid);
        $basket->setModification(new \DateTimeImmutable());

        if ($this->deliver($basket)) {
            // Dispatch messages emails
            $this->sendEmails($basket);
        }
    }

    // What a paid order is owed, in one transaction: the code if validate() no longer holds it, each provider's effects, the invoice number. The status moved before this and stays out of it, deciding between the webhook and the customer's return: whatever happens below moves it back, so a retry finds the order where it was and delivers it whole
    /** @return bool whether the order was delivered; false when its code no longer covers what it took off, which no replay can change until the shop has acted */
    private function deliver(Basket $basket): bool
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        // What the rollback gives back to the database, the entity being told apart
        $claimedAtValidation = $basket->isDiscountClaimed();

        try {
            // Never more value than the code covered: the customer paid the rest by card, so the order is neither delivered for free nor lost, but kept charged and undelivered for the shop to settle
            if (!$this->basketCodeService->claim($basket)) {
                $connection->rollBack();
                $this->holdOrder($basket, 'the code ' . $basket->getMaskedDiscountCode() . ' no longer covers ' . $basket->getDiscountAmount());

                return false;
            }

            // Lets each item kind's provider apply its own paid effects (ordered quantity, contributor, tickets...), handing back what it left at validation
            $checkoutData = $basket->getCheckoutData();
            foreach ($basket->getItems() as $type => $itemsOfThisKind) {
                $this->itemProviderRegistry->get($type)->onBasketPaid($basket, $itemsOfThisKind, $checkoutData[$type] ?? []);
            }

            // A delivered basket is no longer a checkout: what was carried across it has been used, and some of it is the customer's own details
            $basket->setCheckoutData([]);

            $this->entityManager->flush();

            // The invoice number, drawn here and nowhere else: this runs once per order, the database having said so above, which is what keeps the sequence free of gaps and free of repeats
            $this->invoiceService->assign($basket);

            $connection->commit();
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            // What the providers persisted and had not flushed goes with the rollback, or the next flush of this request writes half a delivery, gift cards included
            if ($this->entityManager->isOpen()) {
                $this->entityManager->clear();
            }
            $basket->setDiscountClaimed($claimedAtValidation);
            $this->holdOrder($basket, $exception->getMessage());

            // The webhook answers 500 on it and the provider replays, the customer's return swallows it (see confirmReturn())
            throw $exception;
        }

        return true;
    }

    // Moves an order that was not delivered back to where a retry finds it, and tells the shop: the critical line is what raises the alert, the charged payment on it what the dashboard and the integrity check read (see Basket::isChargedUndelivered())
    private function holdOrder(Basket $basket, string $reason): void
    {
        $this->basketRepository->releasePaid($basket);
        $basket->setStatus(BasketStatus::Validated);

        $this->logger->critical('Basket {number}: charged and not delivered, {reason}', ['number' => $basket->getNumber(), 'reason' => $reason]);
    }

    // The customer's own return to the site, which asks the provider whether that payment went through rather than trusting the url it arrived on. The webhook confirms the same payment on its own, so this is a shortcut, never the only path
    public function confirmReturn(Basket $basket, Request $request): void
    {
        if (BasketStatus::Validated === $basket->getStatus()) {
            // The customer is shown their order as it stands rather than an error page: paid() has logged it and moved the order back for a retry, which the webhook's replay or this page's next load makes
            try {
                // A basket with nothing to pay has no provider to ask, and one already charged has been answered
                if (0 === $basket->getPayable() || $basket->isChargedUndelivered()) {
                    $this->paid($basket);
                } else {
                    $this->confirmWithGateway($basket, $request);
                }
            } catch (\Throwable $exception) {
                $this->logger->error('Order could not be delivered on the return', ['basket' => $basket->getId(), 'error' => $exception->getMessage()]);
            }
        }

        // Whichever path numbered it, an order is no longer the visitor's current basket - but only when the session names this one: on a shared order the visitor here is the payer, and their own basket is none of this order's business
        if ($basket->isOrder() && $this->session()?->get('basket') === $basket->getId()) {
            $this->session()?->remove('basket');
        }
    }

    // Asks the provider that took the money to read the return, when it is able to - which the shop's default is no longer once the customer picks, and never was for an order settled before the shop changed provider
    private function confirmWithGateway(Basket $basket, Request $request): void
    {
        $slug = (string) $basket->getPayment()?->getGateway();
        $gateway = $this->gatewayRegistry->has($slug) ? $this->gatewayRegistry->get($slug) : null;
        if (!$gateway instanceof ReturnAwareGatewayInterface) {
            return;
        }

        // Reaching the provider can fail, and its webhook confirms the same payment on its own: the customer is shown their order as it stands rather than an error page
        try {
            // The reference kept on the payment and nothing else: the url the customer came back on is theirs to type (see StripeGateway::readReturn())
            $notification = $gateway->readReturn($request, $basket->getPayment()?->getGatewayReference());
        } catch (\Exception $e) {
            $this->logger->error('Payment return could not be confirmed', ['basket' => $basket->getId(), 'error' => $e->getMessage()]);

            return;
        }

        // The url names one basket and the provider answers about another: nothing is confirmed on somebody else's payment
        if (null !== $notification && PaymentEvent::Paid === $notification->event && $notification->basketId === (string) $basket->getId()) {
            $this->applyNotification($notification);
        }
    }

    // Sends emails after payment
    public function sendEmails(Basket $basket)
    {
        // Tell the shop, whether or not the order names somebody to confirm it to
        $this->messageBus->dispatch(new ShopOrderMessage($basket->getId()));

        // Confirm order, when the order names somebody to confirm it to. An order taken from the front always does, CoordinatesType asking for the address - one written in the back-office may not, and EmailService falling back on the site's own address would send the customer's confirmation to the shop, or fail outright on a site having none and leave Messenger retrying for ever
        if (null !== $basket->getEmail() && '' !== $basket->getEmail()) {
            $this->messageBus->dispatch(new ConfirmOrderMessage($basket->getId()));
        }

        // Tell whoever the cards were bought for, when the buyer gave an address to write to. Dispatched apart so a bounced recipient address never costs the buyer their own confirmation
        if ($basket->hasGiftCardRecipient()) {
            $this->messageBus->dispatch(new GiftCardRecipientMessage($basket->getId()));
        }
    }

    // Sends email when physical items/counterparts are shipped
    public function itemsShipped(string $number, string $type): Basket
    {
        $basket = $this->basketRepository->findOneBy(['number' => $number]);

        if (null === $basket) {
            throw new \Exception('Basket not found');
        }
        // Only a paid order leaves: a shipped one has already gone, and a refunded one going out would read as "shipped" again and hand back what the refund took away
        if (BasketStatus::Paid === $basket->getStatus()) {
            // Read off its flags as findAwaitingShipping() reads them: "product" is every parcel that is not a counterpart, a print of another bundle included
            $flags = $basket->getContentFlags();

            // Items
            if ('product' === $type && 0 !== ($flags & Basket::CONTENT_FLAG_PHYSICAL)) {
                $basket->setItemsShipped(new \DateTimeImmutable());
            }

            // Counterparts
            if ('crowdfunding' === $type && 0 !== ($flags & Basket::CONTENT_FLAG_CF_SHIPPING)) {
                $basket->setCounterpartsShipped(new \DateTimeImmutable());
            }

            // Shipped once every parcel it carries has left: a line posted nothing, a skin or a file, waits for no shipment
            $itemsLeft = 0 === ($flags & Basket::CONTENT_FLAG_PHYSICAL) || null !== $basket->getItemsShipped();
            $counterpartsLeft = 0 === ($flags & Basket::CONTENT_FLAG_CF_SHIPPING) || null !== $basket->getCounterpartsShipped();
            if ($itemsLeft && $counterpartsLeft) {
                $basket->setStatus(BasketStatus::Shipped);
            }
            $basket->setModification(new \DateTimeImmutable());

            $this->entityManager->persist($basket);
            $this->entityManager->flush();

            // Sends email
            $this->messageBus->dispatch(new ItemsShippedMessage($basket->getId(), $type));
        }

        return $basket;
    }

    // What the call asks to be added, refused whole rather than half-read
    // Read before anything is created: what the body carries used to be read after the basket, so a call carrying nothing crashed on the read and left that empty basket behind
    /** @return array{0: mixed, 1: int, 2: string} */
    private function readAddition(Request $request): array
    {
        $data = $this->readPayload($request);
        if (!isset($data['id'], $data['quantity'], $data['type']) || !\is_string($data['type']) || !$this->itemProviderRegistry->has($data['type']) || !(\is_int($data['id']) || \is_string($data['id']))) {
            throw new BadRequestHttpException('The body must carry "id", "quantity" and a "type" a provider answers for.');
        }

        return [$data['id'], $this->readQuantity($data['quantity']), $data['type']];
    }

    // A whole number in range and nothing a cast would round or wrap: "1.9" is no quantity, and neither is a number past what a line, its total and the stock columns behind it can count. Negative is the "-" button walking a line down (see addToItems())
    private function readQuantity(mixed $quantity): int
    {
        $whole = is_numeric($quantity)
            ? filter_var($quantity, \FILTER_VALIDATE_INT, ['options' => ['min_range' => -self::MAX_LINE_QUANTITY, 'max_range' => self::MAX_LINE_QUANTITY]])
            : false;

        if (false === $whole) {
            throw new BadRequestHttpException(\sprintf('"quantity" must be a whole number of at most %d.', self::MAX_LINE_QUANTITY));
        }

        return $whole;
    }

    // An order is no longer a basket: one still named by the session - its customer paid and never came back to the site, so nothing cleared it - is left alone and the visitor starts a new one
    private function basketToAddTo(): Basket
    {
        $basket = $this->get();

        return null !== $basket && !$basket->isOrder() ? $basket : $this->create();
    }

    // The line written over, dropped, or opened, on the basket's own lines - the caller writing them back once the totals have been drawn
    private function addToItems(array &$items, string $type, mixed $itemId, object $item, BasketItemProviderInterface $provider, int $quantity): void
    {
        // New item
        if (!isset($items[$type][$itemId])) {
            $items[$type][$item->getId()] = $this->line($provider, $item, $quantity);

            return;
        }

        // Deletes item if quantity is 0
        if ($items[$type][$itemId]['quantity'] + $quantity <= 0) {
            unset($items[$type][$itemId]);

            return;
        }

        // One click at a time is no way past the cap readQuantity() holds a single call to; a line stored above it can still be walked down
        if ($quantity > 0 && $items[$type][$itemId]['quantity'] + $quantity > self::MAX_LINE_QUANTITY) {
            throw new BadRequestHttpException(\sprintf('A line holds at most %d.', self::MAX_LINE_QUANTITY));
        }

        // Otherwise updates quantity unless its provider flags it digital - a file, a card back, whatever is held once. Only the quantity is written here: the price, totals and VAT are drawn from the item by the refresh updateTotals() runs afterwards
        if (0 === ($provider->getContentFlags($items[$type][$itemId]) & Basket::CONTENT_FLAG_DIGITAL)) {
            $items[$type][$itemId]['quantity'] += $quantity;
        }
    }

    // Adds the item the call names to the basket, and hands back the basket as the page redraws it
    public function addItem(Request $request): array
    {
        [$itemId, $quantity, $type] = $this->readAddition($request);

        $provider = $this->itemProviderRegistry->get($type);
        $item = $provider->findItem($itemId);

        // Before the basket: an id made up by a robot neither opens a row nor reopens a checkout
        if (null === $item) {
            throw new NotFoundHttpException('Item not found');
        }

        $this->basket = $this->basketToAddTo();

        // Paid at the provider though nothing had said so yet: the order keeps what it was paid for, and this goes in a new basket
        if (!$this->reopen($this->basket)) {
            $this->session()?->remove('basket');
            $this->basket = $this->create();
        }

        $items = $this->basket->getItems();

        $error = $provider->validateAddition($item, $quantity);
        if (null !== $error) {
            return ['error' => $error];
        }

        // A negative quantity walks an existing line down, the way the page's "-" button takes it off; with no line to walk down it would open one at a price below nothing, and a quantity of 0 a free line delivered all the same
        if ($quantity < 1 && !isset($items[$type][$itemId])) {
            return ['error' => $this->translator->trans('error.quantity_invalid', [], 'payment')];
        }

        $this->addToItems($items, $type, $itemId, $item, $provider, $quantity);

        $this->basket->setItems($items);
        $this->basket->setModification(new \DateTimeImmutable());

        $this->updateTotals();
        $this->entityManager->persist($this->basket);
        $this->entityManager->flush();

        return $this->payload();
    }

    /**
     * Takes the one code the basket page asks for - a promotional code or a gift card, the customer holding a code and not a category.
     *
     * The refusal is spelled out here and nowhere else: this is the one place a customer typed something and is waiting to be told what became of it (see BasketService::refreshCode() for the silent path).
     *
     * @return array{basket?: array<string, mixed>, error?: string}
     */
    public function applyCode(Request $request): array
    {
        // Read first, so a body refused moves nothing: reopening calls a checkout off at the provider
        $data = $this->readPayload($request);
        $this->basket = $this->get();

        // Nothing is added to an order, nor to a basket the session no longer names
        if (null === $this->basket || $this->basket->isOrder()) {
            return $this->getJson();
        }

        if (!$this->reopen($this->basket)) {
            return $this->getJson();
        }

        $code = isset($data['code']) && \is_string($data['code']) ? $data['code'] : '';

        $resolution = $this->basketCodeService->resolveForBasket($code, $this->basket, $this->giftCardTotal());

        if (null !== $resolution['error']) {
            return ['error' => $resolution['error']];
        }

        $this->basketCodeService->apply($this->basket, $resolution);
        $this->basket->setModification(new \DateTimeImmutable());

        $this->entityManager->persist($this->basket);
        $this->entityManager->flush();

        return $this->payload();
    }

    // Takes the code back off, which is the same click again on a line the customer is looking at
    public function removeCode(): array
    {
        $this->basket = $this->get();

        if (null === $this->basket || $this->basket->isOrder()) {
            return $this->getJson();
        }

        if (!$this->reopen($this->basket)) {
            return $this->getJson();
        }
        $this->basketCodeService->clear($this->basket);
        $this->basket->setModification(new \DateTimeImmutable());

        $this->entityManager->persist($this->basket);
        $this->entityManager->flush();

        return $this->payload();
    }

    // Deletes item from basket
    public function deleteItem(Request $request): array
    {
        // Read first, so a body refused moves nothing: reopening calls a checkout off at the provider
        $data = $this->readPayload($request);
        $this->basket = $this->get();

        // Nothing is taken out of an order, nor out of a basket the session no longer names
        if (null === $this->basket || $this->basket->isOrder()) {
            return $this->getJson();
        }

        if (!$this->reopen($this->basket)) {
            return $this->getJson();
        }

        if (!isset($data['id'], $data['type']) || !\is_string($data['type'])) {
            throw new BadRequestHttpException('The body must carry "id" and "type".');
        }

        $type = $data['type'];

        // Deletes item from basket
        $items = $this->basket->getItems();
        if (isset($items[$type][$data['id']])) {
            unset($items[$type][$data['id']]);
        }

        $this->basket->setItems($items);
        $this->basket->setModification(new \DateTimeImmutable());

        $this->updateTotals();
        $this->entityManager->persist($this->basket);
        $this->entityManager->flush();

        return $this->getJson();
    }

    // The JSON body a basket call carries, an unreadable one being the caller's error and answered as such rather than as a crash of the site
    private function readPayload(Request $request): array
    {
        // Declared JSON or refused: a cross-site page can post text/plain without a preflight, never application/json, which is what stands in for a csrf token on these routes
        if ('json' !== $request->getContentTypeFormat()) {
            throw new UnsupportedMediaTypeHttpException('The request body must be sent as application/json.');
        }

        try {
            return $request->toArray();
        } catch (JsonException) {
            throw new BadRequestHttpException('The request body is not valid JSON.');
        }
    }

    // What the back-office asks before deleting a basket, a customer's tab being able to pay its checkout afterwards: the same way out as delete(), which answers false when that checkout turns out to be paid, the order being settled and kept
    public function callOffCheckout(Basket $basket): bool
    {
        // A rehearsal checkout can only ever be paid with a test card: the live shop lets it go, what it held of its code given back
        if ($basket->isTestMode() && BasketStatus::Validated === $basket->getStatus() && $this->isCheckoutOfTheOtherMode($basket)) {
            $this->basketCodeService->release($basket);

            return true;
        }

        return $this->reopen($basket);
    }

    // Whether this basket opened a checkout, still unpaid, in the other payment mode: out of reach of the current keys, it can neither be called off nor reopened
    private function isCheckoutOfTheOtherMode(Basket $basket): bool
    {
        $payment = $basket->getPayment();

        return null !== $payment?->getGatewayReference() && true !== $payment->isFinished() && $basket->isTestMode() !== $this->testMode->isEnabled();
    }

    // A basket edited after it was validated no longer matches the checkout the customer is looking at, so it goes back to being a basket. The checkout left open at the provider can then deliver nothing - paid() only ever delivers a "validated" basket - and validate() numbers it again, with a new order number and a new security token that make the old return url useless
    private function reopen(Basket $basket): bool
    {
        if (BasketStatus::Validated !== $basket->getStatus()) {
            return true;
        }

        // First, the order having to still be one if its checkout turns out to be paid
        if ($this->expireCheckout($basket)) {
            return false;
        }

        $basket->setStatus(BasketStatus::New);
        $basket->setCheckoutData([]);
        // What it held of its code goes back now, while the code and the amount on the basket are still the ones it claimed: every caller reopens before it edits
        $this->basketCodeService->release($basket);

        return true;
    }

    // Calls off the checkout this basket had already opened, so the customer who still has it in a tab cannot pay for a basket that no longer exists. Refusing that payment afterwards is all the site could otherwise do, and by then they are charged and take delivery of nothing. Answers whether that checkout turned out to be paid, the provider having refused to call it off for that reason
    private function expireCheckout(Basket $basket): bool
    {
        $payment = $basket->getPayment();
        $reference = $payment?->getGatewayReference();

        // A payment already settled is no longer a checkout to call off
        if (null === $payment || null === $reference || true === $payment->isFinished()) {
            return false;
        }

        // Opened in the other mode, its checkout is out of reach of the current keys and may still be paid: the order is kept, and the visitor starts a new basket
        if ($this->isCheckoutOfTheOtherMode($basket)) {
            if ($this->session()?->get('basket') === $basket->getId()) {
                $this->session()?->remove('basket');
            }

            return true;
        }

        // Asked of the provider that opened it, which the active one may no longer be
        $slug = (string) $payment->getGateway();
        $gateway = $this->gatewayRegistry->has($slug) ? $this->gatewayRegistry->get($slug) : null;

        if ($gateway instanceof ExpirableGatewayInterface) {
            try {
                $gateway->expireCheckout($reference);
            } catch (\Exception $e) {
                if ($this->settleIfPaid($basket, $gateway, $reference)) {
                    return true;
                }

                // Already expired, or the provider out of reach: the basket is still reopened, and the payment that may yet arrive for it is refused on its amount
                $this->logger->error('Checkout could not be expired', ['basket' => $basket->getId(), 'reference' => $reference, 'error' => $e->getMessage()]);
            }
        }

        $payment->setGatewayReference(null);

        return false;
    }

    // A provider refuses to call off a checkout already paid, the customer having come back by the browser's back button ahead of the webhook. The checkout is read again, by the call the customer's return makes, and the order settled the way that return settles it: paid means no second checkout, even when the order then refuses that payment, which applyNotification() logs for the shop to settle
    private function settleIfPaid(Basket $basket, object $gateway, string $reference): bool
    {
        if (!$gateway instanceof ReturnAwareGatewayInterface) {
            return false;
        }

        try {
            // No url to read: the customer is not coming back from the provider here, and the reference is all it takes
            $notification = $gateway->readReturn(new Request(), $reference);
        } catch (\Exception $e) {
            $this->logger->error('Checkout could not be read back', ['basket' => $basket->getId(), 'reference' => $reference, 'error' => $e->getMessage()]);

            return false;
        }

        if (null === $notification || PaymentEvent::Paid !== $notification->event || $notification->basketId !== (string) $basket->getId()) {
            return false;
        }

        // The money is taken whatever delivering it does: paid() has logged what stopped it and left the order for a retry, the customer being shown their order as it stands
        try {
            $this->applyNotification($notification);
        } catch (\Throwable $exception) {
            $this->logger->error('Order could not be delivered once its checkout was read back', ['basket' => $basket->getId(), 'error' => $exception->getMessage()]);
        }

        return true;
    }

    // Generates order number with format AAAAMM-YY-XXXXX
    private function generateOrderNumber(): string
    {
        // Generates a prefix on two random upper letters
        $datePart = date('Ym');
        $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $prefix = $letters[random_int(0, strlen($letters) - 1)] . $letters[random_int(0, strlen($letters) - 1)];

        // Random number
        $randomBytes = random_bytes(4);
        $randomPart = strtoupper(bin2hex($randomBytes));
        $randomPart = substr($randomPart, 0, 5);

        // Test part
        $testPart = $this->testMode->isEnabled() ? 'TEST-' : '';

        return $testPart . $datePart . '-' . $prefix . '-' . $randomPart;
    }

    // Generates security token
    public function generateSecurityToken(): string
    {
        return bin2hex(random_bytes(8));
    }

    // Creates form
    public function createForm(string $name, Basket $basket): FormInterface
    {
        return $this->paymentFormFactory->create($name, $basket);
    }

    // Creates payment
    public function createPayment(?string $gatewayReference = null): void
    {
        // A checkout abandoned and started again re-prices the same basket: its payment row is written over rather than replaced, Basket holding exactly one Payment and a second only orphaning the first
        $payment = $this->basket->getPayment() ?? new Payment()->setCreation(new \DateTimeImmutable());

        $payment->setBasket($this->basket);
        $payment->setFinished(false);
        // What the gateway is asked for, discount deducted: this row is the record of the transaction, and the back-office reads it against the provider's own dashboard
        $payment->setAmount($this->basket->getPayable());
        $payment->setCurrency($this->basket->getCurrency());
        $payment->setGateway(($this->gateway ?? $this->gatewayRegistry->getActive())->getSlug());
        $payment->setGatewayReference($gatewayReference);
        $payment->setModification(new \DateTimeImmutable());
        $payment->setUser($this->user);

        $this->entityManager->persist($payment);
    }

    // Opens a checkout with the provider this order is charged with: the url to send the customer to, and what that provider calls the checkout by
    public function createCheckout(?string $successUrl = null): CheckoutSession
    {
        return ($this->gateway ?? $this->gatewayRegistry->getActive())->createCheckout($this->buildCheckoutRequest($successUrl));
    }

    /**
     * The provider an order is charged with, from what was asked for.
     *
     * Never the slug as it arrived: it comes off a form, and a provider named there but not offered - one whose
     * keys were cleared since the page was drawn, or one simply typed in - would open a checkout the shop cannot
     * be paid through. Anything unoffered falls back on the shop's default, and on the first provider that does
     * hold keys when even the default holds none.
     */
    private function resolveGateway(?string $asked): ?PaymentGatewayInterface
    {
        $offered = $this->gatewayRegistry->getOffered();

        if (null !== $asked && isset($offered[$asked])) {
            return $offered[$asked];
        }

        return reset($offered) ?: null;
    }

    // The basket priced in terms no provider owns, one line per item plus the shipping; $successUrl is where the payer lands, the customer's order page unless somebody else settles it (see payShared())
    private function buildCheckoutRequest(?string $successUrl = null): CheckoutRequest
    {
        $lines = [];
        foreach ($this->basket->getItems() as $items) {
            foreach ($items as $item) {
                // "Parent (item)" is how a catalogue entry names its line; an item hanging under none - a payment link - is named by its own label alone rather than by an empty pair of brackets
                $parentTitle = (string) ($item['parent']['title'] ?? '');
                $lines[] = [
                    'name' => '' === $parentTitle ? $item['item']['title'] : $parentTitle . ' (' . $item['item']['title'] . ')',
                    'amount' => $item['item']['price'],
                    'quantity' => $item['quantity'],
                ];
            }
        }

        if ($this->basket->getShipping() > 0) {
            $lines[] = [
                'name' => $this->translator->trans('label.shipping', [], 'payment'),
                'amount' => $this->basket->getShipping(),
                'quantity' => 1,
            ];
        }

        // A code took something off and no gateway accepts a negative line, so the order is charged as one line at what is due, the itemised version staying the site's own
        if ($this->basket->getDiscountAmount() > 0) {
            $lines = [[
                'name' => $this->translator->trans('label.order_number', [], 'payment') . ' ' . $this->basket->getNumber(),
                'amount' => $this->basket->getPayable(),
                'quantity' => 1,
            ]];
        }

        return new CheckoutRequest(
            $this->basket->getCurrency(),
            $lines,
            $successUrl ?? $this->paidUrl($this->basket),
            $this->basket->getReturnUrl() ?? $this->urlGenerator->generate('basket_validate', [], $this->urlGenerator::ABSOLUTE_URL),
            $this->basket->getEmail(),
            [
                'basket_id' => (string) $this->basket->getId(),
                'order_number' => (string) $this->basket->getNumber(),
            ],
        );
    }

    // Records a payment the provider confirms and delivers the basket it settles, whether the provider said so through its webhook or when asked on the customer's return. Money going back is BasketRefundService's business, which finds its order on its own
    public function applyNotification(PaymentNotification $notification): void
    {
        if (PaymentEvent::Paid !== $notification->event) {
            $this->refundService->apply($notification);

            return;
        }

        $basket = null !== $notification->basketId ? $this->basketRepository->find($notification->basketId) : null;
        if (null === $basket) {
            // Answering an error would have the provider replay this notification for days over a basket that is not coming back
            $this->logger->error('Payment notification names an unknown basket', ['basket' => $notification->basketId, 'gateway' => $notification->gateway]);

            return;
        }

        // A basket reopened since: its old checkout got paid before it could be called off, and nothing delivers it. Nothing is written over the payment the next validate() opens, and the shop is told, the customer having paid
        if (BasketStatus::New === $basket->getStatus()) {
            $this->logger->critical('Basket {basket}: charged by {transaction} on a checkout reopened since, nothing delivered, to refund', ['basket' => $notification->basketId, 'transaction' => $notification->transactionId]);

            return;
        }

        // What the provider charged, against what the basket holds *now* rather than against the payment row: both were written when the basket was validated, and comparing them would agree with itself. A basket can still be added to once it is validated, and the checkout the customer paid was priced before that - so a basket grown since is refused in both directions, the charge staying for an admin to settle rather than delivering contents nobody paid for. What is due is what was payable - the checkout is opened for the discounted amount (see buildCheckoutRequest()), so comparing against the undiscounted total refuses every order settled with a code or a gift card
        $due = $basket->getPayable();
        if (null !== $notification->amount && $notification->amount !== $due) {
            $this->logger->error('Payment notification amount does not match the basket', [
                'basket' => $notification->basketId,
                'gateway' => $notification->gateway,
                'charged' => $notification->amount,
                'due' => $due,
            ]);

            return;
        }

        $payment = $basket->getPayment();

        if ($this->alreadySettled($basket, $notification)) {
            return;
        }

        if ($payment) {
            $payment->setGateway($notification->gateway);
            $payment->setTransactionId($notification->transactionId);
            $payment->setPaymentMethod($notification->paymentMethod);
            $payment->setFinished(true);
            $payment->setGatewayReference(null);
            $payment->setModification(new \DateTimeImmutable());

            $this->entityManager->persist($payment);
        }

        $this->entityManager->persist($basket);
        $this->entityManager->flush();

        // The payment is proven, so the basket is delivered now rather than waiting for the customer to come back
        $this->paid($basket);
    }

    // A provider's session settles one order once: the transaction the payment recorded goes on only to retry the delivery that followed it. Another one on an order already charged is the customer paying a second time, on a checkout that could not be called off: the first stays the one a refund finds, and the shop is told
    private function alreadySettled(Basket $basket, PaymentNotification $notification): bool
    {
        $recorded = $basket->getPayment()?->getTransactionId();
        if (null === $recorded || !$basket->isOrder() && $notification->transactionId !== $recorded) {
            return false;
        }

        if ($notification->transactionId === $recorded) {
            $this->logger->info('Payment notification replays a transaction already recorded', ['basket' => $notification->basketId, 'gateway' => $notification->gateway, 'transaction' => $notification->transactionId]);

            return !$basket->isChargedUndelivered();
        }

        $this->logger->critical('Basket {basket}: charged again by {transaction} on top of {recorded}, to refund', ['basket' => $notification->basketId, 'transaction' => $notification->transactionId, 'recorded' => $recorded]);

        return true;
    }

    // Gets user
    private function getUser(): void
    {
        $token = $this->tokenStorage->getToken();
        $this->user = $token?->getUser();
    }
}
