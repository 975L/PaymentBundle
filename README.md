# PaymentBundle

[![GitHub](https://img.shields.io/github/license/975L/PaymentBundle)](https://github.com/975L/PaymentBundle/blob/main/LICENSE)
[![Packagist Version](https://img.shields.io/packagist/v/c975l/payment-bundle)](https://packagist.org/packages/c975l/payment-bundle)
[![PHP Version](https://img.shields.io/packagist/php-v/c975l/payment-bundle)](https://packagist.org/packages/c975l/payment-bundle)
[![Codacy Grade](https://app.codacy.com/project/badge/Grade/44b3a42b6a63445a8d9da90769659b13)](https://app.codacy.com/gh/975L/PaymentBundle/dashboard)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/975L/PaymentBundle/badge)](https://scorecard.dev/viewer/?uri=github.com/975L/PaymentBundle)

<p align="center"><img src=".github/images/PaymentBundle.svg" alt="PaymentBundle"></p>

**A basket, a checkout and online payment by Stripe or Revolut for any c975L site that sells something.**

**[Bundle page](https://bundles.975l.com/en/pages/payment-bundle) · [Tutorials](https://bundles.975l.com/en/tutoriels/payment-bundle) · [Block kinds](https://bundles.975l.com/en/pages/blocks/Payment) · [Live demo](https://bundles.975l.com/demo/) · [Demo back-office](https://bundles.975l.com/demo/login)**

[![Watch the PaymentBundle film](.github/images/showcase.jpg)](https://youtu.be/LBXJItcPh3M)

▶ [Watch the film](https://youtu.be/LBXJItcPh3M) · [PaymentBundle's page](https://bundles.975l.com/en/pages/payment-bundle)

> **TL;DR** — PaymentBundle gives the site one basket and one checkout, paid through Stripe or Revolut, for whatever the other bundles sell: shop products, crowdfunding contributions, credits. It rests on CoreBundle and does not need ShopBundle. Install it with Composer, then set your payment provider keys and webhook.

## What you get

- One basket and checkout for everything the site sells, with a basket bar on every page
- Stripe and Revolut payments, the customer picking one when both are set up
- Promotional codes and gift cards entered in one basket field
- Delivery priced on zones and weight tiers written in the back office
- A customer area with the order history and the files bought
- Payment links for what the catalog does not sell, and shared payment so somebody else settles an order
- Selling inside a mobile app through the App Store and Google Play
- A test mode, and a weekly check of the orders against their payments

## Quick start

```bash
composer require c975l/payment-bundle
```

Then follow the full [installation](#installation) section below.

## For AI agents

- Skills, read straight from `vendor/c975l/payment-bundle/skills/` by a coding agent:
  - [`c975l-payment-checkout`](skills/c975l-payment-checkout/SKILL.md) — the basket, the checkout and what makes an order real
  - [`c975l-payment-gateway`](skills/c975l-payment-gateway/SKILL.md) — adding, configuring or debugging a payment provider
  - [`c975l-payment-in-app`](skills/c975l-payment-in-app/SKILL.md) — selling in a mobile app through Apple and Google
  - [`c975l-payment-items`](skills/c975l-payment-items/SKILL.md) — plugging a new kind of sellable item in from another bundle
- MCP: an AI agent reads the payments, discount codes and orders through the site's MCP endpoint (CoreBundle's `/api/mcp`), with the rights of its token's account, nothing written: `payment_list`, `payment_get`, `payment_discount_list`, `payment_order_list`, `payment_order_get` (see [MCP tools](#mcp-tools)).

## Reference

> **For developers** — The generic Basket/checkout engine, and Stripe or Revolut payments, for the ecosystem. It never knows the concrete entity classes it sells: a satellite bundle (ShopBundle for products, CrowdfundingBundle for campaigns…) implements `BasketItemProviderInterface` and its items become buyable. Adding a new kind of sellable item means implementing that one interface.

### Contents

- **Setup** — [requirements](#requirements) · [installation](#installation) · [assets](#install-assets) · [Stripe webhook](#configure-stripe-webhook) · [Revolut keys and webhook](#configure-revolut) · [refunds and chargebacks](#refunds-and-chargebacks) · [Stimulus controllers](#register-stimulus-controllers)
- **Using it** — [test mode](#test-mode) · [documents attached to the e-mails](#documents-attached-to-the-e-mails) · [adding a payment provider](#adding-a-payment-provider) · [adding a new kind of sellable item](#adding-a-new-kind-of-sellable-item) · [verifying a gateway's credentials](#verifying-a-gateways-credentials) · [what the orders are checked for](#what-the-orders-are-checked-for) · [offering bought files in the customer area](#offering-bought-files-in-the-customer-area) · [gating a media behind a purchase](#gating-a-media-behind-a-purchase) · [offering several providers](#offering-several-providers) · [selling in a mobile app](#selling-in-a-mobile-app) · [selling subscriptions](#selling-subscriptions) · [paying the authors](#paying-the-authors) · [block kinds](#block-kinds) · [VAT](#vat) · [payment links](#payment-links) · [routes](#public-routes) · [commands](#commands) · [MCP tools](#mcp-tools) · [AI agent skills](#ai-agent-skills)

---

## Why PaymentBundle

Add PaymentBundle on top of the shared [UiBundle](https://github.com/975L/UiBundle) + [ConfigBundle](https://github.com/975L/ConfigBundle) foundation to get a generic Basket/checkout engine and Stripe or Revolut payments — no dependency on ShopBundle, CrowdfundingBundle or any other satellite bundle, so it drops into any c975L site that needs checkout. Satellite bundles plug their own sellable items into the basket via `BasketItemProviderInterface`, without PaymentBundle ever knowing their concrete entity classes; [ShopBundle](https://github.com/975L/ShopBundle) and [CrowdfundingBundle](https://github.com/975L/CrowdfundingBundle) both rest on this foundation instead of shipping their own checkout.

> [!TIP]
> If this project **helps you save development time**:
>
> - [**star** it on GitHub](https://github.com/975L/PaymentBundle) — helps others find it
> - [**open an issue**](https://github.com/975L/PaymentBundle/issues/new) to share how you use it — genuinely useful feedback
>
> And if you'd like to support the work directly, the **Sponsor** button at the top of the GitHub page is there for that. Thank you!

---

## Features

- Basket (add/remove items, coordinates form, validation)
- Two providers shipped behind one `PaymentGatewayInterface`: **Stripe** Checkout and **Revolut** Merchant API,
  each with its own webhook handling and signature verification - nothing outside `StripeGateway` imports
  `Stripe\*`, and nothing outside `RevolutGateway` knows Revolut's shapes
- **The customer picks who they pay through** when the shop offers more than one: a provider is offered as soon as
  its keys are filled in, so a second one is opened by storing its keys and closed by clearing them
- **Selling inside a mobile app** through Apple's App Store and Google Play, beside the basket: purchases verified
  with the store itself, tied to their holder, delivered and taken back on a refund, the store products written
  from the site's own data - see [selling in a mobile app](#selling-in-a-mobile-app)
- Test mode switched from the dashboard, charging with the provider's test keys and warning the customer
- Generic `BasketItemProviderInterface` extension point — a satellite bundle registers a service implementing it
  to plug a new kind of sellable item into the basket (pricing, stock validation, content flags, pre/post-payment
  hooks), auto-collected via ConfigBundle's `TaggedInterfacePass` (no compiler pass to write in the satellite)
- Optional `BasketRecommendationProviderInterface` for cross-sell recommendations on the basket page, the provider naming the template that draws them
- Optional `CatalogueBasketItemProviderInterface` for the listing the "continue shopping" button goes back to — this bundle names no shop route of its own
- Optional `ShippingBasketItemProviderInterface` for a provider whose lines can be posted — required as soon as it sells anything posted, the empty-grid warning being raised only then
- Optional `RefundableBasketItemProviderInterface` for a provider taking back, on a full refund, what its `onBasketPaid()` wrote (credits, stock, a copy)
- Optional `AccountBasketItemProviderInterface` marker for items landing on an account (credits, a subscription): an anonymous visitor is sent to `app_login` at the checkout, and back to it once signed in
- Customer area: a logged-in buyer reads their own order history at `/account/orders`, each order showing its
  tracking, its lines and — through the optional `BasketDownloadProviderInterface` — the files they bought,
  the very links their email carries and for exactly as long, each shown with the date it stops working
- The buyer's three latest orders on their account page (ConfigBundle's `/account`, through `AccountSectionProviderInterface`), with a link to the whole history
- Every basket of the account in the member's data export (ConfigBundle's `/account/export`, through `AccountDataProviderInterface`)
- `BasketRepository::hasPaidFor()`, the one question a paywall asks: has this buyer paid for this item, in whatever
  order and however long ago - so a bundle showing a paid photo, video or chapter gates it on the orders themselves
  rather than keeping a right of its own beside them. A refund in full or a chargeback lost, reported by the
  provider's webhook, sets the order `refunded` and takes the access back (see [refunds](#refunds-and-chargebacks))
- EasyAdmin CRUD for Basket and Payment, both exported as SQL/CSV/JSON from their index, the basket's security token excluded; an order, an invoiced basket and a payment tied to a basket or gone through are kept and never deleted, an abandoned basket only
- Status report and health check contributions: the orders left to ship and the payments started and never
  confirmed land in `/status/report`, and `c975l:health-check:run` asks the active gateway whether its keys still
  authenticate — a revoked or mistyped key reads from the config exactly like a working one
- **The orders check out against their own payments**, weekly and without being asked: `basket-integrity` reports
  the charge nobody was told about — money taken and no order delivered — along with five other disagreements
  nothing else in a shop ever puts side by side (see [what the orders are checked for](#what-the-orders-are-checked-for))
- A basket bar for the whole site, `<twig:c975LPayment:Basket:Navbar/>`, placed once by UiBundle's layout: shown
  as soon as the basket holds something, carrying the count and the total, and kept up to date without a page reload
- **A paid order is measured by Matomo's e-commerce tracking** on the page the buyer or the payer lands on - its
  lines, tax, shipping and discount, each selling bundle as its own category - whenever the site measures its
  audience with Matomo (UiBundle's `matomo_enabled()`), with nothing for a satellite bundle to add
- Its own stylesheet and icons, auto-registered through UiBundle's `BundleStylesheetProviderInterface` — the
  basket renders the same with or without ShopBundle installed, and a `price` class (with its `price--standalone`
  modifier and a `price-label` for the word above the figure, tuned through `--price-*` tokens) every bundle selling
  something draws its prices with
- **Delivery priced on a grid written in the back office**: a zone groups the countries posted at one tariff and
  carries its weight tiers, a parcel being charged at the first tier it fits in — the weight coming from the
  bundle that sells the article, through `WeighableBasketItemProviderInterface` (see
  [pricing delivery](#pricing-delivery-zones-and-weight-tiers))
- A `payment_shipping` block kind stating what delivery costs, its threshold read from the configuration and its
  starting price off the grid, drawn as its own silhouette in the back-office block picker through UiBundle's
  `BundleStylesheetManagementProviderInterface`
- A `payment_subscription_offers` block kind setting the subscriptions on sale side by side, by the month or the
  year, with what a year saves and what each one holds - see [comparing the offers](#comparing-the-offers)
- Promotional codes and gift cards through one basket field, an EasyAdmin CRUD for each, a card being minted
  either by a purchase or by hand from the back-office
- A gift card is drawn as a card: a flip card in the ID-1 format, its visual copied onto it at issuance, and a
  page of its own the buyer forwards to whoever the card is for - the code hidden under a panel until it is asked
  for
- Shared payment: an order is frozen and handed over as a link, so somebody else settles it without ever seeing
  who it is for
- Payment links: the shop types a label and an amount in the back-office and gets an address to send, for
  everything the catalogue does not sell - a deposit, a repair, an invoice
- **Subscriptions** charged monthly or yearly through Stripe Billing, the offers declared by the site and what
  they open decided by it: each period paid is an order of its own, numbered, invoiced and confirmed, and the
  member stops the renewal in one click - see [selling subscriptions](#selling-subscriptions)
- **Author statement**: on a site selling works written by authors (courses, books), what each author's works
  brought in over a month and the share they are owed, the staff reading every author and an author their own
  lines - see [paying the authors](#paying-the-authors)

---

## Requirements

- PHP >= 8.4
- [c975L/CoreBundle](https://github.com/975L/CoreBundle) (ships ConfigBundle and UiBundle)
- Stripe PHP SDK (`stripe/stripe-php`)
- Symfony HttpClient (`symfony/http-client`), which is what the Revolut gateway calls the Merchant API over
- Symfony Lock (`symfony/lock`) and FrameworkBundle 8.2, which queues a second click on "pay" behind the first (see [Baskets and sessions](#baskets-and-sessions))
- EasyAdmin

---

## Installation

```bash
composer require c975l/payment-bundle
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
php bin/console c975l:config:load-all
```

Add to `config/routes.yaml`:

```yaml
c975_l_payment:
    resource: "@c975LPaymentBundle/src/Controller/"
    type: attribute
```

### Install assets

```bash
php bin/console assets:install --symlink
```

This exposes the bundle's compiled stylesheet at `public/bundles/c975lpayment/css/styles.min.css` and the basket
icons it draws.

### Configure Stripe webhook

1. Sign in to your [Stripe Dashboard](https://dashboard.stripe.com/)
2. Go to **Developers > Webhooks** and click **Add endpoint**
3. Select the events `checkout.session.completed` (a payment), `charge.refunded` (a refund) and
   `charge.dispute.closed` (a dispute, acted on only when lost); on a site selling subscriptions, also
   `customer.subscription.created`, `customer.subscription.updated`, `customer.subscription.deleted`,
   `invoice.paid` and `invoice.payment_failed` (see [selling subscriptions](#selling-subscriptions))
4. Enter `https://your-website.com/payment/webhook/stripe` as the endpoint URL
5. Copy the signing secret and store it via the ConfigBundle dashboard (`stripe-webhook-secret`)

Do it twice, once in each Stripe space: the test dashboard has its own endpoint and its own signing secret, which
goes to `stripe-webhook-secret-test`. Once the site is live, an event of the test dashboard (a rehearsal run from a
local checkout) is answered 200 and ignored, so Stripe stops retrying it. A dashboard still pointing at ShopBundle's
old `/shop/stripe/webhook` has to be moved over: that url is gone, and every event sent to it now collects a 404.

### Configure Revolut

Everything is fetched at Revolut and copied into the ConfigBundle dashboard — and the same steps are written out
as a back-office procedure (**Management → Procedures**), for the shopkeeper who is not the one reading this.

Revolut keeps **two separate accounts** where Stripe keeps two spaces of one: the sandbox is opened at
`sandbox-business.revolut.com` and shares nothing with the live account — not its keys, not its orders, not its
webhook. Every step below is therefore done twice, once per account.

1. In the [Revolut Business dashboard](https://business.revolut.com), go to **Merchant > APIs > Merchant API >
   API Keys** and generate the **Production API Secret key**; store it as `revolut-secret`
2. Do the same on the [sandbox dashboard](https://sandbox-business.revolut.com) and store its key as
   `revolut-secret-test`
3. Declare the webhook, once per account. **Revolut offers no screen for it** and answers its signing secret
   once, so the bundle ships the call as a command:

   ```bash
   # payment test mode ON in the back-office → declares the sandbox webhook, stores revolut-webhook-secret-test
   php bin/console c975l:payment:revolut:webhook

   # payment test mode OFF → declares the live webhook, stores revolut-webhook-secret
   php bin/console c975l:payment:revolut:webhook
   ```

   The mode decides which account is called, which key is used and which entry the secret goes to — the command
   says which on its first line, before doing anything. Add `--url=https://example.com` when `site-url` is not the
   address to declare (a site being set up behind another one, a domain about to change).

4. Set `payment-gateway` to `revolut` if you want the basket to pre-select it. Revolut is offered to the customer
   as soon as its keys are stored, whether it is the pre-selected one or not — see
   [offering several providers](#offering-several-providers)

**It runs once per account, and stops itself if you forget.** Revolut adds a second webhook on the same url
rather than replacing the first — both then deliver every event, only the one whose secret is stored here is
accepted, and Revolut retries the refused one three times. So the command reads what is already declared for
that endpoint and refuses to stack on it; `--replace` takes the old one down before declaring a new one.

Doing step 3 by hand instead, for one account:

```bash
curl -X POST https://merchant.revolut.com/api/webhooks \
    -H "Authorization: Bearer YOUR_SECRET_KEY" \
    -H "Revolut-Api-Version: 2024-05-01" \
    -H "Content-Type: application/json" \
    -d '{"url": "https://your-website.com/payment/webhook/revolut", "events": ["ORDER_COMPLETED", "DISPUTE_LOST"]}'
```

The answer carries a `signing_secret`, which goes to `revolut-webhook-secret`; the sandbox call is the same one
against `https://sandbox-merchant.revolut.com/api/webhooks`, and its secret goes to `revolut-webhook-secret-test`.
Once the site is live, a sandbox event is answered 200 and ignored, so Revolut stops retrying it.

Without the signing secret the site refuses Revolut's notifications and no order is ever marked paid. A secret
mislaid is read back from the webhook's own details rather than by creating the webhook again.

`ORDER_COMPLETED` covers refunds too, Revolut making each refund an order of its own; `DISPUTE_LOST` is the
chargeback. A webhook declared before v6.21 listens to `ORDER_COMPLETED` alone: run the command again with
`--replace`, once per account. Revolut serves the disputes in production only, so a lost dispute cannot be tried
in the sandbox. A refund Revolut still counts on no order a day after it was made is logged and dropped rather
than refused again.

### Refunds and chargebacks

The refund is made at the provider - the back-office has no button for it - and the provider's webhook tells
the site. The order stays the one record of the sale:

- **Refunded in full**, or **a dispute lost**: the order goes `refunded`, dated (`refundedAt`), and stops handing
  anything over - `hasPaidFor()` answers no, the customer area shows it with its refund but without its files, and
  the gift cards it bought are deactivated (the orders they already paid for are left alone). A gift card that
  paid part of it is credited back, and its invoice is cancelled by a [credit note](#invoices). Every provider
  implementing `RefundableBasketItemProviderInterface` is then told to take back what it wrote at delivery (see
  [taking a refunded line back](#taking-a-refunded-line-back)). It stays in the books, the archive, the integrity
  checks and the member's data export.
- **Refunded in part**: nothing changes on its own - a gesture on the postage is no reason to take the book back.
  The amount is kept on the order and the dashboard warns for 30 days, opening the order listing filtered on the
  refunded ones, so the shopkeeper decides.
- An event replayed by the provider changes nothing, and a dispute is read on its close, never on its opening.

Two differences with Stripe are worth knowing before switching. **Orders link to nothing** in the back-office:
Revolut publishes no stable address for an order in its portal, so the id is shown rather than a link guessed at.
And **the customer who gives up on the checkout page is not sent back** to the basket - Revolut's hosted page
takes a url for the payment that went through and none for the one abandoned.

### Content Security Policy

Nothing to write. Validating a basket posts to the site, which answers with a redirection to the provider's
checkout, and `form-action` is checked on the whole redirection chain of a form navigation - not only on the
form's action. A policy limited to `'self'` therefore lets the order be created, then blocks the customer on their
way to the payment page.

`EventSubscriber\CheckoutCspSubscriber` completes that directive on the way out, with the hosts the *active*
provider declares through `PaymentGatewayInterface::getCheckoutDomains()` - `checkout.stripe.com` for the one
shipped here. Picking another provider in the back-office moves the policy with it, where a line written in your
own yaml would stay behind.

It only ever completes a policy your site already serves, and only its `form-action`: a site serving no CSP is
given none, and a policy not declaring that directive restricts no form submission in the first place. Nothing
else of the provider's recommended policy is needed either - this bundle redirects to the checkout, it never
embeds the provider's own script.

### Register Stimulus controllers

Nothing to register by hand. The bundle ships `controllers.js`, the entrypoint starting its own Stimulus app for
the `basket` controller - the one every add button, quantity control and basket bar is mounted on, in this bundle
as in the ones plugging into it. The controller itself is imported on demand, for a document actually carrying a
`data-controller="basket"` - which a layout carrying the basket bar writes on every page, a site selling nothing
downloading none of it. The entrypoint is auto-registered through UiBundle's script registry, as long as your
layout renders `{{ importmap(['app']|merge(bundle_scripts())) }}`, and its `importmap.php` entry is written by
`ImportmapProvider` the first time you `composer update` after installing the bundle -
`php bin/console c975l:config:check-importmap` reports it if it is missing.

---

## Usage

### The basket bar

`<twig:c975LPayment:Basket:Navbar/>` draws the bar shown at the bottom of the page as soon as the basket holds
something — the button carrying the count and the total, kept up to date by `basket.js` without the page being
reloaded. **UiBundle's layout places it once, on every page**, through an `include` with `ignore_missing`: nothing
to add to the site's layout, and no page, block or satellite bundle should emit it again — a second bar is never
filled. The bar mounts the `basket` controller itself, sitting outside every element a shop or a campaign carries
one on. It is hidden while the basket is empty, so it costs nothing on a site whose visitor buys nothing. It lives in this bundle
rather than in a satellite one because every bundle filling the basket needs it, whether the site sells products,
counterparts or prints.

### Public routes

| Route | URL | Description |
| --- | --- | --- |
| `basket_display` | `/shop/basket/display` | The basket page: its lines, the coordinates form and, if a provider offers any, the recommendations |
| `basket_add` | `/shop/basket` (POST) | Adds an item, the kind and its payload read from the request by the provider owning it |
| `basket_product_delete` | `/shop/basket/delete` (DELETE) | Takes one line out |
| `basket_delete` | `/shop/basket` (DELETE) | Empties the basket |
| `basket_json` | `/shop/basket/json` | The basket's total and quantity, for the header's counter |
| `basket_validate` | `/shop/basket/validate` | Numbers the basket and sends the customer to the provider - or straight to `basket_paid` when there is nothing to pay |
| `basket_paid` | `/shop/basket/paid/{number}/{securityToken}` | Where the customer comes back. Confirms the payment **with the provider** before anything is delivered |
| `basket_code_apply` | `/shop/basket/code` (POST) | Applies the one code the basket field takes, a promotional code or a gift card - ten tries per caller in 15 minutes, then a 429 |
| `basket_code_remove` | `/shop/basket/code` (DELETE) | Takes the code back off |
| `basket_shared` | `/shop/basket/shared/{number}/{securityToken}` | The customer's own page for an order they handed over, carrying the link to send |
| `basket_shared_pay` | `/shop/basket/pay/{number}/{shareToken}` | The payer's page: what is bought and what it costs, **and nothing of who it is for** |
| `basket_shared_paid` | `/shop/basket/pay/{number}/{shareToken}/done` | Where the payer lands, which is never the customer's own order page |
| `basket_short_pay` | `/pay/{shareToken}` | The same payer's page at an address short enough to travel in a text message — a 302 to `basket_shared_pay`, its token read whatever its case |
| `basket_reminder_unsubscribe` | `/shop/basket/pay/{number}/{shareToken}/no-reminder` | The way out every reminder of an unpaid order carries: a GET asks, a POST from the page's button stops them |
| `gift_card_display` | `/gift-card/{shareToken}` | The card as whoever it was bought for sees it - no account, `noindex`, `no-store`, and no code in the markup |
| `gift_card_reveal` | `/gift-card/{shareToken}/code` | What the scratch panel asks for, refused on a card taken out of circulation |
| `gift_card_pdf` | `/gift-card/{shareToken}/pdf` | The card as a file to print or keep, its code on it, refused on a card taken out of circulation |
| `customer_orders` | `/account/orders` | A signed-in buyer's own orders, newest first |
| `customer_order` | `/account/orders/{number}` | One order: its tracking, its lines and the files it bought |
| `customer_subscriptions` | `/account/subscriptions` | A signed-in member's subscriptions, with the buttons stopping the renewal and opening Stripe's page for the card - 404 on a site selling none |
| `customer_subscription_cancel` | `/account/subscriptions/{id}/cancel` (POST) | Stops the renewal of one of the member's own subscriptions, the period paid staying open; ends at once one not started yet |
| `customer_subscription_change` | `/account/subscriptions/{id}/change/{offer}/{interval}` | Moves one of the member's own subscriptions to another offer or period: GET shows what it charges now, POST makes it |
| `customer_subscription_manage` | `/account/subscriptions/{id}/manage` (POST) | Sends the member to Stripe's customer portal: card and past charges |
| `payment_subscribe` | `/payment/subscription/{offer}/{interval}` (POST) | Opens Stripe Checkout for an offer, `month` or `year`, starting at once when the waiver of the right of withdrawal is ticked, after the 14 days otherwise - see [selling subscriptions](#selling-subscriptions) |
| `basket_invoice_pdf` | `/shop/basket/invoice/{number}/{securityToken}` | The order's invoice, linked from the customer's own order page |
| `items_shipped` | `/shop/basket/items-shipped/{number}/{type}` | Asks for confirmation, then on its POST with a CSRF token marks a kind of item as shipped and emails the customer |
| `payment_store_notification` | `/payment/store/{store}` (POST) | Where Apple and Google announce a refund of an in-app purchase - see [selling in a mobile app](#selling-in-a-mobile-app) |
| `payment_webhook` | `/payment/webhook/{gateway}` (POST) | Where a provider announces a payment, a refund or a lost dispute - **the endpoint to declare in its dashboard**, with the events listed under [Stripe](#configure-stripe-webhook) and [Revolut](#configure-revolut) |
| `set_timezone` | `/set-timezone` (POST) | The browser's own timezone, posted once per browsing session by `basket.js` and held in the session so the dates this bundle prints read in the hour of whoever is reading them. Only a known identifier is kept |

`basket_add`, `basket_product_delete` and `basket_code_apply` read a JSON body sent as `Content-Type: application/json`
and answer 415 to anything else: a page of another site can post `text/plain` without a CORS preflight, never JSON,
which is what stands in for a CSRF token on these routes. `basket.js` sends that header; a site calling them from a
script of its own sends it too.

`basket_display`, `basket_validate`, `customer_orders`, `customer_order` and `customer_subscriptions` each have a `_localized` twin at
`/{_locale}/...`, answering in every language the site declares: the writing language keeps its bare url, and a
visitor who asked for another language is moved to the twin. The token urls and the invoice have none - they are read
in the order's own language. `PaymentLinkLocalizer` rewrites a link stored in content to the basket, its validation
or the order history into the language being read, its query string or anchor travelling with it.

**Every page this bundle serves a visitor answers `noindex`** — basket, shared order, gift card, shipping page,
the buyer's account pages — each of them being one visitor's own, and an indexed copy either an empty cart
standing for a page of the shop or an order handed to whoever searched for it. The basket and the unsubscribe
page keep `follow`, their links back to the products being worth passing on.

`basket_paid` carries a security token generated with the order number: it is what lets a customer reach their
own order page and nobody else's. **Reaching that url is never what delivers an order** — see
[Stripe webhook](#configure-stripe-webhook) and the [UPGRADE notes](UPGRADE.md), the payment being confirmed
with the provider on both paths.

`customer_orders` and `customer_order` are behind `IS_AUTHENTICATED_FULLY`, and only list baskets carrying a
`user`. An order that is not the asking user's own answers **404, not 403**: order numbers follow one another,
and a 403 would confirm which ones exist.

---

## Block kinds

![PaymentBundle blocks](.github/images/PaymentBlocks.png)

One tile per kind, captured on the showcase at [bundles.975l.com](https://bundles.975l.com/pages/blocks/Payment) - a kind with several variants shows only its first one, and a kind with no example there has no tile. Colors are the showcase's own theme, not what a site with its own theme renders.

The bundle registers two kinds with UiBundle's `BlockRegistry`, in the **Shop** category, beside the ones
ShopBundle offers.

| Kind | What it shows | Form type | Template |
| --- | --- | --- | --- |
| `payment_shipping` | What delivery costs and from which amount it is free | `ShippingBlockType` | `blocks/Shipping.html.twig` |
| `payment_subscription_offers` | The subscriptions on sale side by side, by the month or the year | `SubscriptionOffersBlockType` | `blocks/SubscriptionOffers.html.twig` |

> **Maintenance note:** update this table whenever a kind is added, renamed, or removed in `config/services.yaml`.

`payment_subscription_offers` stores a heading, an introduction and the visitors' button; the offers are read when the
page renders, and it is never cached, what it shows depending on who reads it (see
[comparing the offers](#comparing-the-offers)). It renders nothing on a site selling no subscription.

`payment_shipping` stores a heading and a free line only: the shipping grid, `shop-shipping-free` and `shop-currency` are
read at render time, so the announced amounts follow the configuration. The kind is nonetheless registered
`cacheable: true`: `Service\PaymentBlockCacheTagProvider` puts a tag of its own on its cache entry through
UiBundle's `BlockCacheTagProviderInterface`, and `Listener\PaymentCacheInvalidationListener` drops that tag
whenever a zone, a weight tier or either of those two settings is saved - none of which a `Block` event signals.

`Basket:Shipping` also takes those three as optional props, each falling back to its own configuration when
the caller hands over none. Only `GalleryShowcaseProvider` uses them: a block showcase runs on a site that
sells nothing, whose shop configuration is unset, and the block would otherwise render nothing at all there.

The block renders `components/Basket/Shipping.html.twig`, the threshold on its own. On a basket it is
`Basket:FreeShipping` that speaks instead, saying what is left to reach it — `Only 12.00 € more to get free
delivery` — which is what raises an order. `Basket:Items` renders it under the articles and above the totals on an
editable basket only, so neither the order emails nor the coordinates step carry it, and the basket controller
rewrites the line on every add and every removal. It says nothing at all on a
basket holding only files or services, which are never shipped.

---

## Codes and gift cards

The basket page carries **one** code field, and `BasketCodeService` is what tells a promotional code from a gift
card — the customer holds a code, not a category, and asking them which of the two they have is asking them to
know how the shop is built. Spaces and dashes are ignored, so a code read off a card is accepted as it is
written.

**One code per basket, and no stacking**: a card and a promotion applied together is a rule nobody wrote.

**A code is not guessed for free.** `basket_code_apply` is limited per caller (the client ip, by its /64 in IPv6) by
the `payment_code` limiter this bundle declares itself: 10 tries in 15 minutes, a sliding window, lifted under the
`test` environment. Past it, the answer is a 429 carrying `error.code_too_many_attempts`, which `basket.js` prints
as it prints any refused code. A site declaring its own `framework.rate_limiter.payment_code` decides instead. The
logs never carry a code whole: `Basket::getMaskedDiscountCode()` keeps the last four characters of a long one, none
of a short one.

`Discount` comes in two kinds, `percentage` and `amount`, and carries its own validity window, its quota and
the minimum it applies from. A `GiftCard` is a balance rather than a reduction: it pays the order down, over as
many orders as it takes, and what is left stays on the card. Both have their own EasyAdmin CRUD, and
`GiftCardService::issue()` mints a card either from a purchase or by hand from the back-office.

A code is set aside when the order is validated, in one conditional statement, so two baskets cannot spend it twice:
the second is refused before it pays anything. It is given back when the basket is reopened, deleted or abandoned, a
checkout given up on letting go of it after 24 hours (a shared order keeping it for `payment-share-validity` days, what its link is announced to last, then its payer claiming it again if it can). A payment reaching an
order that no longer holds it claims it again, and an order the code cannot cover is not delivered: it stays charged
and undelivered for the shop, named on the dashboard, with a button to deliver it again. The free-shipping threshold is weighed against what the basket holds and not
against what is paid, so a code never costs the customer the delivery they had earned.

### The card as an object

A card is not only a code: it is a **card**, and it is drawn as one — `<twig:c975LPayment:GiftCard:Card>` renders
it on UiBundle's flip card in the `credit-card` ratio, its recto carrying the visual, the site's logo, a line of
text and the amount, its verso the very same visual mirrored and faded, and the code. Everything printed on it is
**copied onto the card when it is issued** (`designImage`, `designText`, `scratch`) and never pointed at: the
visual belongs to whichever bundle sold the card (`Contract\GiftCardDesign`, which `ShopBundle` fills from the
product a card was bought on), and a design withdrawn from sale next month must not blank a card somebody still
holds. Nothing here has to know that ShopBundle exists.

### The address the card is seen at

A card is bought for somebody else, who has no account on the site — so each card carries a `shareToken`, and
`/gift-card/{shareToken}` is the page they open. The token is never the code: an address travels through browser
histories, referrers, chat servers and link previews. That page is answered `noindex`, `Referrer-Policy:
no-referrer` and `no-store`, the confirmation email prints its URL beside the code, and the back-office register
shows it on the card's detail page for the day a customer loses the message it was sent in.

**The code is not in the activity log either.** `GiftCard` carries `#[ActivityLogUnnamed]`, its `__toString()` being
its code: a back-office save leaves the card's type and id in that table, nothing to spend.

**The code is not in that page.** With the scratch panel on (the default), the markup holds no code at all: it is
asked for by `/gift-card/{shareToken}/code` once the panel is rubbed off — a link pasted into a chat is fetched by
a robot that reads the markup and runs no script. A card switched off is refused that request while still showing
its visual and its balance. Turn the panel off and the code is printed on the card as it stands, robots included.

**The card is also a file.** `/gift-card/{shareToken}/pdf` draws the two faces on an A4 to cut out at the size of a
bank card, which is what a card posted, slipped into an envelope or simply kept is. A printed card holds no panel to
rub off, so **its code is on it** — and it is refused on a card taken out of circulation, exactly like the panel. The
card's own page and the customer's order page both offer it.

**The card can be sent to its recipient directly.** When the basket carries a gift card, the checkout form asks for
an optional **recipient address** and a word to go with it (`Basket::$giftCardRecipientEmail` /
`$giftCardRecipientMessage`). Filled in, a `gift_card_recipient` e-mail goes out beside the buyer's own
confirmation - the amount, the buyer's message and the card's address, and **no code**: that message travels
through a mailbox that is not the buyer's. Left blank, nothing changes: the buyer gets the addresses in their own
confirmation and forwards them.

It is dispatched as its own `GiftCardRecipientMessage`, so a bounced recipient address never costs the buyer their
confirmation, and the handler re-reads the order rather than trusting the dispatch.

---

## VAT

Prices are held **VAT included**, which is what the customer is charged and what the gateway is handed, so the tax
is taken out of the price rather than added to it. Nothing is stored: `Service\VatCalculator` reads it back from
the basket, and the rate it uses is the one frozen on the line when the item was added — an order answers the same
amounts the day a rate is changed in the back-office.

| Rule | Why |
| --- | --- |
| One entry per rate, sorted | A recap states each rate; an average rate justifies nothing |
| The shipping is shared between the rates, in proportion of what each one weighs | Delivery is taxed at the rate of the goods it carries |
| A promotional code lowers the base | The goods are sold for less |
| A gift card does not | It pays the order, it does not discount it |
| A card sold is left out of the base | Money bought in advance is taxed the day it is spent |
| Rounded per line, the last rate taking what the roundings left | The shares always add up to the amount they came from |

`payment_vat_rate(itemData, kind)` answers the rate **one line** is taxed at, or `null` when it is taxed at none —
what the basket page, the order emails and the invoice state beside the article, a blank cell rather than a `0 %` a
shop would then have to explain. `payment_vat(basket)` answers the whole recap, `{rates: [{rate, total, base,
amount}], amount}`, all amounts in cents. The basket
page states the total as one line the controller keeps up to date, and the order and its email state one line per
rate, once nothing can move any more. A line of the basket also carries its own `totalVat`, written by the
provider through `VatCalculator::included()`.

---

## Invoices

A paid order is numbered, once. `Service\InvoiceService::assign()` is called from `paid()` — the one path the
database has already said runs once per order (`claimPaid()`) — so the sequence follows the orders that were
actually settled and holds **no gap**: an abandoned basket never takes a number out of it.

The number is `{prefix}{year}-{0000}`, the prefix being `shop-invoice-prefix` (`FA` by default). It is drawn from
`payment_invoice_sequence`, one row per year, bumped by the database rather than read, incremented in PHP and
written back — two orders settled in the same second would otherwise be handed the same number, which is the one
thing an invoice sequence must not do. Nothing there goes through the unit of work, so drawing a number never
flushes whatever the caller had pending on the order.

**An order refunded in full or lost to a dispute gets a credit note** (`assignCreditNote()`, called once by
`BasketRefundService`), numbered `{prefix}{year}-{0000}` with `shop-credit-note-prefix` (`AV` by default) in a
series of its own, so the invoices' one keeps no gap. It is the invoice under another title, stating the same
frozen seller and the invoice it cancels. An order never invoiced - a rehearsal among them - gets none.

The document itself is drawn on demand and kept nowhere: it says what the order says, and the order is the record.
`shop-invoice-mentions` is printed at its foot — registration numbers, a VAT number, or the article exempting the
shop from charging any. That is written by the shopkeeper, who is the only one who knows their own situation.

**Who issued the invoice is frozen with its number.** `assign()` copies the seller block — `site-owner`,
`site-address`, `site-contact-email` — and `shop-invoice-mentions` onto the order, and the file reads them back
from there rather than from the configuration. A shop that is renamed, moves, or crosses the VAT threshold would
otherwise be reissuing its old invoices under whoever it has become since, which the six years an invoice must stay
reproducible do not allow. A shop that has not said who it is yet freezes nothing rather than a blank block, so its
invoices go on reading the configuration until it is filled in; the orders billed before the freeze existed carry
nothing either, and fall back on the same live values they were already being drawn with.

| Where | What |
| --- | --- |
| `basket_invoice_pdf` | `/shop/basket/invoice/{number}/{securityToken}`, linked from the customer's own order page |
| `basket_credit_note_pdf` | `/shop/basket/credit-note/{number}/{securityToken}`, linked from the same page once the order is taken back |
| Back office | An **Invoice** action on every numbered order, and a **Credit note** action on every cancelled one, opening the same files |
| E-mail | `payment:invoice`, ticked on whichever templates the shop wants it on (see UiBundle's email attachments) — see [Documents attached to the e-mails](#documents-attached-to-the-e-mails) |

**A buyer may have it made out to their business**: the coordinates form offers a company name and a VAT number,
printed in the billed-to block, and asks an order posting nothing (files, a service, credits, an e-mailed gift card) for the business' postal address once a company is given - the postal address being asked of an order only when something is posted.
The next basket of that member is prefilled from their last business order; emptying the company drops the rest.
It is still a PDF, not an e-invoice — a Factur-X document, PDF/A-3 with its XML inside, sent through an approved
platform — and nothing here pretends to be one.

## Address labels

**Address labels** on the orders index draws the sheet to print: the paid orders with something still to post, ten
to an A4 at 105 × 57 mm, the size the stationers sell. Orders with no postal address at all drop out rather than
wasting a label.

Laid out as a table and not as floated boxes, and sized as 45 mm of content plus its padding rather than 57 mm with
the padding inside: floats and `box-sizing` are the two things dompdf and WeasyPrint read differently, and either
mistake prints every label off the paper (`ShippingLabelsSheetTest` guards both).

These are **address** labels, not carrier labels: a tracking barcode is issued by the carrier's own account and API,
which is an integration and not a template.

---

## Emails

Six e-mails follow an order: its confirmation, the two shipping notices, the download links, and the two reminders
for one left unpaid. Every one of them is composed from an `EmailTemplate` an admin edits in the back-office -
this bundle ships no Twig body beside them. `PaymentEmailTemplateProvider` declares all six in each language the site
offers (`framework.enabled_locales`) that has a `translations/payment.*.xlf` (English, French, Spanish, Italian,
German, Portuguese, Dutch, Swedish, Norwegian, Finnish, Danish, Polish, Greek, Romanian, Czech, Slovak, Hungarian,
Bulgarian, Croatian, Slovenian, Estonian, Latvian, Lithuanian and Icelandic are shipped), reading each sentence from it;
`c975l:ui:email-templates:ensure` seeds the ones a site does not have yet, and `EmailTemplateRenderer` renders that
same declaration if a row is ever deleted, so a deleted order confirmation is an uneditable one rather than a missing
one.

There is therefore exactly one place a sentence lives. Change the default wording in the catalogue and every site
that has not overridden it follows; change it in the back-office and that site alone does, for good.

What an admin edits is the sentences. What the code fills in are the slots: `order_link`, `items`, `counterparts`,
`customer_message`, `gift_cards`, `gift_cards_shared`, `gift_card_message`, `digital_items`, `withdrawal_waived`,
`download_links`, `delivery` and `account_invitation`, each rendered by a template of
`templates/emails/slots/` and each coming out empty when it has nothing to show - so an order carrying no gift card
prints no blank row. Move them around and put text between them: the composition is the admin's. Taking one out is
the one thing that is refused - an order confirmation without the order's lines confirms nothing - so a slot's kind
and name are locked and a submission that drops one has it put back (see UiBundle, "Data blocks move, they are
never deleted").

**The language is the order's, not the sender's.** `Basket::$locale` is stamped when the order is validated, the one
moment the customer's own request is there to be asked, and `BasketEmailSender` is the only place a basket e-mail is
sent - it switches the translator over for the whole build and puts it back afterwards. Without it a reminder, sent
by a nightly command, and a shipping notice, sent by the shopkeeper's click, would both be written in whatever
language happened to be current. An order taken before this was kept has no locale and is written in the site's own.

The subject is not composed in the back-office: `BasketEmailFactory::buildSubject()` builds it as
`Shop <name> - <what this email is about> - <order number>`, from the `payment` catalogs and the `shop-name` config.

**The envelope is the shop's, and the blind copy is its archive.** The six `shop-email-*` keys say who an order
e-mail comes from, who it answers to and who is copied on it; one left blank falls back on the site-wide `email-*`
address, blank meaning trimmed so a key holding a space alone is not turned into a broken sender. `shop-email-bcc`
is the only record the shop keeps of the confirmations and the download links that went out - nothing else stores
them - and left empty it says nothing, the e-mail simply leaving without it. The dashboard therefore warns while it
is empty, linking to the payment group of the configuration, where the six keys sit: they are the shop's own
senders and not the site's, and the *E-mail* group holds the site's.

**The shop is told of each sale by a message of its own.** `ShopNotifierInterface` writes to the site's `email-to`, in
the site's default language, when an order is paid, each period of a subscription charged on the
site being one, when a subscription is taken in a store or with a start put off (a store's renewals are left out), and
when an app purchase is delivered. `shop-sale-notification`, on by default, turns it off. The subject of a
test sale starts with `[TEST]`. A notice that cannot leave is logged and never stops the sale.

### Documents attached to the e-mails

An order e-mail can travel with files: its **invoice** (`payment:invoice`, this bundle's own
`InvoiceAttachmentProvider`) and the site's **terms of sale** (`legal:*`, UiBundle's
`LegalDocumentAttachmentProvider`). Which template carries which is ticked in the e-mail builder, one template at a
time - UiBundle's *ui-email-template* guided project walks through it - and that is the only decision:
`BasketEmailFactory` attaches what the template ticks, and a template with nothing ticked goes out with its body
alone. Tick them once `shop-invoice-mentions` and the terms of sale are written, not before.

Ticking the terms of sale on `confirm_order` is worth doing. Where the law asks for a **durable medium** — the terms
a customer accepted, handed to them at the moment of the sale — a link to a page is not one, the page being
rewritable afterwards (art. L221-13 of the Code de la consommation, and CJEU C-49/11 on the hyperlink); a file in
their mailbox is.

---

## Commands

| Command | Description |
| --- | --- |
| `php bin/console c975l:payment:baskets:retention` | Applies the retention rules below: deletes what nothing keeps any more, archives what is no longer current business |
| `php bin/console c975l:payment:baskets:remind` | Sends the first and second reminder to the customers who validated an order and never paid it |
| `php bin/console c975l:payment:store:publish [product]` | Creates or updates the in-app products at Apple and Google from what the site's `InAppProductProviderInterface` services sell, all of them or the one named - see [selling in a mobile app](#selling-in-a-mobile-app) |
| `php bin/console c975l:payment:revolut:webhook` | Declares the site's webhook endpoint at Revolut - which has no screen for it - and stores the signing secret it answers once. Once per Revolut account, `--replace` to declare it again |
| `php bin/console c975l:payment:subscriptions:renewal-notice` | Reminds the yearly members their subscription renews within six weeks and how to stop it, once per period - see [selling subscriptions](#selling-subscriptions) |

The retention, the reminders, the renewal notices and the publication in the app stores do not have to be scheduled by the site:
`Scheduler\PaymentMaintenanceTaskProvider` declares them, the retention pass at night, the reminders and the notices
mid-morning, and a site installing this bundle gets them without listing anything in its own `MaintenanceSchedule`.

---

## Retention

How long a basket lives is a legal duration and not a shop's preference, so the four are constants of
`Service\BasketRetentionService` rather than settings of each site.

| Basket | Kept | Then |
| --- | --- | --- |
| Never validated (`new`) | 14 days | Deleted, with the recovery cookie that names it |
| Validated, never paid | 30 days | Deleted - not a sale, and by then it holds a full postal address |
| Paid or shipped | 2 years | Archived: `archived` is stamped and the back-office list stops showing it |
| Paid or shipped | 10 years | Deleted, the accounting obligation having run out |

The ten years are those of article L123-22 of the Code de commerce, counted from the close of the accounting
year and not from the order, so the cut is the first of January of that year. The archive is the intermediate
archive the CNIL asks for once the data has served its purpose: a date on the order and a condition on the
back-office list, which is the logical separation it accepts - no second table. Customers still see their own
archived orders in the customer area, the restriction being on the shop's staff and not on them.

Deleting a basket deletes the payment attached to it: the relation is a unique `ManyToOne` without cascade, read
from the payment through the lazy `Payment::$baskets`, and a payment whose basket has gone is a row nothing points
to any more.

An account deleted or anonymized (ConfigBundle's `UserAnonymizedEvent`) takes its never-validated baskets with
it at once, through `EventSubscriber\AccountDeletionSubscriber`. A validated one waits for its thirty days, a
payment possibly still on its way, and its paid orders stay, nominative, for the ten years: an invoice names its buyer.
The same subscriber keeps an unused account from ConfigBundle's inactivity cleanup (`UserInactivityEvent`) while
it pays a running subscription (`SubscriptionService::hasRunning()`), a test one never counting.

---

## Reminders

A customer who validated an order and never paid it is reminded twice, the next day and a week later, and
never again - `BasketRetentionService` takes the order away at thirty days. Only a validated order can be:
a basket still `new` carries no e-mail more often than not.

The reminder links to the shared-payment route, which reopens the checkout of an order still waiting for its
money without asking for anything to be filled in again. Its token is only handed out when somebody shares
their order, so an abandoned basket is given one when its first reminder goes out — and both links the e-mail
carries, the payment one and the way out, are built on that same token.

**No consent is asked for, and a way out is carried instead.** A reminder is the follow-up of an order the
customer placed themselves and left unpaid, not prospection: it goes out without being asked for, and every one
of them carries the `reminder_unsubscribe` slot whose link stops them (`basket_reminder_unsubscribe`). Opening
it only asks, on `basket/reminder_unsubscribe.html.twig`: link scanners open every link of an e-mail on its arrival,
and would otherwise stop the reminders before anyone read them. Its button posts to the same url, the share token
being the proof, which stamps `Basket::$reminderOptOutAt` and renders `basket/reminder_unsubscribed.html.twig`. The opposition is read by the query itself rather than by the caller.
Payment links are left out of the reminders altogether — nobody walked out of a checkout there, the order having
been written in the back-office by a shopkeeper who chases their own client themselves. Nothing is sent while the
shop is in test mode.

The count lives on the basket in `remindersSent` and never touches `modification`: the retention pass reads
that date to know when the visitor last touched their basket, and a reminder writing to it would push the
purge back every time it fires.

---

## Paying for somebody else

An order can be frozen and handed over instead of paid: it is numbered, its checkout is not opened, and what
comes back is a link to send to whoever is going to settle it — a gift list, a parent paying for a student, an
invoice a company settles.

Two different tokens keep the two sides apart. The customer keeps their own `securityToken` and sees everything;
whoever pays follows a `shareToken`, which opens a page showing what is being bought and what it costs, **and
nothing of who it is for**. Handing over the security token instead would hand the payer the delivery page —
the recipient's name and address, which is the one thing a gift must not disclose.

An order already settled, or taken back to a basket by its customer, says so and offers nothing to pay rather
than opening a second checkout. An order frozen in the other payment mode (a rehearsal once the shop is live, or
the reverse) is refused, and each provider is asked again whether its lines can still be ordered - its refusal is
what the payer is told. The payer lands on a page of their own once the provider is done with them, and
never on the customer's order history.

The link the customer is given is the short one, `/pay/{shareToken}` — the same address a payment link travels
by, and the one they forward in a text message as readily as in an e-mail. It is a 302 to `basket_shared_pay`,
and reads its token whatever its case: this is an address that gets dictated over the telephone and retyped.

The checkout says how long the shop will hold such an order, read from **`payment-share-validity`** (days, 7 by
default), which is also how long its code stays set aside. The link keeps answering past it: stock only moves when
the order is paid, and `BasketRetentionService` takes an unpaid order away at thirty days whatever the setting says.

**Going back from the provider after paying charges nothing twice.** The customer who pays, then comes back with the
browser's button ahead of the webhook, still has a validated order. Calling off its checkout is refused, so
`BasketService` reads it back through `ReturnAwareGatewayInterface::readReturn()`; found paid, the order is settled the
normal way and no second checkout opens. A provider implementing `ExpirableGatewayInterface` and
`ReturnAwareGatewayInterface` gets this as it is; one with no `readReturn()` stays on its webhook.

**The checkout asks for no GDPR consent.** What it processes, the contract itself needs; a box the customer could
not refuse without giving up their order was never a consent. `Form\CoordinatesType` carries the terms-of-use and
terms-of-sales boxes alone, and the validation page prints the information line instead —
`text.gdpr_information` from UiBundle's own `ui` catalog, linking to the page `url-privacy-policy` names, and
skipped entirely while that setting is empty.

**Digital content or a service asks for the waiver of the right of withdrawal** (`Basket::asksWithdrawalWaiver()`),
a third box the buyer has to tick: the right is only waived when ticked expressly before paying. A crowdfunding
counterpart, supplied after the campaign, asks for none. The three boxes are checked on the server, not only by the
browser. The moment it is ticked is dated on the order (`withdrawalWaived`) and confirmed in the order e-mail by the
`withdrawal_waived` slot. An order shared is waived by whoever pays it, on the payer's page.

The privacy policy of UiBundle's `france/privacy-policy` model names the payment providers the shop offers
(`payment_gateways()`) in its "third-parties" section, from
`templates/legal/privacy-policy.<locale>.html.twig` - and Apple and Google once an in-app store is set up, see
[selling in a mobile app](#selling-in-a-mobile-app).

---

## Payment links

Being paid for something the catalogue does not sell — a deposit, a repair, a job, an invoice settled online.
**Payment link**, on the orders index, asks for a label, an amount and the customer's address, and hands back the
address to send them.

It is the shared order above, with the shop typing the line in place of a catalogue: nothing of the checkout, the
webhook, the payment row or this back-office is written twice for it. The order is created `validated` with its
own `shareToken`, and whoever follows the link opens their own checkout exactly as a payer does.

```php
// The one entry point, wherever you would rather write the link yourself
$url = $basketService->createPaymentLink('Deposit, Rue des Lilas', 25000, 'marie@example.org');
```

The amount is typed VAT included, as every amount of a basket is held, and `payment-link-vat-rate` is what the
tax is taken out of it with — a shop charging none leaves it at `0`. The line counts as a service, so a settled
link never joins the orders left to ship.

**The e-mail is required.** It is where the payment confirmation goes, and the shop's own copy travels in it as
the blind copy every basket e-mail carries.

**The address handed back is the short one**, `/pay/{shareToken}` — 28 characters less than the long one, which
is what a text message is short of. The share token is unique in its own right, so the order number beside it in
the long address guards nothing; the short route is a 302 to `basket_shared_pay`, which stays the one page
holding the "already settled" case and the `noindex` headers. The payment stays on your own domain, and that
matters more than the characters: a customer asked for their card on a shortener's domain has every reason not
to click.

**A link is settled once and is meant to be settled soon.** It is one order, so paying it twice is not possible,
and an unpaid one is deleted after 30 days like any other abandoned order — the link then answers a 404. No
reminder is ever sent for one: `findToRemind()` leaves the `CONTENT_FLAG_SERVICE` lines out, a shopkeeper who
wrote the order chasing their own client in their own words.

Nothing of this kind can be added to a basket from the front. `PaymentLinkItemProvider::findItem()` resolves
nothing and `validateAddition()` refuses, which is what keeps a visitor from posting themselves a line worth what
they choose.

---

### An order written by a page of the site

A sum the member types, a share of a common purchase: what is sold from a page rather than through the basket.
`createOrder()` writes the same frozen order for the provider of its kind, without touching the visitor's basket:

```php
// $item is what the provider's toBasketData() reads; its onBasketPaid() delivers the line
$url = $basketService->createOrder('catalog', $item, $user->getEmail(), $user, $returnUrl);
```

Redirect the member to `$url`. The order is filed under their account, and they come back to `$returnUrl`, an absolute
url, paid or not. The amount is the provider's: bound it on the server, never trust the one posted.
No delivery is charged nor any address asked: nothing to ship is sold this way.

## Baskets and sessions

The current basket is named by the session, which PHP recycles after 24 minutes of inactivity by default: a
visitor who filled a basket and left the page open would come back to an empty one, the row staying in the
database until the purge above.

`EventSubscriber\BasketRecoverySubscriber` gets it back to them, on the way in, by two means tried in that order:

- the `basket_recovery` cookie, which is the only one an anonymous visitor has. It carries the basket's own
  random token, is `HttpOnly`, `SameSite=Lax`, and lives as long as an untouched basket does (14 days);
- the basket the customer's account carries, which follows them from one device to the next.

Only a basket still open is handed back, and never one belonging to somebody else — a cookie surviving a logout on
a shared computer opens nothing. On the way out, the cookie mirrors what the session holds: an open basket poses
it, an order, an emptied basket or a purged row takes it away. **Nothing to declare in your application**, and
nothing overridable is involved: the subscriber only ever re-seats the basket's id in the session, which
`BasketService` reads as it always has.

A basket is validated **one request at a time per session**: `basket_validate` carries Symfony's `#[Lock]` on its
post, so a second click on "pay" waits for the first rather than racing it over the same basket, its checkout and its
code, then finds the order validated and opens the checkout again. The payer's page of a shared order,
`basket_shared_pay`, carries the same lock **per order**, whoever follows the link: the second payer calls off the
first checkout rather than leaving two payable. Both locks come from the `default` lock resource,
a file on the server unless `framework.lock` names another store - enough on one server, a shared store (Redis,
database) being needed behind several.

---

## Test mode

`payment-test-mode` is what tells a real order from a rehearsal, and it is switched from the dashboard's tile
rather than edited by hand. While it is on:

- the provider is called with its test keys (`stripe-secret-test`, `revolut-secret-test` and their webhook
  counterparts) instead of the live ones, so nobody is charged — Revolut's test keys being those of its sandbox,
  which is a separate space with its own orders
- every order number carries a `TEST-` prefix, and the basket pages carry a banner saying so
- the banner gives the test card of every offered provider, named after it (`4242 4242 4242 4242` for Stripe,
  `4929 4205 7359 5709` for Revolut), from the `label.test_mode_<slug>_card` keys of the `payment` domain — a
  provider shipping no such key is simply left out of the banner
- a payment links to the provider's test dashboard from the back-office, where the transaction actually exists

An order keeps the mode it was placed in: a shared or reminded one is never settled in the other mode, a checkout
opened in the other mode is never reopened (the visitor is told so with `error.checkout_other_mode` and starts a new
basket; once the shop is live, a rehearsal one can be deleted from the back office), a gift card takes the mode of the order
that bought it, and no reminder is sent for a rehearsal.

Nothing reads a key to guess any of this: a live key holding the word "test" anywhere used to turn a real shop
into a rehearsal, and a test key not holding it charged nobody while the site claimed it did.

Set both pairs of keys before switching, `isConfigured()` on the gateway answering whether the pair in use is
there at all. A shop whose active pair is missing - or unreadable, a sensitive value being decrypted on the way
out - says so on the dashboard (`PaymentAlertProvider`) and refuses to validate a basket rather than letting the
provider fail in front of the customer. [ShopBundle](https://github.com/975L/ShopBundle) has a test mode of its own, `shop-test-mode`, for a
catalog being filled in; the two are independent and either shows the shop's banner.

---

## Offering several providers

**A provider is offered to the customer as soon as its keys are filled in**, which is what `isConfigured()`
answers for the mode in use. A shop therefore opens a second provider by storing its keys and closes it by
clearing them — there is no list to keep in step with the keys, and so no way for the two to disagree.

`payment-gateway` still names one provider: **the one the basket pre-selects**, and the one an order nobody stood
in front of is charged with (a payment link, an order somebody else settles).

What follows from it:

- the basket shows a chooser only when more than one provider is offered; a shop paid through one asks nothing
- the slug the customer picks is checked against what is really offered before a checkout is opened — it comes off
  a form, and one naming a provider whose keys were cleared since the page was drawn would open a checkout the
  shop cannot be paid through. Anything unoffered falls back on `payment-gateway`, then on the first provider that
  does hold keys
- `Payment.gateway` records which provider took the money, and the customer's return is confirmed **with that
  provider** — not with the shop's default, which it may well not be
- the CSP names every offered provider's checkout, not only the default's
- `c975l:health-check:run` asks each of them whether its keys still authenticate, one row apiece
- the dashboard alerts when *no* provider holds keys, and when `payment-gateway` names one no bundle registers

A provider's display name in the chooser is the `label.gateway_<slug>` key of the `payment` translation domain.

---

## Selling in a mobile app

A site's mobile app sells through its store and nowhere else: Apple and Google require their own in-app purchase
for digital goods, and the app may not point to the site's shop. The store is then the merchant of record - no
basket, no invoice, no VAT on this side - so this runs beside the basket rather than through it, with the same
split as the basket's: the bundle verifies, records and takes back, the site says what it sells and what a
purchase gives.

**The site's side** is one service implementing `c975L\PaymentBundle\Contract\InAppProductProviderInterface`
(autoconfigured):

```php
public function getProducts(): iterable;                                          // InAppProduct objects: id, price in cents, names and descriptions per locale, review screenshot
public function supports(string $productId): bool;                               // whether this provider sells the product
public function deliver(string $holder, string $productId, string $store): void; // gives what was bought - called again on a restore, a retry or a refund reversed, so it must be harmless
public function revoke(string $holder, string $productId, string $store): void;  // takes back what a refund cancelled
```

A product id is derived, never typed: `InAppProduct::idFor('back', $slug)` turns `chateau-hurlton-orage` into
`back.chateau_hurlton_orage`, the only shape both stores accept. Apple never gives an id back once used, so
renaming the slug leaves the old product behind at the store. `$holder` is whatever the site calls the owner, 191
characters at most.

A product is kept for good unless it is declared `consumable`, bought again each time it is used up (a pack of
credits, a service paid per order):

```php
new InAppProduct('pack.small', 499, ['fr' => 'Petit pack', 'en' => 'Small pack'], consumable: true);
```

- Apple is told so when the product is created and **never lets it change afterwards**: decide before the first
  `c975l:payment:store:publish`, which fails for a product whose type changed since, asking for another product id;
- Google sells it again only once told the last one was used up, which `verify()` does after `deliver()`. Keep a pack
  listed in `getProducts()` as long as one may still be proved: one no longer listed is acknowledged only;
- each purchase gives one: a quantity bought in one go is not read, so the app never offers to choose it;
- a purchase finished is not restored by the stores: what it gave has to be kept on the site;
- `deliver()` runs once per transaction and gets no transaction id. When each purchase pays for one thing, name that
  thing in the holder after a `|`, `accountToken('u1|order-7')` then `verify($store, 'u1|order-7', $proof)`: the
  purchase, its delivery and its refund are then tied to it. Build that holder on the site, never from what the app
  sends alone, 191 characters at most.

**Buying**, from the site's own app endpoints, which know who the holder is:

1. the app asks for `InAppPurchaseServiceInterface::accountToken($holder)` and buys under it (`appAccountToken` at
   Apple, `obfuscatedAccountId` at Google): a proof copied from someone else's phone unlocks nothing;
2. it sends the proof - `{"transactionId"}` for Apple, `{"productId", "purchaseToken"}` for Google - and the site
   calls `verify($store, $holder, $proof)`, which asks the store itself, checks the token, records a
   `StorePurchase`, calls `deliver()` and acknowledges at Google (which refunds a purchase left unacknowledged for
   three days). "Restore purchases", which Apple requires, sends the same proofs again. A store that cannot be
   reached throws `PaymentUnavailableException`.

Apple is asked in production first, then in the sandbox: Apple's review buys in the sandbox from the production
app, so `payment-test-mode` plays no part here. The sandbox is asked too when production refuses the key (401), which
it does for an app never released on the App Store; if the sandbox does not know the purchase either,
`PaymentUnavailableException` is thrown. A sandbox purchase is delivered only to a holder named in
`payment-store-sandbox-holders`, comma-separated: put the account you hand Apple's reviewer there before submitting,
and your own testers; for anyone else `verify()` answers `false` and records nothing. A holder naming what they buy for
(`u1|order-7`) is known in full or by the part before the `|`.

A transaction is delivered once, the date on its row telling a retry from a replay: a failed delivery is retried by
the next call, while a "Restore purchases" on a delivered one only acknowledges it. The date is taken by one
conditional statement (`StorePurchaseRepository::claimDelivery()`), so of two calls verifying the same proof at once
only one calls `deliver()`; the claim and the delivery share one transaction, so a delivery that throws or a process
that dies rolls the date back for the retry.

**Refunds** reach `POST /payment/store/{store}`:

- Apple: declare `https://<site>/payment/store/apple` in App Store Connect, *App Store Server Notifications*,
  version 2. Each notification is a JWS checked down to Apple Root CA - G3, shipped in `config/certificates`;
- Google: create a Pub/Sub topic, set it in the Play Console under *Monetization setup*, and give it a push
  subscription to `https://<site>/payment/store/google?token=<google-play-notification-token>`.

A refund calls `revoke()` once, and only for a purchase that was delivered; a refund Apple reverses (`REFUND_REVERSED`), or a refunded purchase the store calls paid
again on a restore, calls `deliver()` again. The purchases are listed read-only in the back office, *Payment ›
In-app purchases*, and the guided project `payment-in-app-setup` walks through the settings below.

**The legal texts** follow on their own: once a store is fully set up, UiBundle's `france/terms-of-sales` model
gains an "In-app purchases" section after "Payment" (`templates/legal/terms-of-sales.<locale>.html.twig`: the
platform refunds the payment, the site owes the legal guarantees, the right of withdrawal waived by confirming the purchase),
its "Subscriptions" section tells that one taken out in the app is changed and stopped at Apple or Google, and
its `france/privacy-policy` names Apple and Google among the third parties. Both ask the Twig function
`payment_in_app_stores()`, the slugs of the stores whose `isConfigured()` holds - an app identifier alone shows
nothing.

**Settings**, in the `payment` group of the dashboard:

| Setting | Used for |
| --- | --- |
| `apple-bundle-id`, `apple-issuer-id`, `apple-iap-key-id`, `apple-iap-private-key` | Verifying purchases (App Store Server API, a key of type *In-App Purchase*) |
| `apple-app-id`, `apple-key-id`, `apple-private-key` | Writing the products (App Store Connect API, the team key) |
| `google-play-package-name`, `google-play-service-account` | Both, the service account invited on the app in the Play Console |
| `google-play-notification-token` | Telling Google's notifications from anybody's |

**The catalogue** is written by `c975l:payment:store:publish`, run every day by `PaymentMaintenanceTaskProvider`: a
product put on sale on the site, or given a new name or price, reaches the stores within a day. Only what changed is
written, the prices of the other countries being converted when the French one changes and never with the exchange rate.

- At **Apple** the product is created with its availability everywhere, then named in each language, priced on the French
  price point matching the price (1,00 € is one), else the one a cent below (138,00 € is sold at 137,99 €), any other price
  being refused, and given its review screenshot, without which Apple reviews nothing. The
  products ready are then sent to review together (`AppleReviewSubmitter`). Apple takes the first one of an app with a
  version of the app only: its submission is left prepared, for the next version to be added to it. Until that submission is
  over Apple locks the names, a new language or wording being written by a later run. A product in review is left alone until
  it is over, which the command tells without failing, as it does for a store down, tried again the next day.
- A **subscription** Apple has approved changes price two days later, Apple asking for a date ahead. A member
  already subscribed keeps their price when it goes up, and moves to the new one when it goes down, which Apple imposes.
- At **Google** it is a one-time product (`monetization.onetimeproducts`) with one option to buy it, priced exactly in
  France, converted by Google elsewhere, then activated. Google reviews no product.

---

## Selling subscriptions

A member pays every month or every year for access to something the site sells — a space, a catalogue, a
service. The bundle charges it through **Stripe Billing**, keeps a `Subscription` row in step with Stripe, and
records **each period paid as an order of its own**: numbered, invoiced in the same series, confirmed by the
`confirm_order` e-mail, listed in the member's order history, refunded like any order. What a subscription opens
stays the site's business: the bundle only says whether it is running.

### Declaring the offers

```php
use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Contract\SubscriptionOfferProviderInterface;

// Autoconfigured, no tag to write
final class CatalogSubscriptionOffers implements SubscriptionOfferProviderInterface
{
    public function getSubscriptionOffers(): iterable
    {
        // id, names per locale, monthly and yearly price in cents VAT included (null for a period not sold), VAT rate
        yield new SubscriptionOffer('catalog', ['fr' => 'Tout le catalogue', 'en' => 'The whole catalogue'], 900, 9000, 20.0);
    }
}
```

A site implementing none sees nothing of subscriptions: no menu entry, no account section, no e-mail templates, no
section in the terms of sale, the routes answering 404. On a site selling some, the account section shows only to a
member having one.

### Taking one out

Place the form beside an offer, outside any cached fragment (it carries the member's CSRF token):

```twig
{{ include('@c975LPayment/subscription/_subscribe_form.html.twig', {offer: 'catalog', interval: 'year'}) }}
```

`POST /payment/subscription/{offer}/{interval}` opens Stripe Checkout in `subscription` mode, priced inline: nothing is
created at Stripe beforehand. A visitor not signed in is sent to sign in first. Back from Stripe, the member lands on
`/account/subscriptions`.

The form carries a box, never required, by which the member asks for immediate access and waives their right of
withdrawal (art. L 221-28 of the French consumer code):

- **ticked**, the subscription opens and is charged at once;
- **left unticked**, it opens and is charged once the 14 days have run out (`Subscription::getStartsAt()`), a last day
  falling on a weekend or a French public holiday moving to the next one worked. The card is
  registered at Stripe and nothing is charged meanwhile, so giving it up costs neither a refund nor its fees. Until then
  `isWaiting()` is true: it opens nothing (`isSubscribed()`, `activeOffers()` and `countFor()` leave it out), it is
  not taken out twice nor moved to another offer, and the member cancels it in one click. A first charge the bank refuses
  opens nothing either while Stripe tries again.

The form is posted outside Turbo (`data-turbo="false"`), whose fetch cannot follow the redirect to Stripe: a site
overriding it keeps that attribute.

### Comparing the offers

Place the **Subscription offers** block on a page: one card per offer that is not `repeatable`, the switch between the
month and the year, what a year saves, and the subscribe form for a member signed in. A visitor gets a button on each
card and one under them, all leading where the block says, else to the sign-in. The buttons come last in the cards, lined
up at the bottom whatever each one lists. A phone shows one card at a time, picked by its name above them and opened on
the offer already paid for, else the one put forward (`featured`), its button staying in sight at the bottom of the
screen; past eight cards, they stay one under the other. Whoever already pays for one of them sees it marked and moves
to another instead of paying twice: **offers set side by side replace one another**, so one sold on top of the others
stays out of the cards.

To say what each offer holds, add a free one or put one forward, declare the cards, lowest offer first:

```php
use c975L\PaymentBundle\Contract\SubscriptionCard;
use c975L\PaymentBundle\Contract\SubscriptionCardProviderInterface;
use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;

// Autoconfigured, no tag to write; the texts are given in the reader's language
final class CatalogSubscriptionCards implements SubscriptionCardProviderInterface
{
    public function __construct(private readonly SubscriptionOfferRegistry $offers)
    {
    }

    public function getSubscriptionCards(): iterable
    {
        yield new SubscriptionCard('free', 'Free', features: ['The first item']);
        yield new SubscriptionCard('catalog', 'Catalogue', $this->offers->get('catalog'), pitch: 'Everything', features: ['Every item'], includes: 'Free', featured: true);
    }
}
```

The same cards go on a page of the site's own, outside any cached fragment, here for a subscription sold per thing:

```twig
{{ include('@c975LPayment/subscription/_offers.html.twig', {cards: payment_subscription_cards(), subscribe: true, reference: catalog.uuid, reference_label: catalog.name}) }}
```

`subscribe: false` compares without a form, `link` then giving each card a button leading there, the free one
included and whoever reads. `__card__` and `__interval__` in that address are replaced by the id of the card and the
period picked (`/spaces?plan=__card__&interval=__interval__`), for a site asking something more before the checkout. A
page drawing its own cards takes only the pieces it needs:
`_periods.html.twig` (the switch; `model` names the property of a live component) and `_price.html.twig` (one price), fed
by `SubscriptionOffer::prices()`, where the price per month and the saving are worked out. The filter `payment_short_price` writes an amount in cents
without its zeros (`{{ 13800|payment_short_price('EUR') }}` gives "138 €", 750 gives "7,50 €"): a yearly price of twelve
round months keeps the price per month short too.

The block has three hooks, filled by a template of the site at
`templates/bundles/c975LPaymentBundle/blocks/SubscriptionOffers.html.twig` that extends
`@!c975LPayment/blocks/SubscriptionOffers.html.twig`: `subscription_offers_cards`, `subscription_offers_note` (empty,
under the cards) and `subscription_offers_cta`. Colors: `--subscription-accent` (the theme's `--primary` by default),
`--subscription-saving-background` and `--subscription-saving-color`.

### Opening what it sells

```php
use c975L\PaymentBundle\Service\SubscriptionCheckerInterface;

$checker->isSubscribed($user, 'catalog');   // bool
$checker->activeOffers($user);              // ['catalog']
```

Read from the rows alone, never from Stripe while a page renders: a subscription opens what it sells while it is
`active`, `trialing` or `past_due` (Stripe still retrying a renewal), its start has come and its period paid has not
ended. A test one never opens anything.

A site creating something only once it is paid for (a space, a workspace...) listens to `SubscriptionConfirmedEvent`,
dispatched when Stripe confirms a subscription, started or waiting for its start. It opens the checkout itself, with
what it needs back in `metadata` (Stripe's limits: strings of 500 characters, 50 entries, 11 of them the bundle's own):

```php
$url = $subscriptionService->subscribe($user, $email, 'catalog', SubscriptionInterval::Year, $locale, $successUrl, $cancelUrl,
    reference: $uuid, referenceLabel: $name, startNow: $waiverTicked, metadata: ['catalog_name' => $name]);

#[AsEventListener]
public function create(SubscriptionConfirmedEvent $event): void
{
    // $event->subscription->getReference(), $event->metadata['catalog_name']
}
```

The listener runs in the transaction writing the subscription: when it throws, nothing is kept and Stripe sends its
notification again. It is told again of a subscription coming back from unpaid, and of test ones, so it checks first
what exists already. A subscription bought in a store dispatches nothing.

Stripe adds `session_id` to `$successUrl`. The page there confirms the subscription at once rather than waiting for the
webhook, which stays needed for a member closing the tab, then redirects to its own url without `session_id`, so that
reloading it asks Stripe nothing more. `/account/subscriptions` does the same:

```php
if ($request->query->has('session_id')) {
    $subscriptionService->confirmReturn($request, $user);

    return $this->redirectToRoute('catalog_paid', ['uuid' => $uuid]);
}
```

Only a subscription taken out by that member is confirmed, and a provider out of reach is logged, never thrown.

### Sold per thing rather than per member

A site selling a subscription per thing of its own (a family, a workspace...) rather than per member passes that
thing to the form, its id as `reference` (`[A-Za-z0-9][A-Za-z0-9_.-]{0,63}`) and its name as `reference_label`:

```twig
{{ include('@c975LPayment/subscription/_subscribe_form.html.twig', {offer: 'catalog', interval: 'year', reference: catalog.uuid, reference_label: catalog.name}) }}
```

The post goes through only when a voter of the site grants `SubscriptionReference::SUBSCRIBE`
(`PAYMENT_SUBSCRIBE_FOR`) on that reference: with none, nothing is ever taken out for a reference. The row keeps the
reference and its name, shown beside the offer's on the member's page and in the back-office.

```php
$checker->countFor('catalog', $catalog->getUuid());   // running subscriptions paying for it, whoever took them out
```

An offer declared `repeatable: true` is taken out several times for the same reference, each one adding a unit (an
extra storage tranche...); any other offer once per reference. A subscription paying for a reference never counts in `isSubscribed()` nor `activeOffers()`, which read
what the member holds for themselves.

### Moving to another offer or period

A member changes offer, or passes from the month to the year, without a second subscription: link their subscription to
the change page, which shows what Stripe would charge now, the time left deducted, and asks for the waiver again.

```twig
<a href="{{ path('customer_subscription_change', {id: subscription.id, offer: 'catalog', interval: 'year'}) }}">...</a>
```

The change is made at once: the difference is charged or credited, and a card refused leaves the subscription as it
was. A subscription that ended, one whose payment is overdue (`past_due`), one not started yet, one taken out in a store, a `repeatable` offer and an offer already running for the
same reference are refused. The site picks which of its offers replace one another, and links only those. In PHP:
`SubscriptionService::previewChange()` and `change()`. A provider able to do it implements
`ChangeableSubscriptionGatewayInterface`, as Stripe does.

### Time paid ahead: a gift, a shared kitty

Several people may pay for what one member subscribed to. The site sells days its own way (see
[An order written by a page of the site](#an-order-written-by-a-page-of-the-site)) and adds them to the subscription,
whose next charge is put off by as many days:

```php
// The reference (an order's number) never counts twice; false when the charge cannot be put off, or not that far yet
$added = $subscriptionService->postpone($subscription, 30, $basket->getNumber());
```

A negative number takes days back, the next charge staying tomorrow at the earliest: give it a reference of its own
(`$basket->getNumber() . '-refund'`), the one that added the days being counted already. `isPostponable()` says beforehand
whether it may work: a store, a late payment and a subscription not started yet refuse. Stripe accepts a charge up to
two years away (`SubscriptionService::LONGEST_POSTPONEMENT_DAYS`): past it, try again later with the same reference.
Never call it from a listener of `SubscriptionConfirmedEvent`, which already holds the subscription's lock.

When days sold before the subscription are taken back (a refund), `bringForward($subscription, $startsAt)` brings its start
and first charge to that day: tomorrow at the earliest, never before the end of a right of withdrawal kept, never later
than it was. The member receives the `subscription_deferred` e-mail again with the new day, unless they stopped the
subscription. Read `getStartsAt()` afterwards for the day kept, and keep the access open until then.

While time is paid ahead, a change to a dearer offer charges nothing: the days left are carried over at the price of
the new one (`changeDate()`). A cheaper offer waits for them to run out (`waitsForPaidDays()`), the cards saying the day.

Days sold **before** any subscription are the site's own to hold. A listener of `SubscriptionOpeningEvent`, dispatched
before the checkout opens, has the subscription start when they end:

```php
#[AsEventListener]
public function __invoke(SubscriptionOpeningEvent $event): void
{
    // The latest of this day and the end of the withdrawal period wins
    $event->startAt($paidUntil);
}
```

It starts 49 hours away at the earliest, Stripe asking for 48: keep the access open until then. Throwing an
`\InvalidArgumentException` refuses the subscription. A provider able to put a charge off implements
`PostponableSubscriptionGatewayInterface`, as Stripe does.

Tell the member before they pay by giving the same day to the form, or to `_offers.html.twig` which hands it on:

```twig
{{ include('@c975LPayment/subscription/_subscribe_form.html.twig', {offer: 'catalog', interval: 'year', starts_at: paidUntil}) }}
```

It then reads "Starts on 01/03/2027: nothing is charged before" in place of the start at once. The start after the 14 days
stays told beside it while they may end later than the days already paid.

### What Stripe sends, and what the bundle does with it

Add `customer.subscription.created`, `customer.subscription.updated`, `customer.subscription.deleted`,
`invoice.paid` and `invoice.payment_failed` to the webhook (see [Configure Stripe webhook](#configure-stripe-webhook)).
Every event reads the subscription back from Stripe and writes it over the row, under a lock, so replays and
events out of order change nothing. `invoice.paid` records the period as an order (`BasketService::recordSubscriptionCharge()`),
once per payment intent; a refund or a dispute of that period finds that order through the same payment intent.
A restricted key needs, beside Checkout, write access to **Subscriptions**, **Invoices** and **Products** (the last two for a
change of offer, read access to **Invoices** being enough without it), and write access to **Customer portal** for the "Payment method and charges" button, configured once in the Stripe dashboard
(**Settings > Billing > Customer portal**).

### What the member is owed

- **Their right of withdrawal**, kept by default: without the box ticked, the subscription starts and is charged only
  after the 14 days, an e-mail (`subscription_deferred`) giving the date and how to give it up for nothing. The same e-mail tells a start
  put off by days already paid, so its wording names no reason; a template already stored keeps its own.
- **One click to stop the renewal**, on `/account/subscriptions` and in the account section (art. L 215-1-1): the
  period paid stays open to its end, nothing more is charged.
- **A notice before a yearly renewal**, about six weeks ahead, with the date, the price and how to stop it (art. L 215-1),
  sent once per period by `c975l:payment:subscriptions:renewal-notice`, scheduled every morning.
- **An e-mail when a renewal is refused** by the bank and **when the subscription ends**.
- **An account deleted ends its subscriptions at once** at Stripe, nobody being charged for an account that no
  longer exists.

### Selling them in the app too

The same offers are sold in the site's mobile app through the stores, nothing to declare beyond the offers: each
period of each offer is an auto-renewable product of its own, `StoreSubscriptionProduct::idFor('catalog', SubscriptionInterval::Year)`
giving `sub.catalog.year`, and both periods of an offer share one Apple subscription group (`sub.catalog`), so a member
switches period inside it without holding both. `c975l:payment:store:publish` writes them with the one-off products:
at Apple the group, the subscription, its names, its French price point (a cent below when Apple has none at the price) and its equivalent in every territory
(written when the French one changes, only the territories not at their price yet, France last, so a run cut short is finished by the next; members already subscribed keep theirs); at Google a subscription
of one base plan named after the period (`month`, `year`), priced exactly in France, converted by Google elsewhere,
then activated.

Offers replacing one another share one Apple group, so a member moves between them without paying both. Each names it,
with what Apple shows above them all and its rank, 1 for the offer opening the most:

```php
yield new SubscriptionOffer('catalog', $names, 900, 9000, storeGroup: new StoreSubscriptionGroup('catalogs', ['fr' => 'Catalogues'], 2));
yield new SubscriptionOffer('catalog-premium', $premium, 1900, 19000, storeGroup: new StoreSubscriptionGroup('catalogs', ['fr' => 'Catalogues'], 1));
```

Decide it before the first publication: Apple never moves a subscription from one group to another, and its rank is
written when it is created.

From the site's app endpoints, the app buying under the same `accountToken($holder)` as a one-off purchase:

```php
use c975L\PaymentBundle\Service\StoreSubscriptionService;

$storeSubscriptions->products();                                  // every StoreSubscriptionProduct on sale, for the app to list
$storeSubscriptions->verify($store, $user, $holder, $proof);     // true while it opens what it sells; again on a restore, harmlessly
```

`verify()` asks the store, checks the account token, keeps a `Subscription` row of gateway `apple` or `google` for
the member (key: the original transaction at Apple, the purchase token at Google, both surviving renewals) and
acknowledges it at Google. For a subscription paying for a thing of the site (see the `reference` above), the app buys
under `accountToken($holder, $reference)` and the reference and its name are given last:

```php
$storeSubscriptions->accountToken($holder, $catalog->uuid);       // ties the member and the thing: the proof opens no other
$storeSubscriptions->verify($store, $user, $holder, $proof, $catalog->uuid, $catalog->name);
```

No voter runs here: the site checks who may pay for that reference, and that nobody already does, **before** giving the
token. Refuse it too to a member whose store account already pays for another reference: Apple runs one subscription of a
group at a time, and would change that one. Once that one has ended, bought again for another reference or by another
member, Apple keeps the same original transaction: `verify()` then moves the row to them, on the token it now runs under. A sandbox subscription is kept only for a holder named in `payment-store-sandbox-holders`.
`SubscriptionCheckerInterface` then reads it like any other. Every change the stores notify on `POST /payment/store/{store}`
(the same urls as the refunds) reads the subscription back from the store and writes it over the row; a Google token
replacing another ends the replaced row, and one bought again from Google Play once expired goes to the replaced row's member.

The store is the merchant of record: such a row makes **no order, no invoice, no renewal notice, no e-mail to the member**
(the shop alone is told, by `shop-sale-notification`), and an account deleted leaves it to the store. It is stopped in the store alone: the member's page shows "Manage in the App
Store" or "Manage in Google Play" instead of the two buttons (Twig `payment_subscription_store_url(subscription)`).

The four e-mails are EmailTemplates an admin composes (`subscription_deferred`, `subscription_renewal_notice`, `subscription_payment_failed`,
`subscription_canceled`), seeded only on a site selling subscriptions. The terms of sale model gains a
"Subscriptions" section (`data-legal-id="subscriptions"`) on such a site.

## Paying the authors

A site selling works written by authors - courses written by trainers, books by their contributors - tells the
bundle which works a basket line covers and who wrote each, and the "Author statement" screen gives, month by
month, what each author is owed. It implements `Contract\AuthorStatementProviderInterface`, auto-tagged, one per
kind of basket line:

```php
use c975L\PaymentBundle\Contract\AuthorStatementProviderInterface;

final class CatalogAuthors implements AuthorStatementProviderInterface
{
    // The kind its BasketItemProviderInterface sells
    public function getKind(): string
    {
        return 'catalog';
    }

    // A pack covers each of its works, split evenly between them; a single work covers itself
    public function getWorks(string $code): array
    {
        return 'pack-1' === $code ? ['item-1', 'item-2'] : [$code];
    }

    // The author of a work, null for a work of the house, which owes nothing
    public function getAuthor(string $work): ?string
    {
        return 'item-1' === $work ? 'author-1' : null;
    }

    // The author the signed-in account writes as, null for anyone else
    public function getCurrentAuthor(): ?string
    {
        return null;
    }
}
```

For every real order delivered in the month, by the day of its invoice (test ones left out, one a gift card covered
in full counted), `Service\AuthorStatement` counts what was really collected for each work of an author: its line's
frozen total, a promotional code spread over the lines it lowers (a gift card pays an order, it discounts nothing),
the shipping left out, a partial refund taken off in proportion of what the provider charged, nothing kept once the
order is refunded in full. A refund coming later lowers the month of the order's invoice, never the month it came
in: a month already paid to its author is evened out by hand. That amount is taken before VAT at the line's rate, and the author's share is `payment-author-share` percent of it (50
by default, kept between 0 and 100), set on the "payment" group of the configuration.

The screen (`AuthorStatementController`, route `management_payment_author_statement`, link of the "Payments"
section), its guided project and the `payment_author_statement` MCP tool stand behind the voter attribute
`AuthorStatementVoter::READ`: editors, admins and the super admin read every author, an account `getCurrentAuthor()`
names reads its own lines alone, anyone else is refused. A site implementing no provider sees none of them. The
transfer itself is made on the author's invoice, outside the site.

## Adding a payment provider

Implement `c975L\PaymentBundle\Contract\PaymentGatewayInterface` in a service (autoconfigured, no manual tagging
needed) — see `c975L\PaymentBundle\Gateway\StripeGateway` and `c975L\PaymentBundle\Gateway\RevolutGateway` for
the two reference implementations, one built on a vendor SDK and the other on plain http calls. Five methods: the
provider's slug, whether its keys are set, opening a checkout from a `CheckoutRequest` and answering a
`CheckoutSession` (where to send the customer, and what the provider calls that checkout by), reading a webhook
payload into a `PaymentNotification` (signature verification included), and the provider's own back-office url for
a transaction.

Then add the slug to the `choices` of the `payment-gateway` config entry, and the site owner picks it from the
back-office. The webhook url follows the slug: `/payment/webhook/<slug>`.

Four further interfaces are optional, and a gateway implementing none of them stays perfectly valid — each is
kept apart precisely so that adding one never breaks a provider that already exists:

| Interface | What it buys | Without it |
| --- | --- | --- |
| `VerifiableGatewayInterface` | tells a revoked or mistyped key from a working one | the health check reports the gateway as skipped |
| `ReturnAwareGatewayInterface` | confirms the payment when the customer returns, rather than waiting on the webhook | the webhook alone confirms it, a moment later |
| `ReturnAwareSubscriptionGatewayInterface` | the same for a subscription, on top of `SubscriptionGatewayInterface` | the webhook alone confirms it, a moment later |
| `ExpirableGatewayInterface` | calls off a checkout whose basket has been edited | the stale checkout stays payable and is refused on its amount at delivery |

Nothing else of the bundle knows a provider exists: `BasketService` prices the basket, hands it over as a
`CheckoutRequest` and gets back a `CheckoutSession`.

**The site delivers on a payment the provider confirms, never on the url the customer returns with** — that url is
handed to them before they pay. `BasketService::paid()` refuses to deliver a basket that has something to pay and
no payment recorded as finished, whichever of the two paths reaches it.

---

## Adding a new kind of sellable item

Implement `c975L\PaymentBundle\Contract\BasketItemProviderInterface` in a service (autoconfigured, no manual
tagging needed) — see `c975L\ShopBundle\Service\ProductBasketItemProvider` (kind `product`) or
`c975L\CrowdfundingBundle\Service\CrowdfundingBasketItemProvider` (kind `crowdfunding`) for reference
implementations.

The one thing to get right is the pair of hooks around the payment. A provider **hands over** what it will need
once the basket is delivered, and gets it back verbatim:

```php
// Called once the basket is validated, before the customer is sent to the provider
public function onBasketValidated(Basket $basket, array $itemsOfThisKind, array $requestData): array
{
    // Whatever the checkout form collected that lives nowhere else - return [] when there is nothing
    return ['name' => $requestData['coordinates']['contributorName'] ?? null];
}

// Called once the basket is paid, and once only
public function onBasketPaid(Basket $basket, array $itemsOfThisKind, array $checkoutData): void
{
    // $checkoutData is exactly what the call above returned
}
```

**Do not keep that data in the session, and do not read the current request here.** `onBasketPaid()` is reached
from the payment provider's webhook as well as from the customer's return, and the webhook is a request from the
provider: it carries no session of that customer. Anything left in the session is lost for everyone who does not
come back to the site before the webhook lands. What is handed over is kept on the basket (`checkout_data`) and
dropped as soon as the basket is delivered or its checkout called off — it carries the customer's own details, it
is no record.

Most kinds have nothing to carry: what was ordered is already on the basket, so `onBasketValidated()` returns `[]`
and `onBasketPaid()` reads `$itemsOfThisKind`. That is what `ProductBasketItemProvider` does.

### Saying what a line weighs

A provider selling something that is posted also implements
`c975L\PaymentBundle\Contract\WeighableBasketItemProviderInterface`, whose single
`getWeight(array $itemData): ?int` answers the weight of one line **in grams, quantity included** — null for a
download, a service, or an article carrying no weight. Kept apart from `BasketItemProviderInterface` so that a
provider selling nothing that ships, or one whose catalogue is not weighed yet, stays valid without it.

What the interface settles is where the fact lives — with the bundle that sells the article, never with the
checkout, which owns the grid it is priced on (see below).

### Saying that something is posted

A provider selling anything posted also implements
`c975L\PaymentBundle\Contract\ShippingBasketItemProviderInterface`, whose single `shipsParcels(): bool` says
whether it currently offers something posted — false for a print service switched off. **It is opt-in**: a
provider not implementing it is taken for posting nothing, so the dashboard reports an empty shipping grid only
where some installed provider answers true, a site selling credits or payment links alone not being told to fill a
grid it does not need.

### Saying where the catalogue is

The basket's "continue shopping" button goes back to a listing this bundle knows nothing about, so the provider
selling out of one also implements `c975L\PaymentBundle\Contract\CatalogueBasketItemProviderInterface`, whose
single `getCatalogueUrl(): ?string` returns its address — generated by the provider itself, which is the only one
to know the parameters and the fragment its own listing takes. Null when the catalogue is not reachable for now.

The first provider answering an address wins, and where nothing installed sells out of a catalogue — a site taking
payment links alone — the button is simply not drawn. Kept apart from `BasketItemProviderInterface` for the same
reason as the weight above: a provider selling a one-off payment link has no listing to return to.

### Selling to an account only

A provider whose lines land on an account rather than at an address — credits, a subscription — also implements
the marker `c975L\PaymentBundle\Contract\AccountBasketItemProviderInterface`. The basket is still filled freely;
at the checkout, an anonymous visitor holding such a line is redirected to the site's `app_login` route, then back
to the checkout once signed in. `validateCheckout()` remains the provider's own guard.

### Taking a refunded line back

A provider whose `onBasketPaid()` wrote something of its own — credits, a stock count, a numbered copy — also
implements `c975L\PaymentBundle\Contract\RefundableBasketItemProviderInterface`, which extends
`BasketItemProviderInterface` with one method:

```php
public function onBasketRefunded(Basket $basket, array $itemsOfThisKind): void
```

It is called once the order is refunded in full or a dispute lost, the order already `refunded`, with this
provider's own lines, after the credit note - never on a partial refund, never twice, and never on an order charged
but not delivered, whose effects were rolled back with it. It is reached from the provider's webhook, so it
reads nothing off the request. An exception is logged and the other providers are still told, the refund itself
standing. A provider whose access is read off the order alone (`hasPaidFor()`) needs nothing of it.

### Selling to adults only

A line whose `toBasketData()` writes an `age` (`"18-"`, as ShopBundle does for a product declaring one) is paid for once CoreBundle's age verification found the visitor of age, on a site that filled its three `age-verification-*` keys. The basket is still filled freely; at the checkout, `Basket::getMinimumAge()` reads the highest age any line declares, the age gate stands in place of the coordinates form, and a form posted around it is turned back with `flash.age_verification_required`. Nothing for a site without the keys, nor for a basket whose lines declare no age.

### Recommending something beside the basket

A provider offering cross-sell implements `c975L\PaymentBundle\Contract\BasketRecommendationProviderInterface`:
`getRecommendations(Basket $basket, int $limit): array` returns **its own entities**, and `getTemplate(): string`
names the template drawing them, handed those entries as a `recommendations` variable and nothing else. The markup
belongs to whichever bundle recommends — this one only says where the strip goes on the page. Only one provider is
expected, the first registered winning; with none, the strip is left out.

---

## Pricing delivery: zones and weight tiers

Delivery is read off a grid an admin writes in the back office, under **Paiement → Zones de livraison**. A
`ShippingZone` groups the countries posted at one tariff and carries its weight tiers (`ShippingRate`), edited in
the same screen. A parcel is charged at the **first tier it fits in**, that tier's ceiling included; the tier with
no ceiling catches everything above the others. The zone naming **no country** is the default one, where a country
named in no other falls — a shop posting everywhere at one tariff writes that zone and nothing else.

**Nothing written is nothing charged.** No zone at all, or a zone holding no tier, and delivery is
free. That is deliberate and it is silent, so `ShippingHealthCheckProvider` reports each of those cases on the
dashboard - an empty grid only where something posted is on sale (see above) - rather than leaving them to be found on a month of orders, every row linking to the zone list. A parcel
heavier than every tier of its zone is the exception: the shop never said what it costs, so `validate()` refuses
the order rather than posting it free - above `shop-shipping-free` too, and the basket page says so beforehand
(`shippingTooHeavy` in its json). So is a country no zone names on a grid without a default zone: a grid written
for some countries does not post free everywhere else, and the order is refused with `error.shipping_unavailable`. The dashboard names the zones holding no tier and the zones stopping short on two
separate rows, the first posting free and the second refusing.

The parcel's weight is summed from the lines whose provider implements `WeighableBasketItemProviderInterface`; a
line that weighs nothing leaves it where it stands. `shop-shipping-free` still takes delivery off a basket above
its threshold, and a threshold left unset is no threshold at all.

`PaymentDemoFixtureProvider` writes a grid to look at rather than one to imagine: three zones — the country the
shop is in, everything around it at another price, and the catch-all taking the rest — each with its weight tiers,
loaded with whatever demo dataset the application installs.

The country is only known once the customer gives an address, so the basket page prices the parcel on
`shop-shipping-country` and reads as an estimate; `validate()` counts the basket again once the address is bound,
which is what the order is charged. A page stating what delivery starts at reads `payment_shipping_from()`, the
lowest price above zero the whole grid holds - zero only when every tier is free, a free first tier beside paid
ones being no free delivery.

What a search engine reads of the same grid is built here too: `OfferSnippetBuilder` gives a satellite bundle's
`Offer` its `shippingDetails` (`shippingDetails($weight, $downloaded, $price)`, the grid's rate to `shop-shipping-country`, zero for an
article priced at or above `shop-shipping-free` the grid does not refuse, with a delivery time when `shop-handling-days` and `shop-transit-days` both hold a range such as `1-3`), its
`hasMerchantReturnPolicy` (`returnPolicy($downloaded)`, from `shop-return-days` and `url-terms-of-sales`, returned by
mail at the buyer's cost as the terms of sales model says) and its
`brand($name)`, falling back on `shop-name`. Each answers an empty array when the settings say nothing, so a graph
never claims what the checkout would not apply.

---

## Verifying a gateway's credentials

A gateway implementing `c975L\PaymentBundle\Contract\VerifiableGatewayInterface` has a single
`verifyCredentials(): ?string` returns null when the configured keys authenticate and the provider's own reason
when they do not. `GatewayHealthCheckProvider` calls it from `c975l:health-check:run` — never from a controller,
it reaches a third party. A gateway that does not implement it stays perfectly valid: its row is reported as
skipped rather than left out. `StripeGateway` implements it by retrieving the account the key belongs to.

---

## What the orders are checked for

`BasketIntegrityHealthCheckProvider` runs six checks weekly, one dashboard row each, under the `basket-integrity`
kind. They have one thing in common: each reads two rows that a shop only ever looks at apart, so nothing else —
no log line, no error page, no screen — ever says a word about them.

| Row | What it reports |
| --- | --- |
| `#charged-not-delivered` | the provider confirmed the payment and the order was never delivered: no stock decremented, no file minted, no confirmation sent |
| `#delivered-unpaid` | the other way round, an order that went out with no payment answering for it (an order with nothing to pay carries no payment row at all and is left out) |
| `#amount-mismatch` | the amount or the currency charged is not the one the order adds up to (`Basket::getPayable()`) |
| `#missing-number` | a delivered order carrying no invoice number, which no invoice can ever be drawn for |
| `#total-mismatch` | an order whose own lines do not add up to the total stored beside them |
| `#unresolvable-items` | a basket still awaiting payment holding an article the catalogue no longer has — the checkout refuses it without telling anybody |

```bash
php bin/console c975l:health-check:run --kind=basket-integrity
```

Each row lists the orders behind its count, one link apiece, on the Health check page. Orders are read twelve
months back — a shape that changed years ago is not a defect — and a payment confirmed within the last hour is
left alone, the webhook and the customer's own return settling the order within seconds of the charge.

Orders placed in test mode are out of all six checks: a shop trying its checkout out writes orders nobody settles,
delivers or invoices, and reporting them would bury the one order that is genuinely wrong.

---

## Inviting a guest buyer to open an account

A shop takes orders from visitors who never opened an account: those baskets carry the address typed at the
checkout and no account at all. Two things bring them together, and neither costs the buyer anything during the
checkout, which nothing is allowed to compete with.

**The invitation**, on the page that follows the payment and in the order confirmation, through the
`account_invitation` slot and the `Basket:AccountInvitation` component. It is shown only when the order belongs to
no account *and* the site offers a one-click sign-in (`oauth_login_providers()`, see ConfigBundle): asking somebody
to invent a password on the way out of a checkout is the friction this exists to avoid, so with no provider
configured nothing is displayed at all. The e-mail variant links back to the order's own page rather than carrying
the sign-in itself - a flow started from a mailbox is fragile, and antispam scanners follow the links they are sent.

Its wording says "create an account to find your orders again", never "this order belongs to no account": the
e-mail is sent when the payment goes through and read whenever, possibly days after its buyer opened one.

**The attachment**, on every login rather than on the sign-up: `BasketAccountLinkSubscriber` listens to
`LoginSuccessEvent` and hands the orders left under that address to the account that just signed in
(`BasketRepository::attachOrphansTo()`). One place rather than one per door, so it works for an account opened
through a provider, one opened at the registration form, and one that predates all of this. Running on every login
costs an indexed update matching nothing once the orders have been claimed, and needs no "already done" flag kept
anywhere.

Only ever for an account whose address has been proved - which is what `isEnabled` says, an account being enabled
by `EmailVerifier` once its owner followed the link sent to that address, or by an OAuth sign-in where the provider
vouched for it. Matching on an unproved address would hand a stranger's orders, delivery address included, to
whoever registered with their e-mail. Paid and shipped orders only: an abandoned basket is not a purchase, and
re-seating one would collide with the basket the visitor is filling right now.

The orders then show up in the customer area with no further code, `CustomerAreaController` already listing them by
account.

## Offering bought files in the customer area

The customer area lists a buyer's paid orders on its own. To let them download again what they bought, implement
`c975L\PaymentBundle\Contract\BasketDownloadProviderInterface` in a service (autoconfigured, no manual tagging):

```php
public function getDownloads(Basket $basket): array
{
    // Called for a basket already checked as paid and as belonging to the user asking
    return [
        ['title' => 'The book (PDF)', 'url' => '/download/a-token', 'size' => 1048576],
    ];
}
```

Return `[]` for a basket holding nothing of your kind. With no provider installed, the downloads section is left
out of the page entirely rather than drawn empty. This bundle never learns what a product is: it hands over the
basket and renders the links that come back.

**Hand over the links your delivery already made, never mint one here.** The page is read again long after the
order, and a link minted on the visit would outlive what the buyer was promised — `expiresAt` is that promise,
and the page tells them that date. So a file is listed for as long as its emailed link works, and drops off the
page once it has expired; a permanent right to download calls for a fresh link the buyer asks for, not for
`getDownloads()` quietly making one.

Only baskets carrying a `user` are listed. Matching on the email address instead would hand someone the orders of
whoever used that address before them, the moment they register an account with it.

---

## Gating a media behind a purchase

**Not the same thing as the section above, however much they look alike.** A bought file is *downloaded* once the
order is delivered, and for as long as its emailed link lives. A gated media is *looked at in the page* because the
visitor paid for it - the paywall of a photo gallery, a video, a chapter. This bundle answers the one question that
needs answering, and nothing else:

```php
// In the bundle that owns the media - a gallery, a book, whatever sells access to itself
if (!$this->basketRepository->hasPaidFor($this->getUser(), 'gallery', $media->getId())) {
    throw $this->createNotFoundException();
}

return $this->privateFileResponseFactory->createInlineResponse($absolutePath);
```

`hasPaidFor(UserInterface|string $buyer, string $kind, int|string $itemId): bool` reads the buyer's paid and
shipped orders - by account for a `UserInterface`, by address for a string, exactly as `findPaidByUser()` and
`findPaidByEmail()` do - and says whether one of them holds that item of that kind. `$kind` is the `getKind()` of
whichever `BasketItemProviderInterface` sells it, `$itemId` the id it was added under. It says the purchase
happened; it says nothing about a delay, and it never expires on its own. An order paid in test mode never counts.

Three things stay outside this bundle, on purpose:

- **The paywall itself belongs to whoever owns the media.** It knows what a photo is, this bundle never will. Serve
  the file from outside `public/` with UiBundle's `PrivateFileResponseFactory::createInlineResponse()`, which sets
  an inline disposition, marks the response private and leaves `BinaryFileResponse` free to answer `Range`
  requests - without those, a video plays from its start and cannot be moved through.
- **Never write the real file path in the HTML**, `src` attributes included: always the controlled route, or the
  gate is one right-click away.
- **The teaser is a rendering matter** - a blurred thumbnail, a first few seconds, and the button putting the media
  in the basket. It belongs to the same bundle as the media.

A page gating a whole gallery asks once per media, so keep the answer for the request rather than calling this in a
loop over a hundred thumbnails.

## MCP tools

The payments bring their tools to the site's MCP endpoint, `/api/mcp`, which c975l/core-bundle serves and opens (see its README, "Opening the site to AI agents"): `Mcp\PaymentMcpProvider`, under the `payment` key of the agent tokens, for an account holding `site-role-admin` as on the back office, the orders' tools joined from `Mcp\PaymentOrderTools`. Every tool, reading or writing, asks `site-role-admin`, but the author statement, read under the bar of its screen. The writing ones go through the services the screens use (`BasketService::itemsShipped()`, `paid()`, `createPaymentLink()`, `GiftCardService::issue()`) and run the entity's constraints before the flush; refunds and captures stay at the payment provider, invoices and labels on the back office. None gives the customer's name, e-mail, address, company, message or the order's tokens, and a gift card's code is masked to its last four characters, given whole once, when the card is issued. Amounts are in cents.

| Tool | Does |
| --- | --- |
| `payment_list` | The latest payments, only those gone through or not when `finished` is given, with amount, provider, date and the number and status of their order |
| `payment_get` | A `payment` with its provider transaction and its order's total, shipping, discount, refund, invoice number and country |
| `payment_discount_list` | The discount codes holding the `search` words, every code without them, with their kind, value, validity, minimum total and uses |
| `payment_order_list` | The latest orders, the archived ones apart, filtered on a `status` (`to_send` for the paid ones with a parcel still to post, `paid`, `shipped`, `refunded` or `archived`), on the days placed `from` and `to` (`YYYY-MM-DD`, the last included) and given `limit` at most (50 by default, 100 at most), with their number, status, totals and what is still to send |
| `payment_order_get` | An order by its `number`, as a payment names it: status, dates, lines with their frozen totals, discount, shipping and what ships, refund, invoice and credit note numbers, its payment's provider and what is still to send |
| `payment_order_ship` | The parcel of a paid order (`number`) marked as sent, its products (`product`) or its counterparts (`crowdfunding`), the customer emailed once, a parcel already sent refused, the order shipped once every parcel has left |
| `payment_order_redeliver` | An order charged and not delivered delivered again, as the screen's button does |
| `payment_link_create` | An order written for something the catalogue does not sell (`label`, `amount` in cents, payer's `email`, `description`) and the address its payer settles it at |
| `payment_discount_save` | A discount code added, given at least its code and value, born in the mode the shop charges in, or only the `fields` given of one changed: code (kept unique, upper case), kind, value, currency, validFrom, validUntil (its last day included), minimumTotal, maxUses, active, numbers whole and the switch true or false |
| `payment_discount_delete` | A discount code deleted when no order used it, switched off otherwise |
| `payment_gift_cards` | The gift cards, their codes masked |
| `payment_gift_card_issue` | A gift card issued outside any order (`amount` in cents, `currency` the shop's and `validUntil` its default validity unless given), its code given once |
| `payment_gift_card_edit` | A gift card switched on or off, or given another last day, included |
| `payment_shipping_zones` | The shipping zones with their countries and rates |
| `payment_shipping_zone_save` | A shipping zone added, given at least its `name`, or only what is given changed: `name`, `countries` (ISO codes), `active`, `rates` (each a `price` in cents and a `maxWeight` in grams, none for any weight) replacing the others, a rate without its price refused |
| `payment_shipping_zone_delete` | A shipping zone deleted with its rates |
| `payment_store_purchases` | The purchases made in the mobile app: store, product, buyer key, environment, delivered, refunded |
| `payment_subscriptions` | The members' subscriptions, without who holds them: offer, monthly or yearly, amount, status, end of the period paid, renewal stopped, test - listed only on a site selling subscriptions |
| `payment_author_statement` | The author statement of a `month` (`YYYY-MM`, the current one by default): one line per work of an author in each real order paid, collected, before VAT and share, then each author's totals - listed only on a site selling works of authors, and the one tool asking `AuthorStatementVoter::READ` rather than `site-role-admin`: the staff read every author, an author their own lines (`Mcp\AuthorStatementTools`) |

## AI agent skills

The package ships six skills of its own, written for the coding agent of the site installing this bundle
rather than for someone modifying it. Point your agent at them:

```text
vendor/c975l/payment-bundle/skills/
```

- `c975l-payment-checkout` — the basket, the checkout and what makes an order real: the two paths that
  confirm a payment, and the rule that nothing is ever delivered on the strength of the url the customer
  came back on
- `c975l-payment-gateway` — adding, configuring or debugging a payment provider: the contract, the Stripe
  implementation, the webhook signature, the four optional interfaces and the test keys
- `c975l-payment-in-app` — selling in a mobile app through Apple and Google: the site's provider, the account
  token the app buys under, verifying and restoring, refunds and writing the store products
- `c975l-payment-items` — plugging a new kind of sellable item in from a satellite bundle: the provider
  contract, the pre/post-payment hooks and the one mistake that loses a customer's data
- `c975l-payment-subscriptions` — selling a subscription: declaring the offers, placing the form, opening what
  they sell through `SubscriptionCheckerInterface`, and what the bundle does with each period paid
- `c975l-payment-authors` — paying the authors of the works a site sells: the provider telling which works a
  line covers and who wrote them, how the amount owed is counted, and who reads the statement

They hold what an agent gets wrong when left to its own habits — that a setting goes in `config/configs.json`
and not in `.env`, that nothing outside `StripeGateway` may import `Stripe\*`, that pre-payment data is handed
over rather than stashed in the session — alongside the routes, the entities, the config slugs and the
contracts, each named as it actually is in the sources. `tests/SkillsTest.php` fails as soon as one of those
names stops matching the code.
