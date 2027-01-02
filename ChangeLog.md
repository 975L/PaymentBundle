# Changelog

## v6.47.1

Apple: names locked by a prepared submission wait

- `c975l:payment:store:publish`: names locked by an Apple submission not sent yet left for a later run, the product still sent to review (02/01/2027)

## v6.47.0

Interface and stores in twelve more languages

- Interface in Greek, Romanian, Czech, Slovak, Hungarian, Bulgarian, Croatian, Slovenian, Estonian, Latvian, Lithuanian and Icelandic, the spoken narrations staying in English, French and Spanish (01/01/2027)
- Legal texts, procedures and basket messages: in the same languages (01/01/2027)
- `InAppProduct::STORE_LOCALES`: the same languages, the Apple code `null` for Bulgarian, Estonian, Latvian, Lithuanian and Icelandic, which the App Store does not offer [BC-Break] (01/01/2027)
- Guided projects: the "Issue a card" button quoted under its real name (01/01/2027)
- Guided projects: English step on the Stripe webhook reworded (01/01/2027)

## v6.46.2

CI actions up to date

- CI actions bumped: setup-php 2.41.0, codeql-action v4.39.7 (01/01/2027)

## v6.46.1

Terms of sales: translations corrected

- Terms of sales in eight languages: wordings brought back to the meaning of the French (31/12/2026)

## v6.46.0

Interface and stores in Danish and Polish

- Interface in Danish and Polish, the spoken narrations staying in English, French and Spanish (31/12/2026)
- Legal texts, procedures and basket messages: in the same languages (31/12/2026)
- `InAppProduct::STORE_LOCALES`: Danish and Polish, each with its Apple and its Google code (31/12/2026)

## v6.45.0

Interface and stores in seven more languages

- Interface in Italian, German, Portuguese, Dutch, Swedish, Norwegian and Finnish, the spoken narrations staying in English, French and Spanish (31/12/2026)
- Legal texts, procedures and basket messages: in the same languages (31/12/2026)
- `InAppProduct::STORE_LOCALES`: seven more languages, each with its Apple and its Google code [BC-Break] (31/12/2026)
- Author statement: month of the title written as each language does (31/12/2026)
- Guided projects and gateway warning: button and field quoted under their real names (31/12/2026)
- English: « uploaded » corrected to « downloaded » on the items of an order (31/12/2026)

## v6.44.3

Seeded e-mails follow the languages of the site

- E-mails: seeded in the languages the site offers and the bundle ships, no longer always in French, English and Spanish (30/12/2026)
- Requires `c975l/core-bundle` ^1.129.14 (30/12/2026)

## v6.44.2

Subscription overdue no longer moved to another plan

- Gift cards, discounts, shipping zones: lists open to administrators only (30/12/2026)
- `c975l:payment:revolut:webhook`: signing secret printed only when it could not be stored (30/12/2026)
- Subscriptions: one whose payment is overdue can no longer be moved nor changed until it is paid (30/12/2026)
- Subscription offers: reason shown in place of the change button while a payment is overdue (30/12/2026)
- License header on every source file (30/12/2026)
- Comments: shortened, one line each, in English (30/12/2026)

## v6.44.1

Shared order paid by one checkout at a time

- `basket_shared_pay`: one checkout opened at a time per order (29/12/2026)

## v6.44.0

Products bought again and again in a mobile app

- In-app products bought again each time they are used up, `InAppProduct::$consumable` (28/12/2026)
- Consumable purchases used up at Google once delivered, `StoreConsumptionInterface` (28/12/2026)
- Test purchases accepted for a named holder buying for one order, `u1|order-7` (28/12/2026)
- Refund of an in-app purchase taken back once, and only if it was delivered (28/12/2026)
- Publication at Apple refused for a product whose type changed (28/12/2026)

## v6.43.2

Start of a subscription brought forward when paid days are refunded

- The start of a subscription put off by days paid ahead can be brought forward, its member being e-mailed the new day (26/12/2026)

## v6.43.1

CI no longer failing on an outage of Codacy

- CI: upload of the coverage to Codacy no longer blocking (26/12/2026)

## v6.43.0

Subscriptions paid ahead by several people, orders written by a page

- The next charge of a subscription can be put off by days paid otherwise, a gift or a shared kitty (26/12/2026)
- A subscription taken out while days sold by the site still run starts when they end (26/12/2026)
- A subscription paid ahead moves to a dearer offer without a charge, a cheaper one waiting for the days to run out (26/12/2026)
- A page of the site can write an order of its own and get its payer back (26/12/2026)
- The subscribe form tells the day a subscription starts when given `starts_at` (26/12/2026)
- The `subscription_deferred` e-mail no longer names the right of withdrawal as the reason of the start put off (26/12/2026)

## v6.42.3

Purchases of an app not yet on the App Store recognized

- A purchase is also asked of Apple's sandbox when production refuses the key, as it does for an app never released (26/12/2026)

## v6.42.2

Prices of the offers level, no empty subscriptions section

- The prices of the offers side by side stand level, however long the words above them (25/12/2026)
- The account page no longer shows a subscriptions section to a member without any (25/12/2026)
- Contact address of the 975L Community author given in `composer.json` (25/12/2026)

## v6.42.1

Price changes of approved Apple subscriptions scheduled

- A new price of a subscription Apple has approved is scheduled two days ahead, Apple refusing it without a date (25/12/2026)
- A lower price is sent without keeping the former one for earlier members, Apple leaving no choice (25/12/2026)
- A price scheduled at Apple counts as the current one, and every page of prices is read (25/12/2026)
- `c975l:payment:store:publish` reports the store's own reason of a refused publication, not only its HTTP code (25/12/2026)

## v6.42.0

Subscriptions confirmed on return, shop told of each sale by e-mail

- Added `SubscriptionService::confirmReturn()`: a subscription is confirmed on the return page, without waiting for the webhook (24/12/2026)
- Added the optional `ReturnAwareSubscriptionGatewayInterface`, implemented by `StripeGateway` (24/12/2026)
- The success url of a subscription checkout carries `session_id` (24/12/2026)
- The shop receives an e-mail of its own for each order, subscription and app purchase, at `email-to` (24/12/2026)
- Added the `shop-sale-notification` setting, on by default (24/12/2026)
- Added `ShopNotifierInterface`, a new last argument of `SubscriptionService`, `StoreSubscriptionService` and `InAppPurchaseService` (24/12/2026)

## v6.41.0

Subscriptions starting after the right of withdrawal, event once confirmed

- The waiver of the right of withdrawal is optional to subscribe: without it, the subscription opens and is charged after the 14 days (24/12/2026)
- A subscription not started yet is canceled at once from the account, nothing being charged (24/12/2026)
- Added the `subscription_deferred` e-mail, giving the start and how to cancel before it (24/12/2026)
- Added `SubscriptionConfirmedEvent` and the `metadata` of `SubscriptionService::subscribe()`, for a site creating something only once paid (24/12/2026)
- The subscribe form explains both starts in a panel of its own (24/12/2026)
- Terms of sale: both starts of a subscription (24/12/2026)
- Added the `starts_at` column to `payment_subscription`, a migration being needed (24/12/2026)

## v6.40.0

Store subscriptions paying for a reference, offers sharing an Apple group

- `StoreSubscriptionService::accountToken()` and `verify()` take a reference, so a subscription bought in an app pays for a thing of the site (24/12/2026)
- Added `StoreSubscriptionGroup` and `SubscriptionOffer::$storeGroup`: offers replacing one another share one Apple group, ranked (24/12/2026)
- An Apple subscription bought again for another reference or by another member moves to them instead of being refused (24/12/2026)
- Terms of sale: how a subscription taken out in the app renews and is stopped (24/12/2026)
- `c975l:payment:store:publish` takes Apple's price point a cent below when the exact price has none, for a product as for a subscription (24/12/2026)
- `StorePublishCommand` logs the reason of each refused publication (24/12/2026)

## v6.39.7

An account still paying kept from the inactivity cleanup

- `AccountDeletionSubscriber` keeps an unused account paying a running subscription on ConfigBundle's `UserInactivityEvent` (23/12/2026)
- `SubscriptionService::hasRunning()` says whether a member pays a running subscription, for themselves or for a reference (23/12/2026)
- Requires `c975l/core-bundle` ^1.127 (23/12/2026)

## v6.39.6

Delivery and gift card amounts without their zeros

- `Basket:Shipping`: amounts written without their decimals when they are zeros, a free shipping threshold with cents no longer rounded (23/12/2026)
- `GiftCard:Card`, the gift card page and its PDF: amount and balance written the same way (23/12/2026)

## v6.39.5

Subscription prices without their zeros

- Added the Twig filter `payment_short_price`, writing an amount in cents without its decimals when they are zeros (23/12/2026)
- Used it for the prices of the subscriptions: offers, change of offer, member's list (23/12/2026)

## v6.39.4

Buttons of the subscription offers as wide as the cards

- Added `__card__` and `__interval__` to the `link` of `_offers.html.twig`, for a site asking something more before the checkout (23/12/2026)
- Made the buttons of `_offers.html.twig` as wide as the card (23/12/2026)
- Showed the button of the free card to signed-in readers too, wherever a `link` is given (23/12/2026)

## v6.39.3

Subscription offers shown one at a time on a phone

- Added a switch between the cards of `_offers.html.twig` on a phone, opened on the offer paid for, else the featured one (23/12/2026)
- Kept the button of a card longer than the phone in sight at the bottom of the screen (23/12/2026)

## v6.39.2

Buttons of the subscription offers at the bottom of the cards

- Moved the buttons of `_offers.html.twig` under the features, lined up at the bottom of the cards (23/12/2026)

## v6.39.1

Button on each card of the subscription offers

- Added a button on each card of the `payment_subscription_offers` block for a visitor, and the `link` of `_offers` placing it, shown in the showcase too (23/12/2026)

## v6.39.0

Block comparing the subscription offers

- Added the `payment_subscription_offers` block, the offers side by side by the month or the year (23/12/2026)
- Added `SubscriptionCardProviderInterface`, the cards a site writes itself, a free one included (23/12/2026)
- Added `SubscriptionOffer::prices()`, the price per month and what a year saves (23/12/2026)
- Added the `_offers`, `_periods` and `_price` templates, for a page of the site's own (23/12/2026)
- Added the offers block to the showcase (23/12/2026)

## v6.38.0

Running subscriptions moved to another offer or period

- Added the change of offer or period of a running subscription, with a page showing what it charges now (23/12/2026)
- Added `ChangeableSubscriptionGatewayInterface`, implemented by Stripe (23/12/2026)
- Fixed the period recorded on an order when its invoice lists several lines (23/12/2026)

## v6.37.1

Stripe webhook refused without a signing secret

- Refused a Stripe event when no webhook signing secret is set, checked by the bundle instead of the Stripe library alone (22/12/2026)

## v6.37.0

Subscriptions sold per thing of the site, repeatable offers

- [BC-Break] `SubscriptionCheckerInterface::countFor($offer, $reference)`, the running subscriptions paying for a thing of the site whoever took them out (21/12/2026)
- `reference` and `reference_label` on the subscribe form, checked by the site's voter on `SubscriptionReference::SUBSCRIBE` and kept on the row (21/12/2026)
- Subscription paying for a reference left out of `isSubscribed()` and `activeOffers()` (21/12/2026)
- `SubscriptionOffer::$repeatable`, taken out several times for the same reference (21/12/2026)
- Reference name shown on the member's subscriptions, in the back-office and by the MCP `subscriptions` tool (21/12/2026)
- Basket session read at each call, no longer lost when the service is built before the request has one (21/12/2026)

## v6.36.4

Test-mode webhook events ignored once the site is live

- Answered a Stripe event signed with `stripe-webhook-secret-test` with a 200 and ignored it while the site is live, instead of a 400 retried for three days (21/12/2026)
- Did the same for a Revolut sandbox event signed with `revolut-webhook-secret-test` (21/12/2026)

## v6.36.3

Composer stability settings removed

- Removed `minimum-stability: dev` and `prefer-stable` from `composer.json`, every dependency resolving to a stable release (21/12/2026)

## v6.36.2

Free shipping threshold stated in the offers' shipping details

- `OfferSnippetBuilder::shippingDetails()` taking the article's price, publishing a zero rate with the delivery time at or above `shop-shipping-free` unless the grid refuses the parcel, as the basket charges it (21/12/2026)

## v6.36.1

Guided projects and shared code moved onto CoreBundle's bases

- Moved the guided projects onto CoreBundle's `AbstractGuidedProjectProvider` (19/12/2026)
- Moved the narration test onto CoreBundle's `NarrationCatalogueTestCase` (19/12/2026)
- Moved the block forms onto CoreBundle's `AbstractBlockType` (19/12/2026)
- Moved the creation, modification and user fields of the entities onto CoreBundle's traits (19/12/2026)
- Injected `BasketServiceInterface` into `PaymentOrderActions` (19/12/2026)
- Required `c975l/core-bundle` ^1.123 (19/12/2026)

## v6.36.0

In-app products published to the stores every day

- Google Play one-time products written through `monetization.onetimeproducts`, replacing the `inappproducts` endpoint Google now refuses (18/12/2026)
- `c975l:payment:store:publish` scheduled daily, writing only the names and French prices that changed (18/12/2026)
- Products sent to Apple's review once ready, through `StoreReviewInterface` and `AppleReviewSubmitter` (18/12/2026)
- Product or subscription under Apple's review reported as a note rather than a failure, `StoreReviewPendingException` (18/12/2026)

## v6.35.2

App Store names sent only when they changed

- `AppleCatalogWriter` leaves the names and descriptions Apple already holds, so a price can be published while a review is pending (18/12/2026)

## v6.35.1

Coordinates form and baskets screen split into short methods

- `CoordinatesType::buildForm()` and `BasketCrudController`'s fields and actions split into private methods (18/12/2026)

## v6.35.0

Payment basket read only when asked for

- [BC-Break] `Payment::$basket` replaced by a lazy `baskets` collection, `getBasket()` and `setBasket()` unchanged (17/12/2026)
- Payments index reading the basket with each payment (17/12/2026)

## v6.34.4

Subscribing reaches Stripe on a site running Turbo

- The subscribe and card forms posted outside Turbo, whose fetch could not follow the redirect to Stripe (14/12/2026)
- Orders, order and subscriptions pages print their title once (14/12/2026)
- The waiver's box stands beside its sentence (14/12/2026)
- README and the subscriptions skill say an overridden subscribe form keeps `data-turbo="false"` (14/12/2026)

## v6.34.3

The return policy says how and at whose cost an article goes back

