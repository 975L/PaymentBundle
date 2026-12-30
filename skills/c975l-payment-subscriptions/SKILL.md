---
name: c975l-payment-subscriptions
description: "Use this skill when a site sells a subscription — declaring what can be subscribed to, placing the subscribe form, the pricing page comparing the offers, opening what a subscription sells, the Stripe events it needs, renewals, cancellations and their e-mails. Triggers on: subscription, abonnement, recurring payment, monthly, yearly, Stripe Billing, customer portal, SubscriptionOffer, SubscriptionOfferProviderInterface, SubscriptionCheckerInterface, isSubscribed, activeOffers, countFor, SubscriptionReference, PAYMENT_SUBSCRIBE_FOR, repeatable, subscription reference, SubscriptionService, SubscriptionGatewayInterface, Subscription, payment_subscription, SubscriptionStatus, SubscriptionInterval, payment_subscribe, customer_subscriptions, customer_subscription_change, change of offer, upgrade, downgrade, proration, ChangeableSubscriptionGatewayInterface, SubscriptionChangeRequest, _subscribe_form, recordSubscriptionCharge, SubscriptionItemProvider, invoice.paid, customer.subscription.updated, renewal-notice, payment_sells_subscriptions, withdrawal waiver, right of withdrawal, deferred start, startsAt, isWaiting, isHeld, WithdrawalPeriod, SubscriptionConfirmedEvent, create once paid, StoreSubscriptionService, StoreSubscriptionProduct, StoreSubscriptionGroup, storeGroup, StoreSubscriptionInterface, store subscription, auto-renewable, subscription group, base plan, payment_subscription_store_url, payment_subscription_offers, pricing page, tarifs, pricing cards, monthly yearly switch, SubscriptionCard, SubscriptionCardProviderInterface, SubscriptionPrice, payment_subscription_cards, payment_subscription_current, _offers.html.twig, postpone, isPostponable, time paid ahead, prepaid, gift, shared kitty, cagnotte, PostponableSubscriptionGatewayInterface, SubscriptionOpeningEvent, changeDate, waitsForPaidDays, payment_subscription_waits_for_paid_days."
---

# c975L PaymentBundle — selling subscriptions

> The site says what can be subscribed to and what a subscription opens; the bundle charges it through Stripe, keeps its row in step and records each period paid as an order of its own.

