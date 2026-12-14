---
name: c975l-payment-subscriptions
description: "Use this skill when a site sells a subscription — declaring what can be subscribed to, placing the subscribe form, opening what a subscription sells, the Stripe events it needs, renewals, cancellations and their e-mails. Triggers on: subscription, abonnement, recurring payment, monthly, yearly, Stripe Billing, customer portal, SubscriptionOffer, SubscriptionOfferProviderInterface, SubscriptionCheckerInterface, isSubscribed, activeOffers, SubscriptionService, SubscriptionGatewayInterface, Subscription, payment_subscription, SubscriptionStatus, SubscriptionInterval, payment_subscribe, customer_subscriptions, _subscribe_form, recordSubscriptionCharge, SubscriptionItemProvider, invoice.paid, customer.subscription.updated, renewal-notice, payment_sells_subscriptions, withdrawal waiver, StoreSubscriptionService, StoreSubscriptionProduct, StoreSubscriptionInterface, store subscription, auto-renewable, subscription group, base plan, payment_subscription_store_url."
---

# c975L PaymentBundle — selling subscriptions

> The site says what can be subscribed to and what a subscription opens; the bundle charges it through Stripe, keeps its row in step and records each period paid as an order of its own.

**Package:** `c975l/payment-bundle` · **Bundle:** `c975L\PaymentBundle\`

**Key source paths** (relative to the package root):
`src/Contract/SubscriptionOffer.php`, `src/Contract/SubscriptionOfferProviderInterface.php`, `src/Contract/SubscriptionGatewayInterface.php`, `src/Service/SubscriptionCheckerInterface.php`, `src/Service/SubscriptionService.php`, `src/Entity/Subscription.php`, `src/Gateway/StripeSubscriptionReader.php`, `src/Provider/SubscriptionItemProvider.php`, `src/Controller/SubscriptionController.php`, `src/Email/SubscriptionEmailSender.php`, `templates/subscription/_subscribe_form.html.twig`, `src/Service/StoreSubscriptionService.php`, `src/Contract/StoreSubscriptionProduct.php`, `src/Contract/StoreSubscriptionInterface.php`

**Related skills:** `c975l-payment-items` (one-off sales), `c975l-payment-gateway` and `c975l-payment-in-app` in this same bundle.

## The site's side

| Piece | Role |
| --- | --- |
| `SubscriptionOfferProviderInterface::getSubscriptionOffers()` | yields `SubscriptionOffer` objects: id (`[a-z0-9][a-z0-9_-]{0,63}`), names per locale, monthly and yearly price in cents VAT included (`null` for a period not sold), VAT rate |
| `SubscriptionCheckerInterface::isSubscribed($user, $offer)` | whether the member holds a running subscription to that offer |
| `SubscriptionCheckerInterface::activeOffers($user)` | the offers the member holds a running subscription to |
| `@c975LPayment/subscription/_subscribe_form.html.twig` | the form placed beside an offer: `offer`, `interval` (`month` or `year`), optional `label`; posted with `data-turbo="false"`, to keep in an override (Turbo cannot follow the redirect to Stripe) |

Autoconfigured: no tag, no YAML. A site implementing no provider sees nothing of subscriptions (menu, account section, e-mail templates, terms of sale section, routes in 404).

## What an agent gets wrong

- **Asking Stripe at render time.** Access is read from the `Subscription` row only (`SubscriptionCheckerInterface`); the webhook keeps it in step.
- **Caching the subscribe form.** It carries the member's CSRF token and switches on `app.user`: never inside a cached fragment.
- **Granting a test subscription.** A row in test mode never opens anything, whatever its status.
- **Writing a second invoice series.** Each period paid is a paid order (`BasketService::recordSubscriptionCharge()`), invoiced in the shop's series: the site reads its revenue from the orders, as for everything else.
- **Forgetting the events.** The webhook needs `customer.subscription.created`, `customer.subscription.updated`, `customer.subscription.deleted`, `invoice.paid` and `invoice.payment_failed` on top of the basket's.
- **Importing `Stripe\*` elsewhere.** Only `StripeGateway` talks to Stripe; `StripeSubscriptionReader` reads what it retrieved.

## Sold in the app too

The same offers are sold by the stores with nothing more to declare: one auto-renewable product per offer and period (`sub.<offer>.<month|year>`, `StoreSubscriptionProduct::idFor()`), both periods of an offer in one Apple group, published by `c975l:payment:store:publish`. The site's app endpoint calls `StoreSubscriptionService::verify($store, $user, $holder, $proof)` with the proof the app sends (`{"transactionId"}` at Apple, `{"productId", "purchaseToken"}` at Google), the app buying under `InAppPurchaseServiceInterface::accountToken($holder)`. The row has gateway `apple` or `google`; `SubscriptionCheckerInterface` reads it like any other.

- **Sending a subscription to `InAppPurchaseService::verify()`.** That path records a `StorePurchase`, open for good; it refuses a `sub.*` product, the subscription going through `StoreSubscriptionService::verify()`.
- **Recording an order or sending an e-mail for a store subscription.** The store is the merchant of record and reminds its own subscribers; such a row is stopped in the store alone (`payment_subscription_store_url()`), never by `SubscriptionService::cancel()`.

## What the member is owed (French consumer code)

- Waiver of the right of withdrawal ticked before the checkout (L 221-28), checked on the server, stored on the row and repeated in each period's confirmation.
- One click to stop the renewal from `/account/subscriptions` (L 215-1-1), the period paid staying open.
- A notice about six weeks (`SubscriptionService::RENEWAL_NOTICE_DAYS`, 45 days) before a yearly renewal (L 215-1): `c975l:payment:subscriptions:renewal-notice`, scheduled by `PaymentMaintenanceTaskProvider`.
- An account deleted ends its subscriptions at once (`AccountDeletionSubscriber`).