- `OfferSnippetBuilder::returnPolicy()` publishes `returnMethod` (by mail) and `returnFees` (buyer's cost) for a posted article (12/12/2026)
- `easycorp/easyadmin-bundle` ^5.11 required (12/12/2026)

## v6.34.2

A purchase tested through the real Stripe gateway

- Added a test of the journey through `StripeGateway`, Stripe's api answered in memory: checkout opened, return read paid, signed webhook delivering once (07/12/2026)
- Added a test refusing a webhook not signed by Stripe (07/12/2026)

## v6.34.1

An order paid in test mode opens nothing

- `BasketRepository::hasPaidFor()` ignores an order paid in test mode (05/12/2026)
- Rector and PHPStan no longer pinned, the CI installing Rector in its latest release again (05/12/2026)

## v6.34.0

Subscription offers sold in the app through Apple and Google

- Added `StoreSubscriptionProduct`: one store product per offer and period, `sub.<offer>.<month|year>` (04/12/2026)
- Added `StoreSubscriptionInterface`, implemented by `AppleStore` and `GooglePlayStore` (04/12/2026)
- Added `StoreSubscriptionService`: a store subscription verified, kept as a `Subscription` row of the store's slug and acknowledged (04/12/2026)
- Store notifications write every subscription change over its row (04/12/2026)
- `c975l:payment:store:publish` writes the subscriptions, an Apple group per offer, a Google base plan per period, only the Apple territories not priced yet (04/12/2026)
- A Google subscription bought again in the store goes to the member of the one it replaces (04/12/2026)
- Added `Subscription::changePlan()`, for a switch of period inside a store (04/12/2026)
- A store subscription makes no order, no renewal notice, and is not ended at the store when an account is deleted (04/12/2026)
- The member's page sends a store subscription to the store's page, Twig `payment_subscription_store_url()` (04/12/2026)
- `InAppPurchaseService::isSandboxHolder()` made public (04/12/2026)
- The `payment_subscriptions` MCP tool gives who charges each subscription (04/12/2026)
- Rector 2.9.3 and PHPStan 2.4.0 pinned in require-dev (04/12/2026)

## v6.33.1

Rector and PHPStan pinned

- Rector and PHPStan pinned in require-dev to the versions checked on every c975L bundle, Rector no longer installed by the CI (04/12/2026)

## v6.33.0

Author statement for sites selling works of authors, OpenSSF Scorecard

- OpenSSF Scorecard run weekly, its badge in the README (04/12/2026)
- Added `AuthorStatementProviderInterface`, telling which works a basket line covers and who wrote them (04/12/2026)
- Added `AuthorStatement`: each author's share of what their works collected in a month, before VAT (04/12/2026)
- Added the `payment-author-share` setting, 50 % by default (04/12/2026)
- Added the "Author statement" screen, its guided project and the `payment_author_statement` MCP tool (04/12/2026)
- Added `AuthorStatementVoter`: the staff read every author, an author their own lines (04/12/2026)
- Added `BasketRepository::findInvoicedBetween()` (04/12/2026)
- Added the `c975l-payment-authors` skill (04/12/2026)

## v6.32.2

CI actions bumped, Dependabot grouped in one pull request

- CI actions bumped: checkout v7.0.1, setup-php 2.40.0, setup-python v7.1.0 (04/12/2026)
- Dependabot groups the action updates in one monthly pull request (04/12/2026)

## v6.32.1

Security policy, CI actions pinned by SHA

- Added `SECURITY.md`, vulnerabilities reported privately through GitHub (03/12/2026)
- CI actions pinned by SHA, kept up to date by Dependabot (03/12/2026)

## v6.32.0

Subscriptions charged through Stripe Billing

- Added subscriptions: `SubscriptionOfferProviderInterface` declares the offers, `SubscriptionCheckerInterface` says whether a member holds one, `Subscription` entity kept in step with Stripe (01/12/2026)
- Added `SubscriptionGatewayInterface`, optional beside `PaymentGatewayInterface`, implemented by `StripeGateway` with Checkout in subscription mode and the customer portal (01/12/2026)
- Each period paid recorded as a paid order, invoiced and confirmed, by `BasketService::recordSubscriptionCharge()` and `SubscriptionItemProvider` (01/12/2026)
- Added `/account/subscriptions`, its account section, one-click stop of the renewal and the subscribe form `@c975LPayment/subscription/_subscribe_form.html.twig` (01/12/2026)
- `BasketItemProviderRegistry` reads its providers on first use, a provider may depend on `SubscriptionCheckerInterface` (01/12/2026)
- Added `c975l:payment:subscriptions:renewal-notice`, scheduled, six weeks before a yearly renewal, and the `subscription_renewal_notice`, `subscription_payment_failed` and `subscription_canceled` e-mails (01/12/2026)
- Subscriptions ended at Stripe when their account is deleted (01/12/2026)
- Added the "Subscriptions" screen, its guided project, the `payment_subscriptions` MCP tool and the subscriptions section of the terms of sale, on a site selling any (01/12/2026)

## v6.31.0

MCP tools for codes, gift cards, zones and shipping, for admins

- Added `payment_order_ship`, `payment_order_redeliver` and `payment_link_create` (`Mcp\PaymentOrderActions`) (30/11/2026)
- Added `payment_discount_save`, `payment_discount_delete`, `payment_gift_cards`, `payment_gift_card_issue`, `payment_gift_card_edit`, `payment_shipping_zones`, `payment_shipping_zone_save`, `payment_shipping_zone_delete` and `payment_store_purchases` (`Mcp\PaymentAdminTools`) (30/11/2026)
- Requires `c975l/core-bundle` ^1.107 for `McpGuard` (30/11/2026)
- Discount code and shipping zone name required by `NotBlank` (01/12/2026)

## v6.30.0

Basket validated one request at a time per session

- `basket_validate` locked per session on its post by `#[Lock]`, a second click on "pay" waiting for the first (30/11/2026)
- Requires `symfony/framework-bundle`, `symfony/http-kernel` and `symfony/lock` ^8.2, and `symfony/expression-language` (30/11/2026)

## v6.29.3

Markdown lint allows the centred README banner

- `.markdownlint.json` allows only the `p` and `img` elements the centred banner uses (23/11/2026)

## v6.29.2

README banner centred, showcase film shown

- The contents of the README shown as a plain list again under its reference (23/11/2026)
- README banner centred, the showcase film's poster under the links, opening its YouTube video (23/11/2026)
- README support tip moved under its "Why" section (23/11/2026)

## v6.29.1

README opened on a short overview for humans

- README opened on a short overview for humans, the reference folded below it (23/11/2026)

## v6.29.0

Orders read on the site's MCP endpoint, gift-card codes masked

- `PaymentOrderTools`: `payment_order_list` lists the orders by status (`to_send`, `paid`, `shipped`, `refunded`, `archived`), days placed and limit, read only (23/11/2026)
- `payment_order_get` reads an order by its number with its lines, totals, discount, shipping and what is still to send, without its customer (23/11/2026)
- `PaymentMcpAccess` holds the role check and the day parsing every payment tool shares (23/11/2026)
- `payment_get` masks a gift card's code to its last four characters (23/11/2026)

## v6.28.2

Code tries limited, JSON-only basket routes, store delivery claimed once

- Basket JSON routes refuse a body not sent as `application/json` with a 415, closing cross-site text/plain posts (21/11/2026)
- `basket_code_apply` limited to 10 tries per caller in 15 minutes by the `payment_code` limiter the bundle declares (21/11/2026)
- `basket.js` prints the server's sentence on a 429 (21/11/2026)
- Logged discount and gift-card codes masked to their last four characters by `Basket::getMaskedDiscountCode()` (21/11/2026)
- A store purchase's delivery claimed by one conditional statement in the delivery's transaction, so two concurrent verifications deliver once and a failed one is retried (21/11/2026)
- A reversed store refund reopened by one conditional statement, never wiping a delivery made meanwhile (21/11/2026)

## v6.28.1

`php-http/discovery` plugin allowed, as in the other bundles

- `php-http/discovery` plugin allowed in `allow-plugins`, as in the other c975L bundles (21/11/2026)

## v6.28.0

Payments and discount codes read on the site's MCP endpoint

- `PaymentMcpProvider`: an agent lists and reads the payments and the discount codes, read only, with the rights of its token's account (21/11/2026)
- Requires `c975l/core-bundle` `^1.96` (21/11/2026)
- `Payment::getCurrency()` returns null for a payment without currency yet (21/11/2026)
- `php-http/discovery` plugin declared disabled in `allow-plugins`, so `composer qa` no longer stops on its prompt (21/11/2026)

## v6.27.0

[BC-Break] Basket, payment, discount, gift card and shipping zone dates stored as immutable dates

- [BC-Break] Every date column is `datetime_immutable`, its getter returning `\DateTimeImmutable` (17/11/2026)
- Date setters still accept any `\DateTimeInterface`, stored immutable (17/11/2026)
- Date query parameters and date form fields immutable too (17/11/2026)

## v6.26.2

CI replay runs the other PHP versions in parallel

- `bin/ci.sh`: tests on the other PHP versions run in parallel with `composer qa`, each in its own copy, its log shown only on failure (12/11/2026)
- `bin/ci.sh`: identical in every bundle, the versions printed are those of the binaries `composer qa` runs (12/11/2026)

## v6.26.1

Reminders carry one-click unsubscribe, audit rules over the bundle

- Reminders carry `List-Unsubscribe` and `List-Unsubscribe-Post` (one-click, RFC 8058), pointing at the reminder opt-out route (12/11/2026)
- `BasketEmailSender::send()` and `BasketEmailFactory::create()` take optional extra headers (12/11/2026)
- `CoordinatesType`: a contribution's message and signature bounded to 255 and 50 characters, on the server and in the page (12/11/2026)
- `CodeRulesTest`: the audit's rules over the bundle, each exception named in `allowed()` (12/11/2026)
- `Assert\Length(max)` on every string column of the entities, and a lower bound on refunded, minimum, gift card and payment amounts (12/11/2026)
- Requires `c975l/core-bundle` `^1.90` (12/11/2026)

## v6.26.0

Providers take a refunded order back, the checkout audit applied

- README, skill `c975l-payment-items` and whatsnew name the age verification without its service (11/11/2026)
- `RefundableBasketItemProviderInterface::onBasketRefunded()`, called by `BasketRefundService::apply()` on a full refund of a delivered order (11/11/2026)
- `BasketRefundService` takes `BasketItemProviderRegistry` (11/11/2026) [BC-Break]
- An order, an invoiced basket or a recorded payment can no longer be deleted from the back-office (11/11/2026)
- Invoice and settled order paid by gift card: gross total and VAT, then the card, then the amount due (11/11/2026)
- `CoordinatesType` asks for the postal address only when something is posted (11/11/2026)
- Privacy policy names the payment providers offered instead of Stripe alone (11/11/2026)
- `ShippingRateResolver::cheapest()` returns the lowest paid tier, zero only when every tier is free (11/11/2026)
- `ShippingRateResolverInterface::shipsTo()` (11/11/2026) [BC-Break]
- An order to a country outside a written grid is refused with `error.shipping_unavailable` (11/11/2026)
- `Basket` coordinates carry length constraints, the email being required (11/11/2026)
- `BasketReminderService` writes each count as it goes, logs a failing basket and stops once a flush fails (11/11/2026)
- The basket integrity check skips the payment link lines (11/11/2026)
- Customer history and account section show the amount paid (11/11/2026)
- `Discount`, `ShippingRate` and `ShippingZone` validate what the admin types (11/11/2026)
- Gift card issued by hand: amount above zero, valid through its last day (11/11/2026)
- `payment-link-vat-rate` read with a decimal comma (11/11/2026)
- `payShared()` refuses an order of the other payment mode and asks the providers again (11/11/2026)
- `findToRemind()` leaves the test mode orders out (11/11/2026)
- A line whose kind lost its provider is refused at checkout (12/11/2026)
- `GiftCardService::issue()` takes the mode of the order that bought the card (11/11/2026)
- A checkout opened in the other payment mode is never reopened, the visitor starting a new basket with `error.checkout_other_mode` (12/11/2026)
- A rehearsal checkout can be deleted from the back office once the shop is live (12/11/2026)
- Reminder unsubscribe: a GET asks, a POST stops the reminders (11/11/2026)
- An order is shipped once every parcel its flags carry has left (11/11/2026)

## v6.25.0

The checkout waits for an age verification on a line for adults

- `Basket::getMinimumAge()`: the highest age any line declares (11/11/2026)
- `BasketLine::normalize()` fills a missing `age` with null (11/11/2026)
- `Basket:Validation` draws CoreBundle's `AgeGate` in place of the coordinates form (11/11/2026)
- `BasketController::validate()` turns back a form posted while the age is not verified (11/11/2026)
- `BasketController` takes `AgeVerifier` (11/11/2026) [BC-Break]
- `c975l/core-bundle` required in ^1.89.0 (11/11/2026)
- README and skill `c975l-payment-items`: selling to adults only (11/11/2026)

## v6.24.0

OfferSnippetBuilder shares the shipping, return and brand nodes

- `OfferSnippetBuilder`: `shippingDetails()`, `returnPolicy()` and `brand()` build the schema.org nodes every Offer shares (10/11/2026)
- README and skill `c975l-payment-checkout` document `OfferSnippetBuilder` (10/11/2026)

## v6.23.5

Composer states why a PHP version failed to resolve

- `bin/ci.sh`: Composer states why a PHP version failed to resolve (03/11/2026)

## v6.23.4

CI tests PHP 8.5 and 8.6, bin/ci.sh replays them locally

- CI runs the tests on PHP 8.5 and 8.6 besides the quality job on 8.4 (03/11/2026)
- `bin/ci.sh` runs the tests on each other PHP version installed locally (03/11/2026)
- `bin/ci.sh` installs the latest lizard instead of 1.17.31, as the CI does (03/11/2026)

## v6.23.3

Corrected stale ci.sh comment

- Corrected `bin/ci.sh` comment and message: vendor follows the local composer.lock, no symlinks (02/11/2026)

## v6.23.2

Gift card codes kept out of the activity log

- `GiftCard` carries `ActivityLogUnnamed` (02/11/2026)
- Requires `c975l/core-bundle` ^1.86.0 (02/11/2026)

## v6.23.1

The basket calls the site it is on

- `basket.js`, `handlers.js`: calls follow the folder the site is served from (01/11/2026)
- `basket.js`: a redirected write sends the visitor there, a redirected read says nothing (01/11/2026)
- `BasketService::addItem()`: an unknown item answers 404, not a 500 (01/11/2026)
- `BasketService::addItem()`: an unknown item neither opens a basket nor reopens a checkout (01/11/2026)
- `BasketService::addItem()`: an id neither number nor string answers 400, not a 500 (01/11/2026)

## v6.23.0

A code is spent once and an order is settled once

- `BasketService::addItem()`: a quantity below 1 opens no line (01/11/2026)
- `BasketService::readAddition()`: a quantity must be a whole number within `MAX_LINE_QUANTITY`, or answers 400 (01/11/2026)
- `BasketService::validate()` and `paid()`: refuse a stored line below 1 (01/11/2026)
- `Basket::$discountClaimed` (column `payment_basket.discount_claimed`): `validate()` takes the code's amount in one conditional statement (01/11/2026) **Needs db update**
- `BasketCodeService::release()`: reopening, deleting, the retention and the back-office give the code back (01/11/2026)
- `BasketCodeService::redeem()` is private, `claim()` being what is called (01/11/2026)
- `DiscountRepository::releaseUse()`: gives one use of a code back (01/11/2026)
- `BasketRetentionService::releaseStaleClaims()`: a checkout given up on stops holding its code after 24 hours (01/11/2026)
- `BasketRepository::findStaleClaims()`: a shared order holds its code for `payment-share-validity` days (01/11/2026)
- `description.payment_share_validity`: says the code is held for that long (01/11/2026)
- `BasketService::paid()`: delivers in one transaction, a failure moving the order back to `validated` for a retry (01/11/2026)
- `BasketService::deliver()`: the rollback empties the unit of work (01/11/2026)
- `Basket::isChargedUndelivered()`: paid, undelivered, neither reopened, nor charged again, nor purged, nor reminded (01/11/2026)
- `PaymentAlertProvider`: a dashboard alert names the orders charged and not delivered (01/11/2026)
- `BasketCrudController::retryDelivery()`: a button delivers them again (01/11/2026)
- `PaymentGuidedProjectProvider`: a `payment-charged-undelivered` project walks that button (01/11/2026)
- `BasketRefundService`: an order charged and not delivered can be refunded, its card credited only if it claimed (01/11/2026)
- `BasketService::validate()` and `BasketController::validate()`: an order the session still names is not validated again (01/11/2026)
- `BasketService::delete()`: on an order only clears the session key (01/11/2026)
- `StripeGateway::readReturn()`: reads the session kept on the payment and refuses another one in the url (01/11/2026)
- `BasketService`: a checkout the provider refuses to call off is read back, and found paid opens no second one (01/11/2026)
- `BasketService::applyNotification()`: a transaction already recorded settles nothing more, the retry of a failed delivery excepted (01/11/2026)
- `BasketService::applyNotification()`: a second charge, or a charge on a basket reopened since, is logged as critical and writes nothing (01/11/2026)
- `BasketService::payShared()`: takes the code again before opening a checkout, and opens none if it no longer covers the order (01/11/2026)
- `BasketCodeService::claim()` asks the database and not the entity (01/11/2026)
- `BasketRepository::markCodeReleased()`: only lets go of an order still open (01/11/2026)
- `GiftCardRepository::creditAmount()` and `DiscountRepository::releaseUse()`: read the row back, except on a closed entity manager (01/11/2026)
- `BasketServiceInterface::callOffCheckout()`: `BasketCrudController::deleteEntity()` calls off a checkout and gives its code back, one found paid staying as an order (01/11/2026)
- `BasketCrudController::deleteEntity()`: an order keeps what it took from its code (01/11/2026)
- `InAppPurchaseService::verify()`: a store's test purchase is delivered only to a holder named in `payment-store-sandbox-holders` (01/11/2026)
- `StorePurchase::$delivered` (column `payment_store_purchase.delivered`): a transaction is delivered once, a failed delivery retried (01/11/2026) **Needs db update**
- `InAppPurchaseService::applyNotification()`: a refund reversed on a product nobody sells any more stays undelivered (01/11/2026)
- `items_shipped`: asks for confirmation through `basket/ship_confirm.html.twig`, only its POST with a CSRF token ships (01/11/2026)
- `Basket/Counterpart`: `|raw` replaced with `|sanitize_html('c975l.rich')` (01/11/2026)
- `invoice/pdf`: the seller block goes through `|sanitize_html('c975l.legal')` (01/11/2026)
- Requires `c975l/core-bundle` ^1.85.0 (01/11/2026)
- `tests/Integration/MoneyOnADatabaseTest`: the code, the charge and the store purchase on real entities and SQLite (01/11/2026)

## v6.22.3

Digital lines held once whatever their kind, and pictured without a page of their own

- A line counts as digital from its provider's content flags, not only from a file (31/10/2026)
- A digital line is never counted up and offers no "+" button (31/10/2026)
- A digital line without a file is labelled digital item (31/10/2026)
- A basket line with no page of its own still shows its picture when it has one (31/10/2026)

## v6.22.2

Shop handling and transit time settings

- `shop-handling-days` setting, the business days between order and dispatch (31/10/2026)
- `shop-transit-days` setting, the business days between dispatch and delivery (31/10/2026)

## v6.22.1

Legal texts for in-app purchases

- `legal/terms-of-sales.{fr,en,es}`: an in-app purchases section for UiBundle's terms of sale model (30/10/2026)
- `legal/privacy-policy.{fr,en,es}`: Apple and Google named among the third parties (30/10/2026)
- `payment_in_app_stores()` Twig function, the stores fully set up, keying both (30/10/2026)

## v6.22.0

Selling inside a mobile app through Apple's App Store and Google Play

- `InAppStoreInterface` with `AppleStore` and `GooglePlayStore`: a purchase is verified with the store itself, Apple's signed data checked down to Apple Root CA - G3 (30/10/2026)
- `InAppProductProviderInterface`, the site's side: what it sells, what a purchase gives, what a refund takes back (30/10/2026)
- `InAppPurchaseService` ties a purchase to its holder through an account token, records a `StorePurchase`, delivers it and acknowledges it at Google - new table `payment_store_purchase` (30/10/2026)
- `POST /payment/store/{store}` takes the refunds both stores announce (30/10/2026)
- `c975l:payment:store:publish` creates or updates the store products from the site's data (30/10/2026)
- Ten settings for the Apple and Google keys (30/10/2026)
- `c975l-payment-in-app`, a fourth agent skill (30/10/2026)
- A refund the store reverses delivers the purchase again (30/10/2026)
- A store that cannot be reached throws `PaymentUnavailableException` (30/10/2026)
- `StorePurchaseCrudController` lists the in-app purchases read-only (30/10/2026)
- Guided project `payment-in-app-setup` (30/10/2026)

## v6.21.4

The event subscribers are attribute-declared listeners

- The account deletion, account link, basket recovery and checkout CSP subscribers use `#[AsEventListener]` (28/10/2026)

## v6.21.3

The CI installs the latest lizard

- The CI installs lizard unpinned (25/10/2026)

## v6.21.2

The checkout CSP relies on the core-bundle's CspFormAction

- `CheckoutCspSubscriber` widens `form-action` through `CspFormAction` (22/10/2026)
- Requires `c975l/core-bundle` ^1.72.7 for `CspFormAction` (22/10/2026)

## v6.21.1

The back-office row buttons are icons, their label as the title

- The row actions of the orders, payments, gift cards, discounts and shipping zones are icons, their label shown on hover (21/10/2026)
- The counterparts' shipping action has an icon of its own, distinct from the products' one (21/10/2026)
- The payment's provider link uses a payment icon instead of the invoice one (21/10/2026)
- Requires `c975l/core-bundle` ^1.72.2 for `EasyAdminActionHelper::iconOnlyDefaults()` (21/10/2026)

## v6.21.0

A refund takes the access back and issues a credit note

- Added `BasketStatus::Refunded`, set by the provider's webhook on a full refund or a lost chargeback: `hasPaidFor()`, the downloads and the gift cards the order bought stop working (15/10/2026) **Needs db migration** see [UPGRADE.md](UPGRADE.md)
- Added `BasketStatus::RECORDED` and `isRecorded()`: archive, integrity checks, account linking and the customer area keep the refunded orders (15/10/2026)
- Added `Basket::$refundedAt` and `$refundedAmount`, shown in the back office (15/10/2026)
- Added `PaymentEvent` and `PaymentNotification::$event`, `$basketId` being null on a refund (15/10/2026)
- Added `BasketRefundService` and `BasketRepository::claimRefunded()`, a replayed event changing nothing (15/10/2026)
- Stripe reads `charge.refunded` and `charge.dispute.closed` through the new `StripeChargeReader` (15/10/2026) see [UPGRADE.md](UPGRADE.md)
- Revolut reads refund orders and `DISPUTE_LOST`, the webhook being declared with both events (15/10/2026) see [UPGRADE.md](UPGRADE.md)
- A completed Revolut refund order no longer reads as a payment (15/10/2026)
- A partial refund leaves the order paid and is alerted on the dashboard for 30 days (15/10/2026)
- The customer area lists a refunded order with its refund date and without its files (15/10/2026)
- Added `BasketRepository::findOrdersByUser()` (15/10/2026)
- `itemsShipped()` ships a paid order only (15/10/2026)
- Added `InvoiceService::assignCreditNote()`: a full refund or a lost chargeback cancels the invoice with a credit note (15/10/2026) **Needs db migration** see [UPGRADE.md](UPGRADE.md)
- Credit notes are numbered in a series of their own, prefixed by `shop-credit-note-prefix` (15/10/2026)
- Added `basket_credit_note_pdf` and a **Credit note** back-office action (15/10/2026)
- A full refund credits back the gift card that paid part of the order (15/10/2026)
- Added a `refundedAmount` filter to the order listing, opened by the partial refunds alert (15/10/2026)
- Added the `payment-refund-check` guided project (15/10/2026)
- The webhook guided step names the events to listen to (15/10/2026)
- A refunded shared order reads as refunded on its return page (15/10/2026)
- Added `Basket:RefundedBadge` for the lists of orders (15/10/2026)
- Revolut reads the order a webhook names once, on `2024-09-01` (15/10/2026)
- Revolut settles a `payment_request` order like a payment (15/10/2026)
- Revolut drops a refund naming no order, or still uncounted a day later, instead of refusing it (15/10/2026)
- `hasPaidFor()` relies on the finders' settled filter (15/10/2026)
- Added `BasketRefundServiceTest` and `StripeChargeReaderTest` (15/10/2026)

## v6.20.1

EasyAdmin 5.7

- Requires `easycorp/easyadmin-bundle` ^5.7 (14/10/2026)
- Back-office screens drawn with EasyAdmin Twig components (14/10/2026)

## v6.20.0

The basket status is an enum

- Added `BasketStatus`, `Basket::getStatus()` and `setStatus()` take it instead of a string (14/10/2026) [BC-Break] see [UPGRADE.md](UPGRADE.md)
- The basket listing shows the status translated and filters on its cases (14/10/2026)
- Added `BasketStatusTest` (14/10/2026)
- The `c975l-payment-checkout` skill describes `BasketStatus` (14/10/2026)

## v6.19.0

Deleting an account no longer stumbles on its orders

- `Basket::$user` and `Payment::$user` are `onDelete: 'SET NULL'` (09/10/2026) [Needs db update] see [UPGRADE.md](UPGRADE.md)
- Added `UserForeignKeyTest` (09/10/2026)
- Added the `payment-order-emails` guided project (09/10/2026)
- Added the status step to the `payment-basket-integrity` guided project (09/10/2026)
- The integrity offenders and acknowledge steps only highlight this bundle's visible rows (09/10/2026)
- Added the active and save steps to the `payment-discount-code` guided project (09/10/2026)
- Added the link step to the `payment-gift-card-issue` guided project (09/10/2026)
- The gateway default step highlights ConfigBundle's sensitive toggle (09/10/2026)
- The shipping countries step highlights the TomSelect widget (09/10/2026)
- The discount kind is a native select (09/10/2026)
- Added the detail action to the gift card listing (09/10/2026)
- `label.info_shipping_zone` is descriptive rather than imperative (09/10/2026)
- Requires `c975l/core-bundle` ^1.61 for the event before a hard delete and the sensitive toggle attribute (09/10/2026)

## v6.18.0

An empty shipping grid is only reported where something posted is sold

- Added `ShippingBasketItemProviderInterface`, opt-in for a provider whose lines can be posted (07/10/2026) [BC-Break] a provider selling anything posted must implement it
- Added `BasketItemProviderRegistry::shipsParcels()` (07/10/2026)
- The empty-grid shipping row is OK when nothing posted is on sale (07/10/2026)
- Added the `label.health_check_shipping_grid_unneeded` translation (07/10/2026)
- Added the `payment-shop-identity` guided project (07/10/2026)
- Added the description step to the `payment-payment-link` guided project (07/10/2026)
- The shipping grid guided steps name the zone with no tier and no longer promise a free parcel over the last tier (07/10/2026)
- Added `shipsParcels()` cases to `BasketItemProviderRegistryTest` and `ShippingHealthCheckProviderTest` (07/10/2026)

## v6.17.0

A parcel heavier than its zone's last tier takes no order

- New `ShippingRateResolverInterface::exceeds()`, see [UPGRADE.md](UPGRADE.md) (07/10/2026) [BC-Break]
- The checkout refuses a parcel heavier than every tier of its zone instead of posting it free (07/10/2026)
- Free shipping no longer lifts that refusal (07/10/2026)
- The basket page warns about a parcel too heavy for the grid (07/10/2026)
- The empty-grid shipping warning leaves once a zone is written (07/10/2026)
- Every shipping health check row links to the zone list, by a relative url (07/10/2026)
- The health check reports zones with no tier and zones stopping short on separate rows (07/10/2026)
- The shipping health check throws rather than wiping its rows without a site url (07/10/2026)
- `ShippingRateResolver` reads the active zones once per run (07/10/2026)

## v6.16.1

Donovan rephrases a payment link's description

- The payment link's description gets Donovan's rephrase button (03/10/2026)

## v6.16.0

An order email carries exactly the documents ticked on its template

- Removed the `payment-email-attachments` config: the template's ticked documents are always attached (02/10/2026) [BC-Break] see [UPGRADE.md](UPGRADE.md)
- Removed the documents dashboard tile and `PaymentShortcutController::TOGGLE_ROUTE_EMAIL_ATTACHMENTS` (02/10/2026) [BC-Break]
- Removed the `payment-email-attachments` guided project (02/10/2026)

## v6.15.0

A paid order is measured by Matomo's e-commerce tracking

- New `Basket:MatomoOrder` component pushing a confirmed order to Matomo's e-commerce tracking (02/10/2026)
- New `payment_matomo_order()` Twig function giving an order's figures in Matomo's terms (02/10/2026)
- The order page and the payer's page track a confirmed order when Matomo is enabled (02/10/2026)
- Requires `c975l/core-bundle` ^1.49.3 for `matomo_enabled()` (02/10/2026)
- New guided project connecting the payment provider (02/10/2026)
- New guided project finding an archived order and its invoice (02/10/2026)
- New guided project exporting the orders (02/10/2026)
- The gift card guided project ends on switching off a lost or stolen card (02/10/2026)
- Guided steps reworded where they no longer matched the screen: integrity offenders, gift card code, transaction detail (02/10/2026)
- The gift card screen's help mentions the cards issued by hand (02/10/2026)

## v6.14.0

The checkout asks to waive the right of withdrawal, dated on the order

- The checkout asks to waive the right of withdrawal when the basket holds digital content or a service (28/09/2026)
- A crowdfunding counterpart, supplied after the campaign, asks for no waiver (28/09/2026)
- The terms and the waiver boxes are checked on the server, not only by the browser (28/09/2026)
- `payment_basket` gains a `withdrawal_waived` column, dated when the waiver is ticked (28/09/2026) [Needs db update] see [UPGRADE.md](UPGRADE.md)
- New `withdrawal_waived` e-mail slot confirming the waiver in `confirm_order` (28/09/2026)
- A shared order asks its payer for the waiver, on the payer's page (28/09/2026)
- New `templates/legal/privacy-policy.{fr,en,es}.html.twig`: Stripe in the "third-parties" section of UiBundle's privacy policy (28/09/2026)

## v6.13.0

An account deleted takes its never-validated baskets with it

- New `AccountDeletionSubscriber`: an anonymized account's never-validated baskets are deleted at once (27/09/2026)
- New `BasketRetentionService::deleteUnpaidOf()` and `BasketRepository::findOpenByUser()` (27/09/2026)
- New `Management\AccountDataProvider`: the account's baskets in ConfigBundle's data export (27/09/2026)
- The account section's empty message aligned with the section, off the centered reading measure (27/09/2026)
- Requires `c975l/core-bundle` ^1.45 (27/09/2026)

## v6.12.0

The latest orders on the member's own page

- New `AccountSectionProvider`: the three latest orders on ConfigBundle's `/account`, with a link to `/account/orders` (26/09/2026)
- `BasketRepository::findPaidByUser()` takes an optional limit (26/09/2026)
- Requires `c975l/core-bundle` ^1.44 (26/09/2026)

## v6.11.1

A quieter label above a price

- Adds the `price-label` class, the word above the figure (26/09/2026)
- Tuned through `--price-label-color` and `--price-label-size` (26/09/2026)

## v6.11.0

One price style for every bundle selling something

- Adds the shared `price` class (26/09/2026)
- Adds its `price--standalone` modifier (26/09/2026)
- Both are overridable through `--price-*` tokens (26/09/2026)

## v6.10.1

The checkout asks a visitor to sign in for items sold to an account

- Adds `AccountBasketItemProviderInterface` marking items sold to an account only (26/09/2026)
- Adds `BasketItemProviderRegistry::requiresAccount()` (26/09/2026)
- The checkout redirects an anonymous visitor to `app_login` when the basket holds such an item (26/09/2026)

## v6.10.0

A basket can be invoiced to a business

- The coordinates form asks for an optional company name and VAT number, printed on the invoice (25/09/2026)
- A business invoice requires the business' full address, asked of a digital order too (25/09/2026)
- A new basket is prefilled from the member's last business order (25/09/2026)
- Emptying the company drops the VAT number, and a digital order's address (25/09/2026)
- The back-office order page shows the company and VAT number (25/09/2026)
- `payment_basket` gains `company` and `vat_number` columns (25/09/2026) [Needs db update] see [UPGRADE.md](UPGRADE.md)

## v6.9.10

README links the bundle page and Rector uses attribute sets

- The README opens on its bundle page, tutorials, block kinds and live demo with its back-office (25/09/2026)
- Rector converts Symfony, Doctrine and Sensio annotations via `withAttributesSets()` (25/09/2026)

## v6.9.9

Baskets and payments no longer count as unused features when empty

- Marks the `basket` and `payment` menu entries as not `creatable` (25/09/2026)

## v6.9.8

CI sets up Python with actions/setup-python v6

- Bumps `actions/setup-python` to `v6` in the CI workflow (25/09/2026)

## v6.9.7

The return window says what an unfilled setting publishes

- `shop-return-days` states that it publishes nothing while left empty (23/09/2026)

## v6.9.6

Declares the shop's return window for ShopBundle's product snippets

- Adds the `shop-return-days` config, the days a posted article can be returned in (22/09/2026)

## v6.9.5

The basket bar is placed by UiBundle's layout

- `Basket:Navbar` is placed once by UiBundle's layout, no longer by the site's (21/09/2026)
- Requires `c975l/core-bundle` `^1.31.0`, the first layout placing it (21/09/2026)

## v6.9.4

Requires symfony/validator, which the entities already rely on

- Requires `symfony/validator` `^8.0`, `Basket`'s constraints using it without declaring it (21/09/2026)

## v6.9.3

The bundle's Stimulus controllers join the one application of the page

- `controllers.js` joins the page's Stimulus application instead of starting its own (12/09/2026)
- A Live Component answers once per page, the `live` controller no longer built once per barrel loaded (12/09/2026)

## v6.9.2

The quality gate keeps what phpmd watched, without phpmd

- PHP Mess Detector leaves the gate (12/09/2026)
- `phpcs.xml.dist` takes over `EmptyCatchBlock`, `GotoStatement` and `CountInLoopExpression` through their core sniffs (12/09/2026)
- `sirbrillig/phpcs-variable-analysis` joins `require-dev` for `UnusedLocalVariable`, which phpcs has no sniff of its own for (12/09/2026)
- Unused function parameters stay out of the gate, an interface implementation naming arguments it has no use for (12/09/2026)
- phpcs leaves `setup-php` and `bin/ci.sh`, Composer bringing it along with the standard (12/09/2026)
- `BasketService` drops three `foreach` keys it never read (12/09/2026)

## v6.9.1

Deprecations are caught before an upgrade turns them into errors

- Sort directions are `\SortDirection` cases, Doctrine ORM 3.7 deprecating the `'ASC'`/`'DESC'` strings (11/09/2026)
- PHPStan reports calls to deprecated code through `phpstan/phpstan-deprecation-rules` (11/09/2026)
- PHPStan moves to `require-dev`, the CI and `bin/ci.sh` no longer installing it on their own (11/09/2026)
- `phpunit.xml.dist` sets `DOCTRINE_DEPRECATIONS=trigger`, without which the suite sees none of Doctrine's deprecations (11/09/2026)
- Tests call `expectExceptionMessageIsOrContains()` in place of the deprecated `expectExceptionMessage()` (11/09/2026)
- Requires `doctrine/orm` `^3.7` (11/09/2026)

## v6.9.0

The basket and the order history answer in the language they are read in

- **Every language file of a domain is checked against the one the bundle is written in**, `CatalogueCompletenessCase` catching a missing translation, a blank one and a key renamed on one side only (10/09/2026)
- **The shipping block says its title and its note are translatable** (10/09/2026)
- **`/{_locale}/shop/basket/display`, `/{_locale}/shop/basket/validate`, `/{_locale}/account/orders` and `/{_locale}/account/orders/{number}`** join the four bare urls they double, on SiteBundle's own pattern (10/09/2026)
- The four are the pages a visitor navigates to on purpose, the rest of the checkout being reached from the basket (10/09/2026)
- **Nothing is gated on a language**: a basket and an order hold the visitor's own choices (10/09/2026)
- **A basket names its items as they were named when they were put in** (10/09/2026)
- The three ways out of the checkout come back to the basket in the language it was read in (10/09/2026)
- **The token urls keep no language of their own**, read in the language the order was placed in (10/09/2026)
- The invoice has no localised url either (10/09/2026)
- `PaymentLinkLocalizer` reads this bundle's own links in the language the page around them is being read in (10/09/2026)
- A stored link's query string or anchor travels with it through `PaymentLinkLocalizer` (11/09/2026)
- The templates say `localized_path` where they said `path` (10/09/2026)
- The two menu targets say which languages they answer in, in the `locales` a linkable route declares (10/09/2026)
- `payment_narration.es.xlf` ships the narrations in Spanish, `NarrationCatalogueTest` checking all three locales (11/09/2026)
- `BasketControllerTest` no longer passes a seventh argument the controller stopped taking (10/09/2026)
- New `PaymentLinkLocalizerTest` and `CustomerAreaControllerTest`, and a test of the way back to the basket in the language being read (11/09/2026)
- Requires `c975l/core-bundle` `^1.28.0` (10/09/2026)

## v6.8.3

The basket bar says again what the basket holds

- **The basket bar carries its own `basket` controller**: placed once in the site layout, it sits outside every element a shop, a campaign or a print offer mounts one on, so its count and its total - Stimulus targets both - stayed empty under a bar that showed (09/09/2026)
- The bar raises itself on a page holding no shop, where a basket left filled stayed hidden (09/09/2026)
- **The timezone is posted once for the browsing session rather than once per page**: the bar connecting the controller everywhere, `set_timezone` opened a session - and a cookie - for every anonymous visitor on every page (09/09/2026)
- **The *Paiement* section carries a `fas fa-credit-card` icon**, its five entries having had one and the drawer above them none (09/09/2026)
- `c975l/core-bundle` moves to `^1.26.1`, the version whose `MenuBuilder` draws a section's icon (09/09/2026)
- `eslint.config.mjs` declares `sessionStorage`, which the timezone guard reads and the linter knew nothing about (09/09/2026)
- New `BasketMarkupTest`, holding the shipped templates to the targets the controller writes into (09/09/2026)
- `BasketBehaviourTest` mounted a page of its own whose bar already carried the controller the template did not, which is how the bar shipped without one (09/09/2026)
- The README and the checkout skill state that the bar mounts its own controller, the skill refusing its removal - and the barrel's own comment no longer says the basket lives on the shop pages alone (09/09/2026)

## v6.8.2

The quality gate runs PHPMD and Lizard

- **`composer qa` now chains `mess` and `lizard`**: both were configured and no script ever called them (07/09/2026)
- `phpmd.xml.dist` excludes `NPathComplexity`, which multiplies where `CyclomaticComplexity` adds (07/09/2026)
- `mess` says how many files PDepend could not parse, PHPMD having read nothing in them (07/09/2026)
- `.gitignore` takes `.phpmd-report.log`, the report `mess` writes (07/09/2026)
- `phpunit.xml.dist` fails on a notice (07/09/2026)
- `.github/workflows/ci.yml` runs `mess` and `lizard`, the gate it mirrors having grown two checks it knew nothing of (07/09/2026)
- `bin/ci.sh` installs `phpmd` beside its four tools and `lizard` pinned to 1.17.31, `composer qa` having taken both from the machine's own PATH (07/09/2026)
- `scripts-descriptions` describes `rector`, `mess` and `lizard`, which `composer list` showed without a word (07/09/2026)

## v6.8.1

The shop's senders move to the shop's own drawer

- **The shop's six `shop-email-*` settings move from the *E-mail* drawer to the *Paiement* one**: they are the shop's own senders, where that drawer holds the site's - an editor filling one was reading fourteen entries under two prefixes. Nothing but the drawer changes, and `c975l:config:load-all` moves them (04/09/2026)
- `PaymentAlertProvider` sent the shopkeeper to the e-mail group to fill `shop-email-bcc` in, which no longer holds it: the dashboard warning opened a listing the entry had left (04/09/2026)
- `shop-shipping-country` declared `kind: "string"`, which is not one of `Config::TYPES`: the setting silently fell back on a plain text field. Declared `text`, which is what it is - a country code typed as `FR` (04/09/2026)
- New `ConfigsJsonTest` guards on the kind and the severity of every entry, neither of which anything checked - which is how the `string` above was declared and drawn as something else without a word (04/09/2026)
- **The five pages that still said nothing of the indexes now answer `noindex`**: the basket, the shared order, the shipping page and the buyer's two account pages. Each is one visitor's own, and an indexed copy is either an empty cart standing for a page of the shop or an order handed to whoever searched for it. The basket keeps `follow`, its links back to the products being worth passing on (04/09/2026)
- New `RobotsTest`, over every template extending the site layout rather than a list kept by hand: a page added tomorrow and left out of the indexes by nobody is caught (04/09/2026)
- New drawer guard in `ConfigsJsonTest`: a `group` is either one of `Config::GROUPS` or named by this bundle, which then ships its `label.group_*` in the `config` domain - a drawer named and not labelled reads as that raw key on the "pick a group" screen (04/09/2026)
- The README and the checkout skill state the drawer the shop's senders sit in, and that no page of this bundle is offered to a search engine (04/09/2026)

## v6.8.0

The webhook answers on one url

- **`/shop/stripe/webhook` no longer answers.** The url ShopBundle served up to its v1.12 was kept alongside `/payment/webhook/{gateway}` so a shop upgrading had a day to move its Stripe dashboard over; it is gone now. A dashboard still declaring it collects a 404 on every event, which Stripe retries and then drops - see UPGRADE.md. Editing the endpoint at Stripe keeps its signing secret, so `stripe-webhook-secret` has nothing to change (03/09/2026) [BC-Break]
- **The `payment_shipping` block is now cached.** The kind was registered `cacheable: false`, its amounts being read off the shipping grid, `shop-shipping-free` and `shop-currency` at render time - none of which a `Block` event signals a change of, so a cached copy outlived it. New `PaymentBlockCacheTagProvider` puts a tag of its own on the kind's entry through UiBundle's `BlockCacheTagProviderInterface` (03/09/2026)
- **New `PaymentCacheInvalidationListener`**, which drops that tag whenever a `ShippingZone` or a `ShippingRate` is written, or one of the two settings the block reads is saved - once per flush and not once per row, the back office saving a whole settings group at a time (03/09/2026)

## v6.7.0

A bar carries the basket down every page

- **This bundle's own javascript is now run rather than read**, through the harness `c975L/UiBundle` ships (`Testing\JsCase`, hence the `c975l/core-bundle` floor at `^1.21` and `chrome-php/chrome` in `require-dev`): 36 scenarios over `basket.js`, `gift-card.js` and `handlers.js`, where this bundle had none. All it declares is where its assets are (`tests/Assets/JsCase`) (02/09/2026)
- **The amounts the basket rewrites are now checked as the customer reads them.** They are written through `Intl`, so it is the browser that decides the separator, the place of the symbol and the space before it - and these totals are recomputed beside the ones Twig rendered with `format_currency`, the two disagreeing being the one thing a shop cannot afford. A file can be read for the call; only a browser answers `55,00 €` (02/09/2026)
- The rest of what the basket promises is held to as well: the whole document asks for the basket once however many blocks show it, a basket that could not be loaded is said and asked for again rather than the failure being handed out, a gift card worth more than the basket leaves nothing to pay instead of printing the amount the other way round, a code left in the field is applied on the way to the coordinates - and its refusal keeps the customer on the basket with the server's own sentence - a file already bought cannot be added twice, and the block that changed the basket hands the others what it got rather than sending them back to the server (02/09/2026)
- The borrowing at the top of `handlers.js` is now a checked contract rather than a comment: `getLanguage` and `translate` are UiBundle's own, taken as they stand and given this bundle's catalogue to read, which works only because both read `this.translations`. Asking the borrowed method for a word only this catalogue holds is what says so, and it is the day either of them reaches for its own module's catalogue that this stops being true - silently (02/09/2026)
- `gift-card.js` is held to the property the whole arrangement exists for: the code is nowhere in the markup until somebody rubs the panel off, a second press asks for nothing, and a card whose request failed keeps its panel so it can be rubbed again - a card left with neither a code nor a panel saying nothing at all (02/09/2026)
- `GiftCardMarkupTest` was narrowed to what a scenario cannot see rather than kept alongside: the targets the controller declares and the class it writes are now proven by running it, and what stayed is the template's own `data-giftCard-*`, the barrel entry, and the stylesheet that actually paints the rubbed-off panel (02/09/2026)
- **New `PaymentDemoFixtureProvider`**: two shipping zones and their weight brackets, the country the shop is in and everything around it at another price - a grid is what a shop decided before anyone ordered anything, and a screen showing none says nothing about how a bracket reads. The orders themselves are not here: an order copies what it holds, so it can only be written beside a catalogue (01/09/2026)
- `PaymentAlertProvider` reads `site-role-admin` as it stands: `ConfigService` already guards that very entry against being empty, so the `ROLE_ADMIN` repeated here was a second source of truth for one setting (01/09/2026)
- The invoice fixture no longer carries a real seller's name, postal address and e-mail: `Editions Exemple`, `1 rue Exemple, 75000 Paris` and `contact@example.com` stand in their place (01/09/2026)
- **New `<twig:c975LPayment:Basket:Navbar/>`**, placed once in a site's layout: the bar shown at the bottom of the page as soon as the basket holds something, its count and its total kept up to date by `basket.js`, hidden while the basket is empty (02/09/2026)
- **New `set_timezone` route** (`TimezoneController`): the browser's own timezone held in the session, so the dates this bundle prints read in the hour of whoever is reading them (02/09/2026)
- Only a known identifier is kept in that session entry, anything else breaking every page that prints an hour until the session is emptied (02/09/2026)
- **The back office speaks its own screens**: a `narration` on each of the five menu entries and on every guided step, 55 keys shipped in `payment_narration.{en,fr}.xlf` (02/09/2026)
- New `NarrationCatalogueTest`, a narration being declared in an array and never drawn - nothing else sees a key missing from a catalogue, or one nothing declares any more (02/09/2026)
- The shipping rates collection carries a `data-shipping-rates` row attribute, EasyAdmin putting no id on a collection's row for the `payment-shipping-grid` project to point at (02/09/2026)
- `BasketItemProviderInterface::toBasketData()` states the shape it returns: what `item` must carry, and the `url` a `parent` names when its page is not reached by `<kind>_display` (02/09/2026)
- A parent carrying no `image` no longer breaks `Basket:Item` under `strict_variables`, the key being guarded like its two neighbours (02/09/2026)
- The demo grid gains its catch-all zone, without which the shipping health check warned on the very screen a demo shows and every other country shipped free (02/09/2026)
- `StripeGatewayTest` hands Stripe's HTTP client back, `ApiRequestor` holding it statically (02/09/2026)
- The invoice mentions help no longer quotes an article of the French tax code, the setting being read by shops under other regimes (02/09/2026)
- The README states the basket bar, the `set_timezone` route and the demo grid; the three skills state the shape of a basket line, the restricted key and the bar (02/09/2026)
- **A key restricted to Checkout alone now passes the credentials check.** `StripeGateway::verifyCredentials()` asked Stripe for the account the key belongs to, an endpoint a restricted key is refused on for lack of a permission no payment ever uses - so a site charging perfectly well was reported as broken by the health check. It lists a single Checkout Session instead, which asks for nothing the bundle does not already need to open a checkout (02/09/2026)

## v6.6.0

The basket names no shop

- **A site holding the basket without ShopBundle no longer 500s** on `/shop/basket/display`: the basket pages called `c975LShop:Shop:ViewButton` and `c975LShop:Product:Recommendations`, components of a bundle this one only suggests (31/08/2026)
- ShopBundle is the surcouche of this bundle, not the reverse - nothing here names a shop route, a shop component or a shop template any more (31/08/2026)
- **New `CatalogueBasketItemProviderInterface`**, optional beside `BasketItemProviderInterface`: `getCatalogueUrl(): ?string`, the listing the "continue shopping" button sends the customer back to, generated by the selling bundle itself (31/08/2026)
- `BasketItemProviderRegistry::getCatalogueUrl()` takes the first listing installed; with none, the button is not drawn rather than pointing at a route no site declares (31/08/2026)
- New `payment_catalogue_url()` Twig function, what `Basket:ContinueShoppingButton` is drawn from (31/08/2026)
- `Basket:ContinueShoppingButton` replaces the five calls to ShopBundle's own `Shop:ViewButton`, one button for the basket rather than two doing the same (31/08/2026)
- **`BasketRecommendationProviderInterface::getTemplate()`**, the template drawing what `getRecommendations()` returns - the entries are the provider's own entities, so is the markup showing them (31/08/2026) [BC-Break] see [UPGRADE.md](UPGRADE.md)
- `BasketRecommendationRegistry::getTemplate()` answers that of the same first provider, null when none is installed, the strip then being left out (31/08/2026)
- The download links of the confirmation e-mail carry their own address, built by the bundle owning the route, `Basket:DownloadLinks` laying out what it is handed as `Basket:Downloads` already did (31/08/2026) [BC-Break] see [UPGRADE.md](UPGRADE.md)
- The README, `UPGRADE.md` and the `c975l-payment-items` and `c975l-payment-checkout` skills state the catalogue, the recommendation template and the links the download e-mail carries (31/08/2026)

## v6.5.0

Delivery is priced on a grid of zones and weight tiers

- New `WeighableBasketItemProviderInterface`, optional beside `BasketItemProviderInterface`: `getWeight(array $itemData): ?int`, the weight of one line in grams, quantity included (31/08/2026)
- Kept apart rather than added to `BasketItemProviderInterface`, a provider selling nothing that ships staying valid without it — and no implementor breaking on upgrade (31/08/2026)
- Null for a download, a service or an unweighed article, added up as nothing rather than as zero (31/08/2026)

### The shipping grid

- **New `ShippingZone` and `ShippingRate`**, a delivery grid written in the back office: a zone groups the countries posted at one tariff and carries its weight tiers, edited in one screen (31/08/2026) **Needs db migration** see [UPGRADE.md](UPGRADE.md)
- A parcel is charged at the first tier it fits in, the ceiling included, the boundless tier catching what the others do not (31/08/2026)
- The zone naming no country is the default one, where a country named nowhere else falls (31/08/2026)
- **Nothing written is nothing charged**: no zone, no default zone, or no tier covering the parcel, and the delivery is free (31/08/2026)
- New `ShippingRateResolverInterface` and its `payment_shipping_from()` Twig function, which the shipping block states delivery from (31/08/2026)
- **`shop-shipping` is removed**, the grid replacing the single flat rate (31/08/2026) [BC-Break] see [UPGRADE.md](UPGRADE.md)
- New `shop-shipping-country`: the country the basket page estimates delivery on before an address is given (31/08/2026)
- `validate()` counts the basket again once the address is bound, so an order is charged for where it actually goes and not for the estimate (31/08/2026)
- **Delivery costing more than the estimate refuses the order** rather than charging it silently, the customer being sent back to the basket now saying the true price (31/08/2026)
- A promotional code worth less on the refreshed totals refuses the order too, `assertCodeStillHolds()` reading those of before the refresh (31/08/2026)
- `CoordinatesType` asks for the country in a list rather than in a free text, storing its ISO code (31/08/2026) [BC-Break]
- The parcel label, the invoice and the order page spell the country out rather than showing its ISO code (31/08/2026)
- **A free-shipping threshold left unset is no threshold at all**, where it used to make `$total < null` false and charge no delivery on any basket (31/08/2026) [BC-Break]
- **The packaging is not weighed**, a tier being written for the parcel the carrier puts on the scales and not for what it holds (31/08/2026)
- New `ShippingHealthCheckProvider`: an empty grid, a missing or duplicated default zone, and a zone without a boundless tier are reported rather than found on a month of orders (31/08/2026)
- Site-wide, its rows keyed on the site root and translated, the zones summed on one row rather than one per zone (31/08/2026)
- The README, `UPGRADE.md` and the `c975l-payment-checkout` and `c975l-payment-items` skills state the grid, the weight and the threshold (31/08/2026)
- Added `tests/Twig/ShippingExtensionTest.php`, covering what a page states and the grid that states nothing (31/08/2026)
- Added `tests/Form/ShippingRateTypeTest.php`, covering the boundless ceiling and the shop's own currency (31/08/2026)
- `CoordinatesTypeTest` checks the country is picked from a list (31/08/2026)

## v6.4.1

The block picker draws the shipping block rather than framing it

- The `payment_shipping` block has its own silhouette in the back-office picker (30/08/2026)
- `StylesheetProvider` implements `BundleStylesheetManagementProviderInterface` (30/08/2026)
- `RevolutOrderReader` reads the basket id and the order id in their own methods (30/08/2026)
- `StripeSessionReader` reads the basket id, the payment intent and the method in their own methods (30/08/2026)
- `RevolutGateway` totals and describes the order in its own method (30/08/2026)
- `validate()` asserts the code then the items, each in its own method (30/08/2026)
- `validate()` collects the providers' checkout data in its own method (30/08/2026)
- `addItem()` reads what the call asks for in its own method (30/08/2026)
- `addItem()` writes the line on the basket's items in its own method (30/08/2026)
- The `@return array{...}` of `readAddition()` and `totalAndDescription()` are docblocks, so PHPStan reads them (30/08/2026)
- `phpmd.xml.dist` states which rules PHP Mess Detector reads the bundle against (30/08/2026)
- The `phpDoc.parseError` ignore is scoped to the two files carrying a PHPMD marker (30/08/2026)
- Codacy excludes `public/`, `tests/` and the minified files at the repository root too (30/08/2026)
- The basket and gift card controllers build their strings with template literals (30/08/2026)
- The gift card controller drops the binding of a catch that never reads it (30/08/2026)
- `BasketAdditionTest` covers what a second addition does to a line already held (30/08/2026)
- `StylesheetProviderTest` checks every pickable kind has its silhouette (30/08/2026)
- `RevolutOrderReaderTest` covers the refused order id, and the order no payment answers for (30/08/2026)

## v6.4.0

An invoice states who issued it the day it was issued

- `InvoiceService::assign()` freezes the seller block and the legal mentions on the order, with its number (30/08/2026) **Needs db migration** see [UPGRADE.md](UPGRADE.md)
- `Basket` gained `invoice_seller`, `invoice_seller_address`, `invoice_seller_email` and `invoice_mentions`, written by `setInvoiceIssuer()` alone (30/08/2026)
- The invoice PDF reads the frozen issuer, and falls back on the configuration for the orders billed before (30/08/2026)
- A config slug left blank freezes `null` rather than `''`, so a shop that has not said who it is yet keeps reading the live values (30/08/2026)
- The template prints the frozen seller instead of `legal_var()`, formatting each value where it is printed (30/08/2026)
- The README and the `c975l-payment-checkout` skill state the freeze and its fallback (30/08/2026)
- Added five cases to `InvoiceServiceTest` covering the freeze, the fallback and the blank slugs (30/08/2026)
- Added `tests/Templates/InvoiceSellerTest.php`, guarding the seller block against a `legal_var()` coming back (30/08/2026)

## v6.3.3

Logo modified

## v6.3.2

The dashboard says when no copy of the order emails is kept

- `PaymentAlertProvider` warns while `shop-email-bcc` is empty: the order confirmations and download links then leave without the blind copy that is the shop's only record of them (26/08/2026)
- The alert links to the email group of the config listing, where the entry to fill in sits (26/08/2026)
- A `shop-email-*` key holding whitespace alone now counts as blank, instead of building an `Address` that throws (26/08/2026)
- The README states the `shop-email-*` envelope, its fallback and the archive alert (26/08/2026)
- The `c975l-payment-checkout` and `c975l-payment-gateway` skills state the same (26/08/2026)

## v6.3.1

A released version is what is asked for

- `c975l/core-bundle` is required from `^1.17.4` and no longer from `^1.18`, a version that was never released - the constraint v6.3.0 carries, so a site asking for it resolves nothing (25/08/2026)

## v6.3.0

The shop says whether its orders travel with their documents

- Added the `payment-email-attachments` config, `false` by default: whether an order email carries the files its template has ticked (25/08/2026)
- `BasketEmailFactory` reads it before asking for any attachment, so nothing is drawn while it is off (25/08/2026)
- Added the toggle tile flipping it from the dashboard, beside the test-mode one (25/08/2026)
- The tile is painted as a warning while the sending is off, an order confirmed without its invoice and its terms being the state worth an eye (25/08/2026)
- `PaymentShortcutController` flips both tiles through one `toggle()`, the route name being the CSRF token id and the flash key its own suffix (25/08/2026)
- Requires `c975l/core-bundle` `^1.18`, for the `HealthCheckSiteWideInterface` below (25/08/2026)
- `BasketIntegrityHealthCheckProvider` declares itself site-wide, its six rows having been listed among the pages (25/08/2026)
- Added the `payment-email-attachments` and `payment-basket-integrity` guided projects, at 7015 and 7070 (25/08/2026)
- Added the `label.payment_email_attachments*`, `description.payment_email_attachments` and `flash.payment_email_attachments_*` keys in the three locales (25/08/2026)
- The `c975l-payment-checkout` skill states the switch, and that the factory is the only place it is read (25/08/2026)
- Added `GalleryShowcaseProvider`, `payment_shipping` being the only block kind the showcase had no example of (25/08/2026)
- `Basket:Shipping` takes `shipping`, `free` and `currency` as optional props, each falling back to its own configuration (25/08/2026)
- Added `tests/Service/GalleryShowcaseProviderTest.php` and `tests/Templates/ShippingTest.php` (25/08/2026)

## v6.2.1

The basket answers a body it cannot read rather than crashing on it

- `BasketService::addItem()` reads and checks the body before creating anything (24/08/2026)
- A refused call no longer leaves the empty basket it had just created behind it (24/08/2026)
- A kind no provider answers for is refused rather than reaching the registry (24/08/2026)
- `deleteItem()` and `applyCode()` read their body through the same `readPayload()` (24/08/2026)
- The three basket routes answer 400 on an unreadable body, where they answered 500 (24/08/2026)
- `BasketServiceInterface` states the `BadRequestHttpException` the three methods now throw (24/08/2026)
- Added `tests/Service/BasketMalformedRequestTest.php`, pinning the four refusals and the empty code that is not one (24/08/2026)

## v6.2.0

The orders check out against their own payments, weekly

- Requires `c975l/core-bundle` `^1.16`, which the checkout line and the datagrid wrapper read from (24/08/2026)
- Added `BasketIntegrityHealthCheckProvider`, six weekly checks under the `basket-integrity` kind (24/08/2026)
- They report a charge whose order was never delivered, an order delivered with no payment, an amount or currency off `Basket::getPayable()`, a delivered order without its invoice number, lines that do not add up, and a payable basket holding an article the catalogue no longer has (24/08/2026)
- Added `BasketIntegrityHealthCheckAdviceProvider`, listing the orders behind each count, one link apiece (24/08/2026)
- Each check is guarded on its own, `HealthCheckRunner` dropping every row of a provider that throws (24/08/2026)
- The six checks leave the test orders out, the queries themselves filtering on `Basket::$testMode` (24/08/2026)
- Orders are read twelve months back, and a payment confirmed within the hour is left alone (24/08/2026)
- Added `BasketRepository::findDeliveredWithoutFinishedPayment()`, `findWithPaymentAmountMismatch()`, `findDeliveredWithoutNumber()`, `findOrdersSince()` and `findPayable()` (24/08/2026)
- Added `PaymentRepository::findFinishedWithoutDeliveredBasket()` (24/08/2026)
- Added the `label.health_check_basket_*` and `label.health_check_advice_basket_*` keys to the `payment` catalogs (24/08/2026)
- The four gateway keys carry the *info* severity instead of *danger* (24/08/2026)
- `Payment::getId()` returns `?int`, like its own column and like every other entity's (24/08/2026)
- The reminder of an unpaid order is sent without being asked for, being the follow-up of an order the customer placed themselves (24/08/2026) [BC-Break]
- Removed the `reminderConsent` box from `CoordinatesType` and `label.reminder_consent` from the `payment` catalogs (24/08/2026) [BC-Break]
- Replaced `Basket::$reminderConsent` with `$reminderOptOutAt` (24/08/2026) [BC-Break] **Needs db migration** see [UPGRADE.md](UPGRADE.md)
- Added the `basket_reminder_unsubscribe` route, one click and no confirmation step (24/08/2026)
- Added the `basket/reminder_unsubscribed.html.twig` page it renders (24/08/2026)
- Both reminders carry the new `reminder_unsubscribe` slot, backfilled into the sites seeded before it (24/08/2026)
- The link is built on the same share token as the reminder's own payment link, minted once for the two (24/08/2026)
- `findToRemind()` leaves the payment links out (24/08/2026)
- Added `label.basket_reminder_unsubscribe`, `label.basket_reminder_unsubscribed` and `text.basket_reminder_unsubscribed` to the `payment` catalogs (24/08/2026)
- The checkout no longer asks for a GDPR consent, what it processes being what the contract needs (24/08/2026) [BC-Break]
- `Basket:Validation` prints `text.gdpr_information` instead, read from UiBundle's `ui` catalog and linking to the page `url-privacy-policy` names (24/08/2026)
- The checkout fields no longer carry a `placeholder`, their label saying what is asked (`CoordinatesType`) (24/08/2026)
- Dropped `placeholder.gift_card_recipient_message` from the `payment` catalogs (24/08/2026)
- The checkout says how long a shared order stays payable, read from the new `payment-share-validity` setting (24/08/2026)
- The Discounts and Gift cards indexes draw their row actions as icons alone (24/08/2026)
- Both wrap their datagrid in `.table-responsive`, which holds with UiBundle's `management/_datagrid.scss` (24/08/2026)
- A gift card can be deleted again, the balance going with it where the *active* switch only takes it out of circulation (24/08/2026)
- `label.test_mode` becomes `label.test` and `label.code` becomes `label.gift_card_code` on the two screens (24/08/2026)
- The README gains a *What the orders are checked for* section, and states the reminder's way out, `payment-share-validity` and the checkout's information line (24/08/2026)
- The `c975l-payment-checkout` skill states the same three, plus the six checks and their rules (24/08/2026)
- UPGRADE.md walks a shop through the column, the backlog of baskets it reopens, the slot to backfill and the setting to fill in (24/08/2026)
- Added `BasketIntegrityHealthCheckProviderTest`, `BasketIntegrityHealthCheckAdviceProviderTest` and `PaymentRepositoryTest` (24/08/2026)
- Added `CheckoutGdprInformationTest`, locking the information line, its catalog and its guard (24/08/2026)
- Extended `BasketControllerTest`, `BasketRepositoryTest`, `BasketReminderServiceTest`, `PaymentEmailTemplateProviderTest` and `CoordinatesTypeTest` (24/08/2026)

## v6.1.1

Guided projects moved into the 7000 block

- The six guided projects run at 7010 to 7060, the block `GuidedProjectProviderInterface` reserves this bundle (23/08/2026)
- The provider and its test read that range off the interface docblock rather than recopying every bundle's own (23/08/2026)

## v6.1.0

Revolut, discount codes, gift cards and shared payment

- Added `Gateway\RevolutGateway`, a second provider behind the same contract - its Merchant API called over the http client, and nothing of its shapes leaving the class (23/08/2026)
- Added `Gateway\RevolutOrderReader`, the step deciding whether a Revolut order says paid, read the same way by the signed webhook and by the customer's return (23/08/2026)
- Added the `revolut-secret`, `revolut-secret-test`, `revolut-webhook-secret` and `revolut-webhook-secret-test` settings, the sandbox and the live account being two accounts at Revolut (23/08/2026)
- Added `c975l:payment:revolut:webhook`: Revolut offers no screen to declare one and hands its signing secret over once, `--replace` to declare it again (23/08/2026)
- `composer.json` requires `symfony/http-client`, which is what Revolut is called over (23/08/2026)
- Added `PaymentGatewayRegistry::getOffered()` and the `payment_gateways()` Twig function, a provider being offered as soon as its keys are stored (23/08/2026)
- `payment-gateway` names only the provider the basket pre-selects, and no longer the one the shop charges with (23/08/2026) [BC-Break]
- Added `Basket:GatewayChoice`, the radio the customer picks a provider with, which says nothing on a shop offering one (23/08/2026)
- `validate()` reads the provider asked for and refuses one holding no key, the payment row recording which one charged (23/08/2026)
- `readReturn()` takes the reference kept on the payment, a provider writing nothing of its own into the return url having that and nothing else to look it up by (23/08/2026) [BC-Break]
- `PaymentAlertProvider` speaks up when no provider at all holds a key, the default alone holding none no longer reading as a shop that cannot sell (23/08/2026)
- `GatewayHealthCheckProvider` checks every offered provider rather than the default one (23/08/2026)
- `Basket:TestMode` names the test card of each offered provider, and no longer Stripe's alone (23/08/2026)
- Added `label.choose_gateway`, `label.gateway_stripe`, `label.gateway_revolut` and `label.test_mode_revolut_card` to the `payment` catalogs (23/08/2026)
- Added `Management\ProcedureProvider` and `config/procedures.json`, the Revolut setup written out as a back-office procedure in the three locales (23/08/2026)
- Added `tests/Gateway/RevolutGatewayTest.php`, `tests/Gateway/RevolutOrderReaderTest.php`, `tests/Command/RevolutWebhookCommandTest.php`, `tests/Management/ProcedureProviderTest.php` and `tests/Twig/GatewayExtensionTest.php` (23/08/2026)
- The README gained a `Configure Revolut` and an `Offering several providers` section (23/08/2026)
- `MenuProvider` adds the **Discounts** and **Gift cards** entries, the four reading their description from a `label.info_*` key (23/08/2026)
- Added four guided projects at orders 220 to 250: the payment link, issuing a gift card, a discount code and the shipping costs (23/08/2026)
- Added `Basket::$testMode`, stamped at validation - an order placed with test keys is never invoiced, a rehearsal leaving no gap in the sequence (23/08/2026)
- Added the `payment-gift-card-validity` setting, how long a card issued today stands (23/08/2026)
- Added the new settings' labels and help texts to the `site_config` catalogs (23/08/2026)
- The README documents the card as a file, the `gift_card_pdf` and `basket_invoice_pdf` routes, and `payment_vat_rate()` (23/08/2026)
- `c975l-payment-checkout` covers the printed card and the per-line rate, `c975l-payment-gateway` the checkout domains and their CSP (23/08/2026)
- Added `tests/Repository/DiscountRepositoryTest.php` and `tests/Repository/GiftCardRepositoryTest.php`, the switch, the dates and the quota read back off the claiming statements themselves (23/08/2026)
- Added a `config/whatsnew.json` entry for Revolut and one for the printed card, the day's five blocks folded into one (23/08/2026)
- `UPGRADE.md` names its pending section `v6.0 > v6.1`, the form every other section of the file takes (23/08/2026)
- `UPGRADE.md` states what the move to admin-composed e-mails costs an app that overrode one of the four Twig bodies, which the ChangeLog marked a BC-break without ever writing the recipe (23/08/2026)
- Added `VatCalculator::lineRate()` and the `payment_vat_rate()` Twig function, the one place a line's own rate is read - a gift card and a line taxed at no rate answering null rather than zero (23/08/2026)
- The rate an article is taxed at is stated on its line, on the basket page, in the order emails and on the invoice, which carries a column of its own for it (23/08/2026)
- A line taxed at no rate is left blank rather than printed as "0 %", what a shop charges no VAT on being its own mentions to explain (23/08/2026)
- Added the `label.vat` and `label.vat_rate` keys in the three locales (23/08/2026)
- Added `tests/Templates/VatPerLineTest.php` (23/08/2026)
- An order covered in full by a code or a gift card hands its providers the checkout data too, `onBasketValidated()` no longer being skipped by the free path (23/08/2026)
- `confirmReturn()` only drops the session's basket when the session names that very order, a payer settling a shared one keeping their own (23/08/2026)
- The discount code is printed on the basket its holder edits and nowhere else, a shared order's pages no longer handing a gift card's code to whoever settles it (23/08/2026)
- `validate()` reads the code again before freezing the order, and refuses one that stopped applying since the basket was last touched (23/08/2026)
- Added the `error.code_changed` key in the three locales (23/08/2026)
- `DiscountRepository::claimUse()` and `GiftCardRepository::claimAmount()` test the switch and the validity dates as well as the quota and the balance, so a code turned off or expired is no longer spent (23/08/2026)
- `BasketRetentionService` logs every abandoned order before removing it - its number, its figures and its gateway references, no personal data - "taken and never confirmed" being indistinguishable from "never paid" (23/08/2026)
- `VatCalculator::spread()` no longer divides by zero on a basket whose taxed lines are all sold for nothing (23/08/2026)
- Added `BasketAccountLinkSubscriber` and `BasketRepository::attachOrphansTo()`: the orders placed as a guest become the customer's the day that address signs in, whichever door they came through (23/08/2026)
- Only ever for an account whose address was proved (`isEnabled`), and only on paid or shipped orders (23/08/2026)
- Added the `account_invitation` slot and the `Basket:AccountInvitation` component: an order left by a guest invites its buyer to open an account, on its own page and in its confirmation email (23/08/2026)
- Offered once the payment went through and never during the checkout, and only on a site where a provider offers a one-click sign-in (23/08/2026)
- The email variant links back to the order's page rather than carrying the sign-in itself, which a mailbox starts badly and antispam scanners follow (23/08/2026)
- Added `BasketService::createPaymentLink()` and its `BasketServiceInterface` declaration, an order written for something the catalogue does not sell and handed over as a link (23/08/2026) [BC-Break]
- Added `Provider\PaymentLinkItemProvider` and `Contract\PaymentLinkItem`, the one item this bundle sells for itself - a line whose label and price are typed instead of picked (23/08/2026)
- The link's order is frozen exactly as a shared one is, so the checkout, the webhook, the payment row and the back-office read it as the order it is (23/08/2026)
- `findItem()` answers null and `validateAddition()` refuses: a payment link is minted in the back-office and can never be added from a page (23/08/2026)
- Added the `paymentLink` action to `BasketCrudController` and `templates/management/payment_link.html.twig`, the form writing one and the address it hands back (23/08/2026)
- Added the `basket_short_pay` route, `/pay/{shareToken}` - the payer's page at an address 28 characters shorter, which is what a text message is short of (23/08/2026)
- `createPaymentLink()` hands back that short address, the share token being unique in its own right and the number beside it guarding nothing (23/08/2026)
- The page a customer shares their own order from carries that same short address, which they send by text message as readily as by e-mail (23/08/2026)
- `/pay/` reads its token whatever its case, lower-cased before the query rather than left to the site's collation: this address is dictated and retyped (23/08/2026)
- Added the `payment-link-vat-rate` setting, the rate taken out of what the shop typed - prices being held VAT included everywhere here (23/08/2026)
- A link's line is counted as a service, so a settled one never joins the orders left to ship (23/08/2026)
- The order confirmation is only dispatched to an order that names somebody: `EmailService` falling back on the site's own address would send the customer's confirmation to the shop (23/08/2026)
- A checkout line whose item hangs under no catalogue entry is named by its own label, and no longer by an empty pair of brackets (23/08/2026)
- `Basket:Item` draws a line naming no parent without a link and without a picture, instead of asking for a route that was never declared (23/08/2026)
- The invoice names a line hanging under no catalogue entry by its own label, an accounting document no longer printing an empty pair of brackets (23/08/2026)
- Added `tests/Provider/PaymentLinkItemProviderTest.php`, `tests/Service/PaymentLinkTest.php` and `tests/Assets/PaymentLinkMarkupTest.php`, and extended `BasketControllerTest` with the short address (23/08/2026)
- `BasketRepositoryTest` reads the two clauses keeping an order nobody consented for out of the reminders, a guarantee that was until now an accident of defaults (23/08/2026)
- The README gained a `Payment links` section, and `UPGRADE.md` states the new interface method and the new setting (23/08/2026)
- Added a `config/whatsnew.json` entry for the payment links (23/08/2026)
- Added `BasketRepository::hasPaidFor()`, the one question a paywall asks: has this buyer paid for this item, in whatever order and however long ago - by account or by address, as the two finders it reads (23/08/2026)
- Added `Basket::holdsItem()`, which answers it for one order: the items being stored as `items[kind][id]`, no search written in SQL and no database dialect to please (23/08/2026)
- Added `BasketPaidForTest`, covering the kind, the id typed on either side and a buyer with no order at all (23/08/2026)
- The README and the `c975l-payment-items` skill document it as what it is - showing a paid media in the page, never to be confused with downloading a bought file (23/08/2026)
- The README no longer promises a bought file is downloadable from the customer area however long ago its emailed link expired: the page lists the links the delivery made, for as long as they last (23/08/2026)
- Added `BasketRepository::findPaidByEmail()`, which is how an order is found for a visitor who never opened an account - by address and in lower case on both sides (23/08/2026)
- The six basket emails are composed from admin-editable `EmailTemplate` rows, and from nothing else: the Twig bodies beside them are gone (23/08/2026) [BC-Break]
- Added `PaymentEmailTemplateProvider`, declaring the six emails in French, English and Spanish (23/08/2026)
- Every declared sentence is read from `translations/payment.*.xlf`, so the catalogue is the one place this bundle's default wording lives (23/08/2026)
- `label.download_instructions` carries the whole sentence and a `%days%` parameter, instead of being glued to `label.days` at render time (23/08/2026)
- Removed the `Basket:ItemsReminder` component and the six `templates/emails/*.html.twig` bodies, which duplicated the wording the templates now hold (23/08/2026) [BC-Break]
- `BasketEmailFactory` refuses an email with no body rather than sending a blank one (23/08/2026)
- A paid order is invoiced: `Entity\InvoiceSequence`, `Service\InvoiceService` and a number drawn once in `paid()`, so the sequence holds no gap and no repeat (23/08/2026)
- Added the `basket_invoice_pdf` route, an **Invoice** back-office action and a link on the customer's own order page (23/08/2026)
- Added `Email\InvoiceAttachmentProvider`, so a shop ticks its invoice onto whichever emails it wants it on (23/08/2026)
- Added the `shop-invoice-prefix` and `shop-invoice-mentions` configs, what an invoice is numbered and what it states at its foot (23/08/2026)
- Added the **Address labels** action: the orders still to post, ten to an A4 at 105 x 57 mm (23/08/2026)
- Added `BasketRepository::findAwaitingShipping()` (23/08/2026)
- An invoice carries a date of its own: reading the order's last change would redate a document the customer already holds (23/08/2026)
- Added `InvoiceServiceTest`, `InvoiceAttachmentProviderTest` and `ShippingLabelsSheetTest` (23/08/2026)
- A gift card can be sent straight to whoever it was bought for: two optional checkout fields, and a `gift_card_recipient` email beside the buyer's confirmation (23/08/2026)
- That email carries the amount, the buyer's word and the card's address, and no code - it travels through a mailbox that is not the buyer's (23/08/2026)
- Added `GiftCardRecipientMessage` and its handler, dispatched apart so a bounced recipient address never costs the buyer their confirmation (23/08/2026)
- `BasketEmailFactory::create()` and `BasketEmailSender::send()` take an address other than the buyer's (23/08/2026)
- Added the `gift_cards_shared` and `gift_card_message` slots, and the `Basket:GiftCardsShared` component (23/08/2026)
- Every basket email carries the documents its `EmailTemplate` row was ticked for, drawn through UiBundle's `EmailAttachmentRegistry` (23/08/2026)
- `BasketEmailFactory` hands the order and the language it was placed in to whoever draws them, so a shop attaches its terms of sale by ticking one box (23/08/2026)
- The order's lines can no longer be taken out of a composed order email, only moved (23/08/2026)
- Added `BasketEmailSender`, the one place an email is written in the language the order was placed in (23/08/2026)
- Added `Basket::$locale`, stamped at validation - the reminder and the shipping notice are sent from where the customer's request no longer is (23/08/2026)
- Split `basket_reminder` into `basket_reminder_first` and `basket_reminder_second`, an email block carrying no conditional (23/08/2026)
- Added the eight slot templates the composed emails are filled from (23/08/2026)
- `download_information` reads `expiration_days`, not `expirationDays` (23/08/2026) [BC-Break]
- The shared payment page says the customer's own words when reached from a reminder (23/08/2026)
- Added `label.reminder_pay_explanation` to the `payment` catalogs (23/08/2026)
- Added `tests/Email/BasketEmailSenderTest.php` and `tests/Email/PaymentEmailTemplateProviderTest.php` (23/08/2026)
- Added `Entity\Discount` and `Entity\GiftCard`, a promotional code and a balance the basket's one code field both take (23/08/2026)
- Added `Service\BasketCodeService`, telling a promotional code from a gift card and allowing one per basket (23/08/2026)
- Added `Service\GiftCardService`, minting a card from a purchase or by hand (23/08/2026)
- Added `DiscountCrudController`, `GiftCardCrudController` and the page issuing a card by hand (23/08/2026)
- Added `DiscountRepository` and `GiftCardRepository` (23/08/2026)
- Added `Basket:GiftCards` and the `payment_gift_cards()` Twig function, the cards an order bought (23/08/2026)
- A code is spent when the payment is confirmed and nowhere else (23/08/2026)
- Added `BasketService::payShared()` and `Basket::$shareToken`, an order frozen and handed over for somebody else to settle (23/08/2026)
- Added the `basket_shared`, `basket_shared_pay` and `basket_shared_paid` routes and their three templates (23/08/2026)
- The payer's page shows what is bought and nothing of who it is for, the share token deliberately not the security token (23/08/2026)
- `composer.json` requires `c975l/core-bundle` `^1.14`, the version naming `ShortcutProviderInterface::CATEGORY_TOGGLE` (23/08/2026) [BC-Break]
- `SkillsTest` reads a typed class constant, `const int UNVALIDATED_DAYS` no longer reading as absent (23/08/2026)
- Added `tests/Twig/VatExtensionTest.php`, `tests/Twig/GiftCardExtensionTest.php` and `tests/Form/CoordinatesTypeTest.php` (23/08/2026)
- The README gained a `Codes and gift cards` and a `Paying for somebody else` section, and the five routes they add (23/08/2026)
- `c975l-payment-checkout` covers the codes, the VAT, the shared payment, the recovery and the retention (23/08/2026)
- `c975l-payment-items` states that a provider hands over the links its delivery made, with their `expiresAt` (23/08/2026)
- Added a `config/whatsnew.json` entry for the codes and the gift cards (23/08/2026)
- Added `BasketRetentionService`, which holds how long every kind of basket lives and the nightly pass that enforces it (23/08/2026)
- Baskets validated but never paid are deleted after 30 days, their postal address with them (23/08/2026)
- Orders are archived after 2 years and deleted after 10, counted from the close of the accounting year (23/08/2026)
- Deleting a basket now deletes the payment attached to it, the `OneToOne` carrying no cascade (23/08/2026)
- Added `archived` to `Basket`, and the back-office list shows the archived orders behind their own action only (23/08/2026)
- Added `BasketReminderService`, reminding the customers who left an order unpaid on the first and the seventh day (23/08/2026)
- Added `remindersSent` and `reminderConsent` to `Basket`, the count deliberately kept off `modification` (23/08/2026)
- `CoordinatesType` asks for the consent the reminder needs, the one box of the checkout that is not required (23/08/2026)
- Added the `basket_reminder` email template (23/08/2026)
- Added `label.archived`, `label.basket_reminder`, `label.basket_reminder_first`, `label.basket_reminder_second`, `label.basket_reminder_pay`, `label.basket_reminder_ignore` and `label.reminder_consent` to the `payment` catalogs (23/08/2026)
- Renamed `c975l:shop:baskets:delete` to `c975l:payment:baskets:retention`, which now archives as well as deletes (23/08/2026) [BC-Break]
- Added `c975l:payment:baskets:remind`, scheduled mid-morning rather than at night (23/08/2026)
- `BasketServiceInterface::deleteUnvalidated()` and `BasketService::UNVALIDATED_DAYS` moved to `BasketRetentionService` (23/08/2026) [BC-Break]
- The batched delete no longer clears the entity manager, which detached the baskets still to be removed (23/08/2026)
- Added `tests/Service/BasketRetentionServiceTest.php` and `tests/Service/BasketReminderServiceTest.php` (23/08/2026)
- Added a `config/whatsnew.json` entry for the reminders and the retention (23/08/2026)
- Added `GiftCard:Card`, a gift card drawn as one - UiBundle's flip card in the `credit-card` ratio, its visual full-bleed on the recto and mirrored on the verso (23/08/2026)
- Added `Contract\GiftCardDesign` and a fifth argument to `GiftCardService::issue()`, the visual the selling bundle hands over (23/08/2026)
- Added `designImage`, `designText` and `scratch` to `GiftCard`, copied at issuance so a card outlives the catalogue that sold it (23/08/2026)
- Added `GiftCard::$shareToken` and `GiftCardController`, the page whoever a card was bought for opens without an account (23/08/2026)
- The code is not written in that page: it is served by `gift_card_reveal` once the scratch panel is rubbed off, and refused on a card switched off (23/08/2026)
- The card's page is answered `noindex`, `Referrer-Policy: no-referrer` and `no-store` (23/08/2026)
- Added `assets/js/gift-card.js` and its lazy registration in the front barrel (23/08/2026)
- Added `sass/_gift-card.scss` and the `--gift-card-*` tokens it declares under a `payment-defaults` layer (23/08/2026)
- Added `GiftCard:Cards`, the cards of an order drawn on the customer's own order page (23/08/2026)
- `Basket:GiftCards` prints the address of each card beside its code, in the page and in the confirmation email (23/08/2026)
- `GiftCardCrudController` shows the card's address, for the day a customer loses the message it was sent in (23/08/2026)
- Added `label.gift_card_balance`, `label.gift_card_code_after_payment`, `label.gift_card_expired`, `label.gift_card_inactive`, `label.gift_card_no_expiry`, `label.gift_card_scratch_it`, `label.gift_card_share`, `label.gift_card_share_url`, `label.gift_card_show_back`, `label.gift_card_show_front`, `label.gift_card_spent`, `label.gift_card_test_mode`, `label.gift_card_valid_until` and `description.gift_card_how_to_use` to the `payment` catalogs (23/08/2026)
- Added `gift_card.reveal.error` to the three inline JS catalogues (23/08/2026)
- Added `tests/Controller/GiftCardControllerTest.php` and `tests/Assets/GiftCardMarkupTest.php`, and extended `GiftCardServiceTest` (23/08/2026)
- The README gained `The card as an object` and `The address the card is seen at`, and the two routes they add (23/08/2026)
- `UPGRADE.md` states the four new columns and the fifth argument of `issue()` (23/08/2026)
- Added the `gift_card_pdf` route and `templates/gift_card/pdf.html.twig`, the card cut out of an A4 at the size of a bank card (23/08/2026)
- The printed card carries its code, a file having no panel to rub off, and is refused on a card switched off (23/08/2026)
- The card's page and the customer's order page both offer it (23/08/2026)
- Added `label.gift_card_back`, `label.gift_card_download` and `description.gift_card_pdf` to the `payment` catalogs (23/08/2026)
- `composer.json` requires `c975l/core-bundle` `^1.15`, the version naming `PdfGeneratorInterface` (23/08/2026) [BC-Break]
- Added `EventSubscriber\CheckoutCspSubscriber`, completing the site's `form-action` with the active gateway's checkout, which a form navigation's redirection chain is checked against (22/08/2026)
- Added `PaymentGatewayInterface::getCheckoutDomains()`, the hosts a provider sends the payer to (22/08/2026) [BC-Break]
- Added `tests/EventSubscriber/CheckoutCspSubscriberTest.php` (22/08/2026)
- The "items shipped" page is no longer cached for an hour, reporting a write (22/08/2026)
- `Basket:Downloads` names the expiry date of each link and no longer claims the files outlive the email (22/08/2026)
- `BasketDownloadProviderInterface` rows carry `expiresAt`, and a provider mints no link of its own (22/08/2026) [BC-Break]
- Replaced `text.downloads_stay_available` with `text.downloads_same_as_email` and `text.download_expires_on` in the `payment` catalogs (22/08/2026)
- A payment is confirmed against what was left to pay, a discounted order no longer being refused (22/08/2026)
- The payment row records the discounted amount (22/08/2026)
- Added `label.send_items` and `label.send_counterparts` to the `payment` catalogs (22/08/2026)
- One case added to `tests/Service/BasketPaymentJourneyTest.php` (22/08/2026)
- The basket controller disables the add buttons outside the basket page too, a digital item already in the basket no longer being clickable (22/08/2026)
- The paid page carries the basket's downloads (22/08/2026)
- Added `Basket:Downloads`, shared by the paid page and the customer's order page (22/08/2026)
- Two cases added to `tests/Controller/BasketControllerTest.php` (22/08/2026)
- `BasketCodeService` accepts a code typed with spaces or dashes (22/08/2026)
- `Basket:DeleteLink` is a button and carries the `.delete-link` rule ShopBundle held (22/08/2026)
- The three quantity controls carry an `aria-label` naming the article (22/08/2026)
- Added `label.remove_item`, `label.decrease_quantity` and `label.increase_quantity` to the `payment` catalogs (22/08/2026)
- The code row's button drops its auto margin (22/08/2026)
- `.quantity-controls span` takes `--button-color` in place of a stated white (22/08/2026)
- Two cases added to `tests/Service/BasketCodeServiceTest.php` (22/08/2026)
- Added `EventSubscriber\BasketRecoverySubscriber`, a basket surviving the loss of its session (22/08/2026)
- Added `Basket::$recoveryToken`, a new column (22/08/2026) [BC-Break]
- `Basket::toArray()` no longer carries the three tokens (22/08/2026)
- Added `BasketRepository::findRecoverable()` and `findLastOpenByUser()` (22/08/2026)
- `BasketRepository::findUnvalidated()` reads the last change instead of the creation (22/08/2026)
- Added `BasketService::UNVALIDATED_DAYS`, the window the purge and the recovery cookie share (22/08/2026)
- `BasketCrudController` exports none of the three tokens (22/08/2026)
- Added `tests/EventSubscriber/BasketRecoverySubscriberTest.php` (22/08/2026)
- `Basket:ViewButton` carries one basket icon, the count as a pill and the total (22/08/2026)
- Removed `public/icons/eye.svg` (22/08/2026)
- Added `Basket:Shipping`, the delivery costs read from the configuration, and the `payment_shipping` block placing it on a page (22/08/2026)
- The basket says what is left to reach the free shipping, under the articles, the line following every change of the basket (22/08/2026)
- Validating a basket applies the code left in the field, and stays on the basket when it is refused (22/08/2026)
- `Handlers.formatAmount()` writes the amounts the controller rewrites with `Intl.NumberFormat`, replacing `getCurrencySymbol()` and its table of symbols (22/08/2026) [BC-Break]
- `Basket:Item` reads its `readonly` prop with `to_bool`, as `Basket:Items` does (22/08/2026)
- Added `VatCalculator` and the `payment_vat()` Twig function, the tax read back from the rates the lines were added with (22/08/2026)
- A line's `totalVat` carries the tax held in its price, no longer the rate multiplied by a quantity (22/08/2026) [BC-Break]
- The basket states its subtotal, its total including VAT and the tax it holds, the order and its email stating one line per rate (22/08/2026)
- The articles and the totals share one table, with column headers, one `<tbody>` per kind of item and a `<tfoot>` announced by `aria-live` (22/08/2026) [BC-Break]
- Removed the `kind` prop of `Basket:Display`, `Basket:Items`, `Basket:Item` and `Basket:Total`, and the untranslated VAT detail it drew (22/08/2026) [BC-Break]
- The stylesheet's `td`, `th` and `button span` rules are scoped to the basket's own table, where they sized every cell of the site (22/08/2026)
- The basket table stacks under 700px, the three figures lining up under the article (22/08/2026)
- Added `Basket:Empty`, said by the page, the table and the template the controller swaps in (22/08/2026)
- An article's picture is 80px, square and eager, and its description is cut at 80 characters (22/08/2026)
- Added `label.article`, `label.unit_price`, `label.subtotal`, `label.total_incl_vat`, `label.including_vat` and `label.including_vat_rate` to the three `payment` catalogs (22/08/2026)
- Added `tests/Service/VatCalculatorTest.php` (22/08/2026)
- Split `Basket:Shipping` in two, `Basket:FreeShipping` taking the basket and stating what is left to reach the free shipping (22/08/2026)
- A row hidden until it has something to say stays hidden under 700px, where the grid gave it its display back (22/08/2026)
- The article's cell is centred like the three figures beside it, and takes the whole row under 700px (22/08/2026)
- The totals are parted by a hairline and only the total keeps a rule of its own, the site drawing a thick one over every row of a foot (22/08/2026)
- Only the total is sized as one, the site sizing every cell of a foot that way (22/08/2026)
- An article's picture sits beside its name rather than over it, a row going from 202 to 105 pixels (22/08/2026)
- The picture stacks over the name again under 700px (22/08/2026)
- Added `label.shipping_free_missing` and `label.shipping_free_reached` to the three `payment` catalogs and to `assets/js/translations.js` (22/08/2026)
- Added `label.see_basket`, the block's four labels and the three shipping sentences to the `payment` catalogs (22/08/2026)
- Softened `label.share_order`, `label.share_order_help` and `label.share_explanation` (22/08/2026)
- Added `tests/Form/Block/ShippingBlockTypeTest.php` (22/08/2026)
- `Basket:TestMode` gives Stripe's test card while the payments are in test (22/08/2026)
- Added `label.test_mode_stripe_card` to the three `payment` catalogs (22/08/2026)
- Added the three news of the day to `config/whatsnew.json` (22/08/2026)
- `DiscountCrudController` translates the two kinds of code in the `payment` catalog (22/08/2026)

## v6.0.0

Complete rewrite: generic basket and checkout engine

- Added `tests/Controller/BasketControllerTest.php`, pinning the three ways out of `validate()`: the provider's checkout, and the basket page carrying a flash on each refusal (21/08/2026)
- Added `tests/Service/BasketShippingTest.php`, an order of two kinds only reaching "shipped" once both have gone out (21/08/2026)
- Added `tests/Management/WhatsNewProviderTest.php`, the one the other bundles carry, which also guards the three locales of `whatsnew.json` (21/08/2026)
- The README gained the `Usage` section the other bundles have: the twelve public routes, their urls and what each answers (21/08/2026)
- `composer.json` suggests `c975l/shop-bundle` and `c975l/crowdfunding-bundle`, the two bundles plugging sellable items in (21/08/2026)
- Added `config/whatsnew.json` and `Management\WhatsNewProvider`, this rewrite's five news reaching the dashboard's What's new in the three locales (21/08/2026)
- Added `tests/SkillsTest.php`, failing as soon as a skill names a class, route, config slug or command the sources no longer hold (21/08/2026)
- The three skills write their key source paths the way the other bundles do, and name a class of another package in full (21/08/2026)
- The README documents the three shipped skills and where an agent reads them from (21/08/2026)
- Removed `phpstan-baseline.neon`, as CoreBundle has none: of its 21 entries, 6 named code this rewrite deleted, 10 named errors fixed since, and 5 were live errors it was still hiding (21/08/2026)
- `PaymentFormFactoryInterface::create()` and `BasketServiceInterface::createForm()` answer `FormInterface`, the type the form factory actually returns (21/08/2026) [BC-Break]
- `Basket::$contentflags` and `Payment::$isFinished` drop the null their NOT NULL columns never hold (21/08/2026)
- `itemsShipped()` looks its basket up with `findOneBy()` rather than the magic `findOneByNumber()` (21/08/2026)
- Removed the dead `null !== $url` guard of `BasketController::validate()`, `validate()` always answering a url (21/08/2026)
- Rector caches in `.rector.cache` inside the repository, so a run no longer empties the cache of the other repositories, and `composer rector` drops `--clear-cache` (21/08/2026)
- Added `.stylelintrc.json` and `.markdownlint.json`, and `.codacy.yaml` and `eslint.config.mjs` are those of CoreBundle (21/08/2026)
- The CI workflow's comments are aligned on CoreBundle's, the `Modernisation` step no longer describing a scaffold this bundle does not have (21/08/2026)
- The README's licence badge points at `main`, the branch the repository actually has, instead of a 404 on `master` (21/08/2026)
- Removed the README's "bundle under development" warning, this release being tagged, tested and documented (21/08/2026)
- `.gitattributes` keeps the dev toolchain out of the Composer dist archive, as the other bundles do, `skills/` staying in (21/08/2026)
- Removed the paragraph UPGRADE.md said twice about a re-validated basket, the two giving opposite advice (21/08/2026)
- `paid()` refuses to deliver a basket that has something to pay and no payment recorded as finished (21/08/2026) [BC-Break]
- Added `skills/`, shipping `c975l-payment-checkout`, `c975l-payment-gateway` and `c975l-payment-items` to the agents of the sites installing this bundle (21/08/2026)
- Added `tests/Registry/BasketItemProviderRegistryTest.php`, `tests/Registry/BasketRecommendationRegistryTest.php`, `tests/Service/StylesheetProviderTest.php`, `tests/Scheduler/PaymentMaintenanceTaskProviderTest.php` and `tests/Form/PaymentFormFactoryTest.php` (21/08/2026)
- The README requires `php` in `>=8.4` and names `c975l/core-bundle` instead of ConfigBundle and UiBundle (21/08/2026)
- The README's contents list the gateway verification and the customer area downloads (21/08/2026)
- Removed the commented-out `make:entity` boilerplate of `BasketRepository` and `PaymentRepository` (21/08/2026)
- `applyNotification()` delivers the basket it settles instead of only flagging its payment (21/08/2026)
- Added `Contract\ReturnAwareGatewayInterface` and `StripeGateway::readReturn()`, confirming the customer's return with the provider (21/08/2026)
- `checkout.session.completed` no longer delivers a session Stripe reports as unpaid (21/08/2026)
- Added `BasketRepository::claimPaid()`, moving a basket from "validated" to "paid" in one conditional statement (21/08/2026)
- `PaymentNotification` carries the amount the provider charged (21/08/2026)
- `applyNotification()` drops a notification whose amount does not match the basket (21/08/2026)
- `Basket:PaidInfos` takes a `confirmed` prop, thanking only a customer whose payment is confirmed (21/08/2026)
- A notification naming an unknown basket is logged and dropped rather than raised (21/08/2026)
- Added `Gateway\StripeSessionReader`, deciding on the payload alone whether Stripe reports the money as arrived (21/08/2026)
- Reading a session no longer fetches its `PaymentIntent` (21/08/2026)
- An edited basket calls off the checkout it had already opened (21/08/2026)
- Added `Contract\ExpirableGatewayInterface` and `Contract\CheckoutSession`, `createCheckout()` answering the url and the provider's reference (21/08/2026) [BC-Break]
- `Payment` gained a `gateway_reference` column, held until the payment is settled or the checkout called off (21/08/2026) [BC-Break] **Needs db migration** see [UPGRADE.md](UPGRADE.md)
- A provider hands its pre-payment data over at `onBasketValidated()` and gets it back at `onBasketPaid()`, `Basket` keeping it in a new `checkout_data` column (21/08/2026) [BC-Break] **Needs db migration** see [UPGRADE.md](UPGRADE.md)
- `Basket::$checkoutData` is dropped as soon as the basket is delivered or its checkout called off (21/08/2026)
- `validate()` flushes after the provider loop (21/08/2026)
- A basket edited after it was validated goes back to "new", `addItem()` and `deleteItem()` reopening it (21/08/2026)
- An order the session still names is no longer added to nor taken from, the visitor starting a new basket (21/08/2026)
- `createPayment()` writes the basket's own payment row over rather than creating a second one (21/08/2026)
- `PaymentWebhookController` answers "Webhook failed" instead of the exception's own message (21/08/2026)
- Added `tests/Service/BasketPaymentJourneyTest.php` and `tests/Gateway/StripeSessionReaderTest.php` (21/08/2026)
- Removed `Command\MigrateLegacyTablesCommand` and its README section (21/08/2026) [BC-Break]
- Added the `audit-deps` Composer script, first step of `qa` and its own CI step (21/08/2026)
- Upgraded `easycorp/easyadmin-bundle` from v5.4.1 to v5.5.1 (GHSA-g2fm-8hr4-j82h) (21/08/2026)
- Every label of this bundle is read from its own `payment` catalog instead of ShopBundle's `shop` domain (21/08/2026) [BC-Break]
- The `payment` catalogs carry the 62 keys that move with it, `label.info_basket` and `label.info_payment` newly written (21/08/2026)
- Added `tests/TranslationDomainTest.php`, failing on a foreign domain and on a key missing from a locale (21/08/2026)
- Added `Management\PaymentStatusProvider`, reporting the orders left to ship, the stalled payments, the gateway and the test mode (21/08/2026)
- Added `Contract\VerifiableGatewayInterface` and `Management\GatewayHealthCheckProvider`, telling a revoked key from a working one (21/08/2026)
- `StripeGateway` implements it, a gateway that does not being reported as skipped (21/08/2026)
- `BasketService` looks its basket up with `find()` rather than the magic `findOneById()` (21/08/2026)
- `BasketService` answers null for an empty session rather than querying on it (21/08/2026)
- Added the customer area, `/account/orders` listing a buyer's paid orders and `/account/orders/{number}` showing one (21/08/2026)
- Added `Contract\BasketDownloadProviderInterface` and `Registry\BasketDownloadRegistry`, offering bought files for download again (21/08/2026)
- Added `BasketRepository::findPaidByUser()`, listing the "paid" and "shipped" baskets of a user, newest first (21/08/2026)
- The order page answers a basket that is not the asking user's own as missing rather than as forbidden (21/08/2026)
- `Basket:Delivery`, `Basket:DigitalItems` and `Basket:TrackOrder` read their content flags off `PaymentBundle\Entity\Basket` (21/08/2026)
- Added `Management\LinkableRouteProvider`, offering the basket page and the order history as SiteBundle Menu targets (21/08/2026)
- Added the linkable routes' labels to the three `payment` catalogs (21/08/2026)
- `ManagementTargetsTest` scans `src/Controller` too (21/08/2026)
- Removed the 33 orphan keys of the three `payment` catalogs, 80 units down to 47 in each locale (21/08/2026) [BC-Break]
- Added `tests/ConfigsJsonTest.php`, guarding slugs, ConfigBundle's keys, `choice` values and the label translations (21/08/2026)
- The four transactional emails are sent through UiBundle's `EmailService` with `wrapLayout: true` (21/08/2026)
- Removed `Service\EmailService` and `Service\EmailServiceInterface` (21/08/2026) [BC-Break]
- Removed `templates/emails/layout.html.twig`, made redundant by `wrapLayout: true` (21/08/2026)
- Added `Email\BasketEmailFactory`, building the `EmailSendRequest` the basket emails share (21/08/2026)
- `ConfirmOrderMessageHandler` and `ItemsShippedMessageHandler` throw on a failed send, so Messenger retries (21/08/2026)
- The two message handlers look their basket up with `find()` rather than the magic `findOneById()` (21/08/2026)
- Added `tests/MessageHandler/EmailRetryTest.php` (21/08/2026)
- Added `tests/Email/BasketEmailFactoryTest.php` (21/08/2026)
- Removed `templates/fragments/merchantData.html.twig` (21/08/2026) [BC-Break]
- Added `templates/emails/layout.html.twig`, the four transactional emails extending a template that did not exist (21/08/2026)
- Removed `templates/emails/paymentDone.html.twig` and `templates/emails/errorValidation.html.twig`, which nothing dispatched (21/08/2026) [BC-Break]
- Every provider is asked whether its entries can still be ordered at the top of `validate()` (20/08/2026)
- Added `BasketItemProviderInterface::validateCheckout()`, which every provider must implement (20/08/2026) [BC-Break]
- Added `BasketNotOrderableException`, caught by `BasketController::validate()` and shown as the provider's own message (20/08/2026)
- `label.test_mode` speaks of the charge, not of the shop (20/08/2026)
- `Basket:Validation` repeats `Basket:TestMode` above the pay button, reading `payment-test-mode` alone (20/08/2026)
- Added `Basket:SecurePayments`, the payment badge shown when `payment-gateway` names Stripe (20/08/2026)
- Added `label.secure_payments_stripe` to the three `payment` catalogs (20/08/2026)
- Added `Management\PaymentAlertProvider`, the dashboard alert for an active gateway holding no usable key (20/08/2026)
- `BasketService::validate()` throws `PaymentUnavailableException` on it, the basket page saying so instead of the provider's 500 (20/08/2026)
- Added `PaymentGatewayRegistry::getActiveOrNull()` (20/08/2026)
- Added `flash.payment_unavailable` and the alert's labels to the `payment` translations (20/08/2026)
- Removed `Item:Quantity`, the basket count each item of a listing carried (20/08/2026) [BC-Break]
- `assets/controllers.js` imports the basket controller on demand, for a document carrying `data-controller="basket"` (20/08/2026)
- `assets/js/handlers.js` borrows `getLanguage()` and `translate()` from UiBundle instead of copying them (20/08/2026) [BC-Break]
- The three `translations.*.js` are one `translations.js` keyed by locale (20/08/2026) [BC-Break]
- `getCurrencySymbol()` returns the currency code for a currency it does not list, instead of `" undefined"` (20/08/2026)
- The basket controller removes its `basket:update` listener on disconnect, a Turbo navigation having left one copy behind per visit (20/08/2026)
- The basket controller dispatches through Stimulus, so the instance that already updated itself no longer replays its own event (20/08/2026)
- The three basket calls share one `send()`, and a failed response no longer draws its message twice (20/08/2026)
- The timezone is sent once per browsing session, however many basket controllers the pages visited carry (20/08/2026)
- Removed `updateBasketButtonDisplay()`, which nothing called, and the `message` target nothing read (20/08/2026) [BC-Break]
- `assets/controllers.js` starts its own Stimulus app instead of exporting `register()` (20/08/2026) [BC-Break]
- Added `Service\ScriptProvider` and `Management\ImportmapProvider`, the basket controller being loaded on its own (20/08/2026)
- `BasketService::paid()` stamps `modification` with a `DateTime`, the column being mutable (20/08/2026)
- Removed the eight templates no controller rendered, which called routes this bundle no longer declares (20/08/2026) [BC-Break]
- Removed `StripeErrorMessage`, its handler, `EmailService::stripeErrorMessage()` and the two error templates, which nothing dispatched (20/08/2026) [BC-Break]
- Stripe sits behind `Contract\PaymentGatewayInterface`, `Gateway\StripeGateway` being the only class importing `Stripe\*` (20/08/2026)
- Added `Registry\PaymentGatewayRegistry` and the `payment-gateway` config naming the provider the site charges with (20/08/2026)
- Added `payment-test-mode`, `stripe-secret-test` and `stripe-webhook-secret-test` to `config/configs.json` (20/08/2026)
- Added the test payments tile to the dashboard, toggling `payment-test-mode` (20/08/2026)
- Added `Basket:TestMode`, the banner the basket pages carry while the payments are in test (20/08/2026)
- The basket page draws this bundle's own banner instead of ShopBundle's component (20/08/2026)
- The order number's `TEST-` prefix follows `payment-test-mode` instead of the word "test" in the secret key (20/08/2026)
- `BasketService::createStripeSession()` is now `createCheckout()`, returning the redirect url alone (20/08/2026) [BC-Break]
- `BasketService::processStripePayment()` is now `applyNotification()`, taking a `PaymentNotification` (20/08/2026) [BC-Break]
- `StripeWebhookController` is now `PaymentWebhookController`, serving `/payment/webhook/{gateway}` and still answering on `/shop/stripe/webhook` (20/08/2026) [BC-Break]
- `Payment::$stripeToken` and `Payment::$stripeMethod` are now `$transactionId` and `$paymentMethod`, next to a new `$gateway` (20/08/2026) [BC-Break] **Needs db migration** see [UPGRADE.md](UPGRADE.md)
- The payment CRUD links a transaction to the provider's live dashboard unless the site is in test mode (20/08/2026)
- The payment CRUD labels its provider columns from the `payment` catalog instead of `shop` (20/08/2026)
- Added `label.gateway`, `label.transaction_id`, `label.payment_method`, `label.test_mode`, the two `label.payment_test_mode_*` and the two `flash.payment_test_mode_*` to the three `payment` catalogs (20/08/2026)
- Added `tests/Gateway`, `tests/Registry`, `tests/Management` and `tests/Service/PaymentTestModeTest.php` (20/08/2026)
- The baskets and the payments export as SQL/CSV/JSON from their CRUD index, the basket's security token excluded (20/08/2026)
- The README lists the exports (20/08/2026)
- `BasketCrudController` takes `AdminUrlGeneratorInterface` rather than the final `AdminUrlGenerator` (20/08/2026)
- The basket's icons and its `no-product-image.webp` are served from this bundle instead of `bundles/c975lshop/images/` (19/08/2026)
- Added `sass/`, its compiled `public/css/styles.min.css` and `Service\StylesheetProvider`, carrying the basket rules that lived in ShopBundle (19/08/2026)
- The README documents the assets to install and the stylesheet it now ships (19/08/2026)
- Composer's archive cache is carried from one CI run to the next (17/08/2026)
- The CI workflow runs on a push to main and on pull requests only, under a `concurrency` group cancelling superseded runs (17/08/2026)
- Removed `COMPOSER_TOKEN` from the setup-php step, which never reached the archive downloads (17/08/2026)
- The workflow's `GITHUB_TOKEN` is pinned to `contents: read` (17/08/2026)
- The Codacy token is declared on the job rather than on its own step, whose `if` could not read it (17/08/2026)
- The templates state their page summary as `summarySocialNetwork`, the name both layouts read (13/08/2026)
- The `Standard Symfony` step, absent from the workflow, now runs in the CI (03/08/2026)
- Added the `qa` Composer script and its steps, which the CI workflow now calls (03/08/2026)
- Added `bin/ci.sh`, replaying the CI checks on dependencies freshly resolved from Packagist (03/08/2026)
- Removed `templates/layout.html.twig`, a standalone Bootstrap 3 shell loading its assets through `inc_lib()` (02/08/2026) [BC-Break]
- The five templates that extended it now extend the app's `layout.html.twig`, and declare `content` instead of `payment_content` (02/08/2026) [BC-Break]
- The `localizedcurrency` filter is replaced by `format_currency` in the seven templates still calling it (02/08/2026)
- Removed every `c975L/ToolbarBundle` call, along with `templates/tools.html.twig`, which only existed for them (02/08/2026) [BC-Break]
- The dashboard's per-row link is a `<twig:c975LUi:Button:Button>` instead of `toolbar_button_text()` (02/08/2026)
- Added `label.cancel`, `label.dashboard` and `label.validate` to the three `payment` catalogs (02/08/2026)
- Added `PaymentMaintenanceTaskProvider`, declaring `c975l:shop:baskets:delete` so a site no longer lists it in its own schedule (01/08/2026)
- Raised the `c975l/config-bundle` requirement to `^5.16`, for `MaintenanceTaskProviderInterface` (01/08/2026)
- `php` is now required in `>=8.4` instead of `>=8.0` (30/07/2026) [BC-Break]
- The `symfony/*` requirements are now constrained to `^8.0` instead of `*` (30/07/2026) [BC-Break]
- The third-party requirements left in `*` are now bounded on their installed version (30/07/2026)
- The `c975l/*` requirements are now bounded on their major (30/07/2026)
- `Basket::$user` and `Payment::$user` are now typed `c975L\ConfigBundle\Contract\UserInterface` instead of `App\Entity\User` (30/07/2026) [BC-Break]
- Added `.codacy.yaml`, `phpcs.xml.dist` and `eslint.config.mjs` (30/07/2026)
- Applied PSR-12 to the codebase (30/07/2026)
- Added `.php-cs-fixer.dist.php`, applying the Symfony coding standards (30/07/2026)
- Added `phpstan.dist.neon`, running the static analysis at level 5 (30/07/2026)
- Added `phpstan-baseline.neon`, freezing the errors that predate the analysis (30/07/2026)
- Added the `CI` GitHub Actions workflow, running PSR-12, the static analysis, the tests and the coverage upload (30/07/2026)
- Removed the `site-url` config entry and its translations, now declared by ConfigBundle (29/07/2026) [BC-Break]
- Added the Codacy grade badge to the README (30/07/2026)
- Rewritten as the generic Basket/checkout engine, replacing the action-based Payment form, voter and Stripe services (22/07/2026)
- `Basket`, `Payment` and the Stripe checkout/webhook flow moved in from ShopBundle, same table names, no data migration (22/07/2026)
- Added `BasketItemProviderInterface`, through which a satellite bundle plugs its own sellable items into the basket (22/07/2026)

## v5.0.5

- Corrected Services (05/11/2024)

## v5.0.4

- Corrected Voter (05/11/2024)

## v5.0.3

- Update composer.json (05/11/2024)

## v5.0.2

## v5.0.1

## v5.0

- Changed to new recomended bundle SF 7 structure (05/11/2024)

Upgrading from v4.x? **Check UPGRADE.md**

## v4.0

- Changed `localizeddate` to `format_datetime` (11/10/2021)

Upgrading from v2.x? **Check UPGRADE.md**

## v3.5

- Changed `Symfony\Component\Translation\TranslatorInterface` to `Symfony\Contracts\Translation\TranslatorInterface` (03/09/2021)

## v3.4

- Removed versions constraints in composer (03/09/2021)

## v3.3.1

- Cosmetic changes due to Codacy review (04/03/2020)

## v3.3

- Removed use of symplify/easy-coding-standard as abandonned (19/02/2020)

## v3.2.1

- Added attribut title (19/01/2020)

## v3.2

- Changed doctrine-bundle version (18/12/2019)

## v3.1.1

- Resized images to decrease downloaded size (28/11/2019)

## v3.1

- Replaced `_locale` by `locale` (15/07/2019)
- Made use of apply spaceless (05/08/2019)

## v3.0.1

- Corrected composer.json (15/07/2019)

## v3.0

- Made use of c975LEmailBundle v3 which use Symfony/Mailer (15/07/2019)
- Drop support of Symfony 3.x (15/07/2019)

Upgrading from v2.x? **Check UPGRADE.md**

## v2.x

## v2.1.1.2

- Changed file rights (15/07/2019)

## v2.1.1.1

- Changed Github's author reference url (08/04/2019)

## v2.1.1

- Made use of Twig namespace (11/03/2019)
- Added declaration of formFactory (11/03/2019)
- Added condition to check if $emailData is set (11/03/2019)
- Corrected error ofr errMessage (11/03/2019)

## v2.1

- Modified Entity to specify lengths for strings (15/02/2019)
- Modified Entity to use typehint (15/02/2019)
- Documented the possibility to use `php bin/console make:migration` (15/02/2019)

## v2.0.6

- Removed deprecations for @Method (13/02/2019)
- Implemented AstractController instead of Controller (13/02/2019)
- Modified Dependencyinjection rootNode to be not empty (13/02/2019)

## v2.0.5

- Modified required versions in `composer.json` (25/12/2018)

## v2.0.4

- Added missing use (25/12/2018)

## v2.0.3

- Added rector to composer dev part (23/12/2018)
- Modified required versions in composer (23/12/2018)
- Made use of `??` (25/12/2018)

## v2.0.2.1

- Suppressed field `site` from `bundle.yaml` file (04/12/2018)

## v2.0.2

- Corrected `UPGRADE.md` for `php bin/console config:create` (03/12/2018)
- Made use of parameter `c975LCommon.site` in place of `c975LContactForm.site` (04/12/2018)

## v2.0.1

- Updated `README.md` (01/09/2018)
- Fixed 2 "." in getParameter (01/09/2018)

## v2.0

- Created branch 1.x (31/08/2018)
- Updated composer.json (01/09/2018)
- Added `UPGRADE.md` (01/09/2018)
- Added `bundle.yaml` (01/09/2018)
- Removed declaration of parameters in Configuration class as they are end-user parameters and defined in c975L/ConfigBundle (01/09/2018)
- Added Route `payment_config` (01/09/2018)
- Added shortcut `$paymentService->getParameter()` (01/09/2018)
- Removed calls of `$container->getParameter()` (01/09/2018)

Upgrading from v1.x? **Check UPGRADE.md**

## v1.x

## v1.16.2

- Fixed Voter constants (31/08/2018)

## v1.16.1

- Changed the FormFactory to the right version and made use of it (27/08/2018)
- Removed SubmitType from `PaymentType` (27/08/2018)
- Added IP address to `PaymentType` (27/08/2018)
- Added gdpr as config value (27/08/2018)
- Suppressed un-needed translation (27/08/2018)

## v1.16

- Removed 'true ===' as not needed (25/08/2018)
- Updated `README.md` to give the cas the validation after payment fails (25/08/2018)
- Added dependency on "c975l/config-bundle" and "c975l/services-bundle" (26/08/2018)
- Added translations for `errorStripe` email template (27/08/2018)
- Removed un-needed services (27/08/2018)
- Added a link to payment_display Route in email sent (27/08/2018)

## v1.15.2

- Replaced links in dashboard (for purchased) by buttons (25/08/2018)

## v1.15.1.1

- Added missing documentation (25/08/2018)

## v1.15.1

- Corrected Dashboard (25/08/2018)

## v1.15

- Added link to BuyMeCoffee (24/08/2018)
- Added link to apidoc (24/08/2018)
- Removed FQCN (24/08/2018)
- Added documentation (24/08/2018)
- Update `README.md` (24/08/2018)
- Corrected undefined variable in `PaymentType` (24/08/2018)
- Made controller skinny (24/08/2018)
- Split Service in multiple files (24/08/2018)
- Suppressed `reUse()` method as not used (24/08/2018)

## v1.14.1

- Added PaymentServiceInterface to work with other projects waiting its refundation (23/08/2018)

## v1.14

- Made use of Voters for access rights (01/08/2018)

## v1.13.1.1

- Removed property $roleNeeded as not needed (30/07/2018)

## v1.13.1

- Injected `AuthorizationCheckerInterface` in Controllers to avoid use of `$this->get()` (30/07/2018)
- Made use of ParamConverter (30/07/2018)
- Removed Route payment_confirm (30/07/2018)

## v1.13

- Added `_locale` variable in sendMail (29/07/2018)
- Added `stripeFeePercentage` and `stripeFeeFixed` as config values (29/07/2018)

## v1.12

- Removed required in composer.json (22/05/2018)
- Added message for InvalidArgumentException (24/07/2018)
- Removed 'Action' in Controllers method as not requested anymore (24/07/2018)
- Use of Yoda-style (24/07/2018)
- Moved code from Controller > charge() to Service > charge() to keep only glue code in controller, and split it multiples methods (24/07/2018)
- Added Controller for auto-wire (26/07/2018)
- Removed toolbar when user has not signed in in payment display (26/07/2018)

## v1.11.5

- Modified toolbars calls due to modification of c975LToolbarBundle (13/05/2018)

## v1.11.4

- Replaced submit button by `SubmitType` (16/04/2018)

## v1.11.3

- Corrected translations (02/04/2018)

## v1.11.2

- Added warning in email sent about test payments (02/04/2018)

## v1.11.1

- Changed title for payment (26/03/2018)

## v1.11

- Added Possibility to pass a VAT to payment to indicate in the display and email (21/03/2018)
- Added VAT config value for direct payments (21/03/2018)
- Changed amount from mediumint to int in case of ;-) (21/03/2018)