**Package:** `c975l/payment-bundle` · **Bundle:** `c975L\PaymentBundle\`

**Key source paths** (relative to the package root):
`src/Contract/SubscriptionOffer.php`, `src/Contract/SubscriptionOfferProviderInterface.php`, `src/Contract/SubscriptionGatewayInterface.php`, `src/Contract/ChangeableSubscriptionGatewayInterface.php`, `src/Contract/SubscriptionChangeRequest.php`, `src/Contract/PostponableSubscriptionGatewayInterface.php`, `src/Event/SubscriptionOpeningEvent.php`, `src/Service/SubscriptionCheckerInterface.php`, `src/Service/SubscriptionService.php`, `src/Entity/Subscription.php`, `src/Event/SubscriptionConfirmedEvent.php`, `src/Gateway/StripeSubscriptionReader.php`, `src/Provider/SubscriptionItemProvider.php`, `src/Controller/SubscriptionController.php`, `src/Security/SubscriptionReference.php`, `src/Email/SubscriptionEmailSender.php`, `templates/subscription/_subscribe_form.html.twig`, `src/Service/StoreSubscriptionService.php`, `src/Contract/StoreSubscriptionProduct.php`, `src/Contract/StoreSubscriptionGroup.php`, `src/Contract/StoreSubscriptionInterface.php`, `src/Contract/SubscriptionCard.php`, `src/Contract/SubscriptionCardProviderInterface.php`, `src/Contract/SubscriptionPrice.php`, `src/Service/SubscriptionCards.php`, `templates/subscription/_offers.html.twig`, `templates/blocks/SubscriptionOffers.html.twig`

**Related skills:** `c975l-payment-items` (one-off sales), `c975l-payment-gateway` and `c975l-payment-in-app` in this same bundle.

## The site's side

| Piece | Role |
| --- | --- |
| `SubscriptionOfferProviderInterface::getSubscriptionOffers()` | yields `SubscriptionOffer` objects: id (`[a-z0-9][a-z0-9_-]{0,63}`), names per locale, monthly and yearly price in cents VAT included (`null` for a period not sold), VAT rate |
| `SubscriptionCheckerInterface::isSubscribed($user, $offer)` | whether the member holds a running subscription to that offer for themselves, one paying for a reference never counting |
| `SubscriptionCheckerInterface::activeOffers($user)` | the offers the member holds a running subscription to for themselves |
| `SubscriptionCheckerInterface::countFor($offer, $reference)` | the running subscriptions to that offer paying for a thing of the site, whoever took them out |
| `@c975LPayment/subscription/_subscribe_form.html.twig` | the form placed beside an offer: `offer`, `interval` (`month` or `year`), optional `label`, optional `reference` and `reference_label` for a subscription sold per thing, optional `starts_at` (the day given to `SubscriptionOpeningEvent::startAt()`) to tell a member with time already paid when it starts, `_offers.html.twig` handing it on; posted with `data-turbo="false"`, to keep in an override (Turbo cannot follow the redirect to Stripe) |
| route `customer_subscription_change` (`id`, `offer`, `interval`) | the link moving a running subscription to another offer or period: the page shows what it charges now, then makes it (`SubscriptionService::previewChange()`, `change()`), refused while its payment is overdue (`past_due`) |
| `SubscriptionService::subscribe(..., startNow:, metadata:)` | the checkout opened by the site itself: `startNow: false` puts the start and the first charge off after the 14 days of the right of withdrawal, `metadata` comes back with the event |
| `SubscriptionConfirmedEvent` (`subscription`, `metadata`) | dispatched when Stripe confirms a subscription, started or waiting, a test one included: where a site creates what is only created once paid |
| `SubscriptionService::postpone($subscription, $days, $reference)` | puts the next charge off by days paid otherwise (a gift, a kitty), the same reference never counting twice; negative to take days back, under a reference of its own (the one that added them answers `true` and changes nothing); `false` when it cannot, or not past two years yet; `isPostponable()` beforehand |
| `SubscriptionService::bringForward($subscription, $startsAt)` | brings forward a start put off by days sold before the subscription, once they are taken back: tomorrow at the earliest, not before the end of a right of withdrawal kept, never later; the member is e-mailed the new day unless they stopped it; `false` for one not waiting for paid time; read `getStartsAt()` afterwards |
| `SubscriptionOpeningEvent` (`user`, `offer`, `interval`, `reference`, `startAt()`) | dispatched before a checkout opens: a listener holding days sold before any subscription has it start when they end, or refuses it by an `\InvalidArgumentException` |
| `SubscriptionService::changeDate()`, `waitsForPaidDays()`, `payment_subscription_waits_for_paid_days(subscription, offer)` | while time is paid ahead: the next charge once moved to a dearer offer, and whether a cheaper one waits |
| `SubscriptionReference::SUBSCRIBE` (`PAYMENT_SUBSCRIBE_FOR`) | the attribute the site's voter grants on a reference; with no voter, no subscription is taken out for one |
| `SubscriptionOffer::$repeatable` | taken out several times for the same reference, each one a unit (extra storage...) |
| block kind `payment_subscription_offers` | the pricing cards with the month/year switch, placed by the editor; one card per non-`repeatable` offer, or the site's own cards |
| `SubscriptionCardProviderInterface::getSubscriptionCards()` | optional: yields `SubscriptionCard` objects, lowest offer first (id, name, offer or `null` for a free card, pitch, features, `includes`, `featured`), texts already in the reader's language |
| `@c975LPayment/subscription/_offers.html.twig` | the same cards on a page of the site: `cards` (`payment_subscription_cards()`), `subscribe`, `link` (without a form, a button per card leading there, the free one included and whoever reads, `__card__` and `__interval__` in it replaced by the card's id and the period picked; the buttons come last, lined up at the bottom of the cards; a phone shows one card at a time, picked by name, without JavaScript), optional `reference` and `reference_label` |
| `_periods.html.twig`, `_price.html.twig`, `SubscriptionOffer::prices()` | the switch, one price and the figures alone, for a page drawing its own cards |
| `cents\|payment_short_price(currency)` | an amount in cents without its zeros: "138 €", yet "7,50 €" |
| `templates/bundles/c975LPaymentBundle/blocks/SubscriptionOffers.html.twig` | the site's override, extending `@!c975LPayment/blocks/SubscriptionOffers.html.twig`: hooks `subscription_offers_cards`, `subscription_offers_note`, `subscription_offers_cta` |

Autoconfigured: no tag, no YAML. A site implementing no provider sees nothing of subscriptions (menu, account section, e-mail templates, terms of sale section, routes in 404).

## What an agent gets wrong

- **Asking Stripe at render time.** Access is read from the `Subscription` row only (`SubscriptionCheckerInterface`); the webhook keeps it in step.
- **Caching the subscribe form or the offers.** They carry the member's CSRF token and switch on `app.user`: never inside a cached fragment.
- **Trusting the posted reference.** A subscription per thing goes through only with a voter of the site granting `PAYMENT_SUBSCRIBE_FOR` on it: write that voter, never skip it, and read access with `countFor()`, not `isSubscribed()`, since another member may pay.
- **Taking out a second subscription to change offer.** The member would pay both: link `customer_subscription_change` for the offers replacing one another. A restricted Stripe key needs write access to Products and Invoices for it.
- **Writing a pricing component on the site.** The block and its provider cover it; the price per month and the saving come from `SubscriptionOffer::prices()`, never worked out again.
- **Setting offers that add up side by side.** The cards replace one another, whoever pays for one being sent to the change page: an offer sold on top of the others stays out of the cards.
- **Making the waiver box required.** Left unticked, the subscription waits for the end of the 14 days (`Subscription::isWaiting()`), opened and charged only then: it is held (`isHeld()`), opens nothing (`grantsAccess()`), and is neither taken out twice nor moved. The change page alone still requires the box, a change being charged at once.
- **Creating before the payment, or twice.** What a subscription pays for is created in a listener of `SubscriptionConfirmedEvent`, idempotent since it may be told again; it runs in the row's transaction, so throwing has Stripe retry. No store purchase dispatches it.
- **Calling `postpone()` or `bringForward()` from a listener of `SubscriptionConfirmedEvent`.** The event is dispatched under the subscription's lock, which both take too.
- **Leaving a hole before a start put off.** Stripe asks for 48 hours: with days ending sooner, the subscription starts 49 hours away, the site keeping the access open until `getStartsAt()`.
- **Crediting or refunding on a cheaper offer.** Days paid ahead only follow to a dearer one, at their worth; `previewChange()` then answers 0.
- **Waiting for the webhook on the success page.** The url comes back with `session_id`: call `SubscriptionService::confirmReturn($request, $user)`, then redirect to the same page without it, or every reload asks Stripe again. The webhook stays needed for whoever closes the tab.
- **Granting a test subscription.** A row in test mode never opens anything, whatever its status.
- **Writing a second invoice series.** Each period paid is a paid order (`BasketService::recordSubscriptionCharge()`), invoiced in the shop's series: the site reads its revenue from the orders, as for everything else.
- **Forgetting the events.** The webhook needs `customer.subscription.created`, `customer.subscription.updated`, `customer.subscription.deleted`, `invoice.paid` and `invoice.payment_failed` on top of the basket's.
- **Importing `Stripe\*` elsewhere.** Only `StripeGateway` talks to Stripe; `StripeSubscriptionReader` reads what it retrieved.

## Sold in the app too

The same offers are sold by the stores with nothing more to declare: one auto-renewable product per offer and period (`sub.<offer>.<month|year>`, `StoreSubscriptionProduct::idFor()`), both periods of an offer in one Apple group, published by `c975l:payment:store:publish`. The site's app endpoint calls `StoreSubscriptionService::verify($store, $user, $holder, $proof)` with the proof the app sends (`{"transactionId"}` at Apple, `{"productId", "purchaseToken"}` at Google), the app buying under `StoreSubscriptionService::accountToken($holder)`. For a subscription paying for a reference, both take it: `accountToken($holder, $reference)`, `verify(..., $proof, $reference, $referenceLabel)`, the proof opening no other one. Offers replacing one another share an Apple group by `SubscriptionOffer(storeGroup: new StoreSubscriptionGroup($id, $names, $rank))`, rank 1 opening the most. The row has gateway `apple` or `google`; `SubscriptionCheckerInterface` reads it like any other.

- **Giving the token without checking.** No voter runs on the store path: the site refuses `accountToken()` to who may not pay for the reference, when it is already paid for, and to a member whose store subscription pays for another one.
- **Refusing a proof already paid.** Those checks belong to the token, never to `verify()`: a restore sends the same proof again while the subscription runs.
- **Adding `storeGroup` after a publication.** Apple never moves a subscription to another group.
- **Sending a subscription to `InAppPurchaseService::verify()`.** That path records a `StorePurchase`, open for good; it refuses a `sub.*` product, the subscription going through `StoreSubscriptionService::verify()`.
- **Recording an order or writing to the member for a store subscription.** The shop alone is told, by `ShopNotifierInterface::subscriptionTaken()`. The store is the merchant of record and reminds its own subscribers; such a row is stopped in the store alone (`payment_subscription_store_url()`), never by `SubscriptionService::cancel()`.

## What the member is owed (French consumer code)

- The right of withdrawal kept by default, the start put off after its 14 days (`WithdrawalPeriod`, moved past a weekend or a French public holiday) with an e-mail giving the date (`subscription_deferred`, sent too when days already paid put the start off, so its wording names no reason); or its waiver ticked before the checkout (L 221-28), stored on the row and repeated in each period's confirmation.
- The member's own page (`/account`) lists their subscriptions through `Management\AccountSectionProvider`, a member without any seeing no section.
- One click to stop the renewal from `/account/subscriptions` (L 215-1-1), the period paid staying open.
- A notice about six weeks (`SubscriptionService::RENEWAL_NOTICE_DAYS`, 45 days) before a yearly renewal (L 215-1): `c975l:payment:subscriptions:renewal-notice`, scheduled by `PaymentMaintenanceTaskProvider`.
- An account deleted ends its subscriptions at once (`AccountDeletionSubscriber`).
- An unused account still paying a running subscription is never anonymized by ConfigBundle's inactivity cleanup (`AccountDeletionSubscriber` keeps it on `UserInactivityEvent`, `SubscriptionService::hasRunning()`).