## v1.10.1

- Removed unuseful `strtoupper` (21/03/2018)
- Corrected Route `payment_free_amount` (21/03/2018)
- Added return to `payment_display` if no `returnRoute` is defined (21/03/2018)

## v1.10

- Added `returnRoute` to paymentData as it can't work if there are more than one Bundle using c975LPaymentBundle, it has to be definedat each payment [BC-Break] (20/03/2018)
- Removed `setFinished` from `chargeAction()` method as it has to be set when the action has been done (20/03/2018)
- Added Repository class (20/03/2018)
- Corrected missing `%site%` information in `order.html.twig` template
- Updated `README.md` for example to redirect, by default, to Route `payment_display` in place of `NotFound` if `returnRoute` is called again after payment finished (20/03/2018)
- Added Toolbar on `order.html.twig` (20/03/2018)
- Suppressed Route `payment_confirm` and merged with `payment_display` as they had almost the same goal (20/03/2018)

## v1.9.1

- Set currency to be uppercase in DB and Entity (19/03/2018)

## v1.9

- Added button and link payments (19/03/2018)
- Added free amount payment (19/03/2018)
- Updated `README.md` (19/03/2018)
- Added `defaultCurrency` config option (19/03/2018)

## v1.8.2

- Suppressed site + email info sent from Controller for c975L/EmailBundle as theyr are set in Twig overriding `layout.html.twig` (17/03/2018)

## v1.8.1

- Added site mention in explanation message sent by email (08/03/2018)

## v1.8

- Simplified method to be written on the site side part, by moving parts of it to Route `payment_charge` (07/03/2018)
- Added a template, for email, to be overriden and that should contain merchant's data, such as address, VAT number, etc.
- Added text to wait page loading after payment (07/03/2018)
- Added a different text in email sent for user and merchant (07/03/2018)
- Suppressed translations for email taken from c975L/EmailBundle (07/03/2018)

## v1.7

- Suppressed Twig extension to replace by just include the html fragment, to be coherent with other c975L Bundles (06/03/2018)

## v1.6

- Added "_locale requirement" part for multilingual prefix in `routing.yml` in `README.md` (04/03/2018)
- Corrected `test` variable to `live` (05/03/2018)
- Modified `setDataFromArray()` in Entity (05/03/2018)
- Added the possibility to test products, so to use test keys, while being live for other products (05/03/2018)
- Added data to test payment in warning panel (05/03/2018)

## v1.5.2

- Corrected source and issues in `composer.json` (04/03/2018)
- Corrected `README.md` (04/03/2018)

## v1.5.1.1

- Removed "|raw" in call of `payment_system()` (01/03/2018)

## v1.5.1

- Added 'is_safe' to Twig extension `PaymentSystem` to remove "|raw" on each call (01/03/2018)

## v1.5

- Abandoned Glyphicon and replaced by fontawesome (22/02/2018)
- Added c957L/IncludeLibrary to include libraries in layout.html.twig (27/02/2018)
- Removed email layout and styles to use those defined in c975L\EmailBundle (27/02/2018)

## v1.4.2

- Corrected warning display when using test keys on payment form (21/02/2018)

## v1.4.1

- Modified payment page (19/02/2018)

## v1.4

- Change about composer download in `README.md` (04/02/2018)
- Add support in `composer.json`+ use of ^ for versions request (04/02/2018)
- Add Routes to display payments (05/02/2018)
- Renamed Route `payment_display`  to `payment_form` to allow the one to display (05/02/2018)
- Renamed Route `payment_order`  to `payment_confirm` and changed its url (05/02/2018)
- Added roleNeeded as config value to display payments (05/02/2018)
- Renamed Service `StripePaymentService.php` to `PaymentService.php` (05/02/2018)
- Renamed Entity `StripePayment.php` to `Payment.php` (05/02/2018)
- Created a method in Service to get the keys (05/02/2018)
- Updated `README.md` (17/02/2018)
- Corrected `PaymentService.php` (17/02/2018)
- Improvement of `payment_form` (18/02/2018)
- Removed Stripe logos and replaced by a Twig extension (18/02/2018)
- Removed "<![CDATA[]]>" unused in xlf files (18/02/2018)

## v1.3.2

- Add of a else case in the `README.md` for refresh on stopped loading order page (02/02/2018)

## v1.3.1

- Change in `README.md` to redirect after payment in place of displaying Twig template (02/02/2018)
- Add of a Route to display order data (02/02/2018)

## v1.3

- remove of bitcoin option as it will not be supported anymore by Stripe as of 04/23 (01/02/2018)

## v1.2.1

- Changes in `README.md` (01/02/2018)

## v1.2

- Add of Timezone config as microtime use UTC (17/08/2017)
- Creation of a `reUse()` method to create payment form for a payment initiated but not executed (17/08/2017)

## v1.1

- Remove of .travis.yml as tests have to be defined before (01/08/2017)
- Add of code files (16/08/2017)

## v1.0

- Creation of bundle (08/07/2017)
