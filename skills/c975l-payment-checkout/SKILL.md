---
name: c975l-payment-checkout
description: "Use this skill when working on the basket or the checkout of a c975L site — adding to and emptying the basket, validating it, sending the customer to the payment provider, confirming the payment, delivering the order, the customer area and the transactional emails. Covers the rule that decides when an order is real, the two paths that confirm a payment, and what must never be trusted. Triggers on: BasketService, Basket entity, #[Lock], double click, BasketStatus, isSettled, SETTLED, isRecorded, RECORDED, Refunded, refundedAt, BasketRefundService, claimRefunded, findOrdersByUser, Payment entity, basket_display, basket_validate, basket_paid, payment_webhook, PaymentWebhookController, applyNotification, confirmReturn, claimPaid, checkout_data, gateway_reference, payment-test-mode, customer_orders, AccountSectionProvider, AccountDataProvider, data export, my account, BasketDownloadProviderInterface, ConfirmOrderMessage, ItemsShippedMessage, BasketCodeService, Discount, GiftCard, GiftCardService, GiftCardDesign, GiftCardController, gift_card_display, gift_card_reveal, gift_card_pdf, gift_card_recipient, GiftCardRecipientMessage, giftCardRecipientEmail, ActivityLogUnnamed, designImage, designText, scratch, basket_code_apply, VatCalculator, payment_vat, payment_vat_rate, lineRate, InvoiceService, InvoiceSequence, invoiceNumber, basket_invoice_pdf, credit note, assignCreditNote, creditNotePdf, creditNoteNumber, basket_credit_note_pdf, shop-credit-note-prefix, KIND_CREDIT_NOTE, restore, creditAmount, RefundedBadge, business invoice, company, vatNumber, findLastBusinessByUser, forgetBusiness, shop-invoice-prefix, shop-invoice-mentions, setInvoiceIssuer, invoiceSeller, invoiceSellerAddress, invoiceSellerEmail, invoiceMentions, site-owner, site-address, site-contact-email, shippingLabels, findAwaitingShipping, payment_gift_cards, basket_shared, basket_shared_pay, basket_shared_paid, payShared, shareToken, recoveryToken, BasketRecoverySubscriber, BasketRetentionService, BasketReminderService, AccountDeletionSubscriber, deleteUnpaidOf, findOpenByUser, UserAnonymizedEvent, account deletion, SET NULL, hard delete, c975l:payment:baskets:retention, c975l:payment:baskets:remind, reminderOptOutAt, basket_reminder_unsubscribe, reminder_unsubscribe, payment-share-validity, withdrawal waiver, asksWithdrawalWaiver, withdrawalWaived, withdrawal_waived, shop-email-bcc, PaymentAlertProvider, BasketIntegrityHealthCheckProvider, basket-integrity, findDeliveredWithoutFinishedPayment, findFinishedWithoutDeliveredBasket, findWithPaymentAmountMismatch, ShippingZone, ShippingRate, ShippingZoneCrudController, ShippingRateType, ShippingRateResolver, ShippingRateResolverInterface, OfferSnippetBuilder, shippingDetails, hasMerchantReturnPolicy, MerchantReturnPolicy, Brand, exceeds, shipsTo, shipping_too_heavy, shipping_unavailable, shippingTooHeavy, ROW_ZONES_EMPTY, ShippingHealthCheckProvider, payment_shipping_from, payment_shipping block, PaymentBlockCacheTagProvider, PaymentBlockCacheInvalidator, PaymentCacheInvalidationListener, shop-shipping-country, shop-shipping-free, payment-shipping, shipping grid, shipping zone, weight tier, catch-all zone, WeighableBasketItemProviderInterface, getWeight, downloadLinks, download_information, Basket:Navbar, basket navbar, TimezoneController, set_timezone, user_timezone, PaymentDemoFixtureProvider, robots, noindex, basket_display_localized, basket_validate_localized, customer_orders_localized, customer_order_localized, LocalizedRouteNegotiator, localized_path, PaymentLinkLocalizer, InternalLinkLocalizerInterface, Matomo, e-commerce tracking, trackEcommerceOrder, payment_matomo_order, MatomoOrderExtension, Basket:MatomoOrder, matomo_enabled, MCP, /api/mcp, agent token, PaymentMcpProvider, McpToolProviderInterface, payment_list, payment_get, payment_discount_list, PaymentOrderTools, payment_order_list, payment_order_get, PaymentMcpAccess, orders to send."
---

# c975L PaymentBundle — the basket and the checkout

> The generic basket and checkout engine: what a visitor puts in a basket, how it is priced and validated, how a payment is confirmed, and when an order becomes real.

**Package:** `c975l/payment-bundle` · **Bundle:** `c975L\PaymentBundle\`

**Key source paths** (relative to the package root):
`src/Service/BasketService.php`, `src/Entity/Basket.php`, `src/Entity/Payment.php`, `src/Controller/BasketController.php`, `src/Controller/PaymentWebhookController.php`, `src/Controller/CustomerAreaController.php`, `src/Repository/BasketRepository.php`, `src/Email/BasketEmailFactory.php`, `src/MessageHandler/`, `src/Service/BasketCodeService.php`, `src/Service/GiftCardService.php`, `src/Service/VatCalculator.php`, `src/Service/BasketRetentionService.php`, `src/Service/BasketReminderService.php`, `src/Management/BasketIntegrityHealthCheckProvider.php`, `src/Entity/Discount.php`, `src/Entity/GiftCard.php`, `src/Contract/GiftCardDesign.php`, `src/Controller/GiftCardController.php`, `templates/components/GiftCard/`, `src/EventSubscriber/BasketRecoverySubscriber.php`, `src/Command/`, `templates/basket/`, `templates/customer/`, `src/Entity/ShippingZone.php`, `src/Entity/ShippingRate.php`, `src/Service/ShippingRateResolver.php`, `src/Service/OfferSnippetBuilder.php`, `src/Management/ShippingHealthCheckProvider.php`, `src/Controller/Management/ShippingZoneCrudController.php`, `src/Twig/ShippingExtension.php`, `src/Service/PaymentBlockCacheTagProvider.php`, `src/Service/PaymentBlockCacheInvalidator.php`, `src/Listener/PaymentCacheInvalidationListener.php`, `src/Contract/WeighableBasketItemProviderInterface.php`, `src/Controller/TimezoneController.php`, `src/Service/PaymentDemoFixtureProvider.php`, `templates/components/Basket/Navbar.html.twig`, `src/Service/PaymentLinkLocalizer.php`, `src/Twig/MatomoOrderExtension.php`, `templates/components/Basket/MatomoOrder.html.twig`, `src/Mcp/PaymentMcpProvider.php`, `src/Mcp/PaymentOrderTools.php`, `src/Mcp/PaymentMcpAccess.php`

**Related skills:** `c975l-payment-gateway` and `c975l-payment-items` in this same bundle; `c975l-config` and `c975l-management` in `c975l/core-bundle`.

## The one rule

**The site delivers on a payment the provider confirms, never on the url the customer returns with.**

`/shop/basket/paid/{number}/{securityToken}` is handed to the customer *before* they pay — they can open it, bookmark it or share it without ever having been charged. `BasketService::paid()` therefore refuses to deliver a basket that has something to pay and no `Payment` recorded as finished. Reaching that page proves nothing.

Delivering means: decrementing stock, issuing downloads, running every provider's `onBasketPaid()` and sending the confirmation email. It happens **once**, whichever path gets there first.

**A basket validated but never paid, with nothing in the logs, is a CSP symptom.** `validate()` answers a redirection
to the provider, and `form-action` is checked on the whole redirection chain of a form navigation: the order is created,
the checkout opened, and the browser blocks the customer on the way to it. `EventSubscriber\CheckoutCspSubscriber`
completes that directive with the active gateway's own hosts, so a site serving a CSP needs nothing in its yaml.

**A basket is validated one request at a time per session.** `validate()` carries `#[Lock]` on its post, keyed on the session id and `blocking`: a second click on "pay" waits for the first, then finds the order `validated` and goes through `reopen()` like any post coming back. Never make it non-blocking: the browser shows the response of the last click, and a 409 there would leave the customer on an error with a checkout open behind it.

## The two confirmation paths

Both end up in the same `paid()`, and each covers the other's blind spot:

| Path | Entry point | Covers |
| --- | --- | --- |
| Webhook | `POST /payment/webhook/{gateway}` → `applyNotification()` | the customer who pays and never comes back — closed tab, mobile, 3-D Secure |
| Return | `/shop/basket/paid/...` → `confirmReturn()` | the site whose webhook endpoint is misconfigured |

The return path re-reads the checkout **from the provider** (`ReturnAwareGatewayInterface::readReturn()`, handed the `Payment::getGatewayReference()` of the basket); it never believes the url. A gateway that does not implement it simply waits on the webhook.

**`BasketRepository::claimPaid()` is what makes this safe.** It moves a basket from `validated` to `paid` in one conditional UPDATE. Both paths confirm the same payment within the same second, both would read `validated`, and both would deliver — double stock decrement, two confirmation emails. Whoever loses the claim does nothing.

**Always deliver through `paid()`, and always claim before delivering.** Never write `$basket->setStatus(BasketStatus::Paid)` and then send an email.

## Basket statuses

`Basket::getStatus()` returns the `Enum\BasketStatus` enum: `New` → `Validated` → `Paid` → `Shipped`, then `Refunded` from either of the last two, stored as `new`, `validated`, `paid`, `shipped`, `refunded`. Only `Paid` and `Shipped` hand anything over — `BasketStatus::SETTLED` holds those two and `isSettled()` asks it (`basket.status.isSettled` in a template), so test against them rather than a string; `BasketRepository::findPaidByUser()` lists those two and nothing else — a basket still `New` or `Validated` is a checkout that never completed (`BasketStatus::OPEN`). `BasketStatus::RECORDED` (and `isRecorded()`) adds `Refunded`: what the books, the archive, the integrity checks, the account linking and the customer area (`findOrdersByUser()`) keep seeing, and what is never a basket to fill again (`isOrder()`).

**A refund is the provider's word, never a click here.** `applyNotification()` hands every `PaymentNotification` whose `event` is not the `PaymentEvent` `Paid` case to `BasketRefundService`, which finds the order through the payment's `transactionId`. A refund reaching `getPayable()`, or a lost chargeback whatever its amount, goes through `BasketRepository::claimRefunded()` — one conditional `UPDATE` from `SETTLED`, so a replayed event changes nothing — then deactivates the gift cards the order bought, credits back the gift card that paid part of it (`BasketCodeService::restore()`, `GiftCardRepository::creditAmount()`; a promotional code's quota is not handed back), and draws the credit note (`InvoiceService::assignCreditNote()`). A partial refund only records `refundedAmount` and `refundedAt` and leaves the order paid; `PaymentAlertProvider` warns for 30 days, linking to the order listing filtered on `refundedAmount` > 0. In a list of orders, `Basket:RefundedBadge` prints the refund under the number; on the order itself, `Basket:Refunded` says it in full. `itemsShipped()` ships a `Paid` order only, so a refunded one never reads as shipped again, and moves it to `Shipped` once every parcel its flags carry has left (`CONTENT_FLAG_PHYSICAL` and `CONTENT_FLAG_CF_SHIPPING`, as `findAwaitingShipping()` reads them), a `product` shipment covering every parcel that is not a counterpart, another bundle's print included. A full refund of a delivered order then calls, last, `onBasketRefunded()` on every provider implementing `RefundableBasketItemProviderInterface` (see `c975l-payment-items`).

A basket **edited after validation goes back to `new`**: `addItem()` and `deleteItem()` reopen it, and the checkout already opened at the provider is called off (`ExpirableGatewayInterface`). A provider's checkout session stays payable for hours and the customer still has it in a tab; without expiring it the site can only refuse the payment afterwards, by which point they are charged and take delivery of nothing.

**A checkout the provider refuses to call off is read back.** The customer paid, came back with the browser's button and the webhook has not arrived: `expireCheckout()` throws, `BasketService` asks `readReturn()` with the reference kept on the payment, and found paid, settles the order through `applyNotification()`. `reopen()` then answers false: `validate()` and `payShared()` send to the order's page and open no second checkout, the edits leave it alone, and `BasketCrudController::deleteEntity()` goes through the same path with `callOffCheckout()`, keeping an order found paid. Read before the status moves, `applyNotification()` refusing a basket already `new`. Both providers go through this with no method of their own.

An order the session still names — paid, customer never came back — is neither added to nor taken from: the visitor starts a new basket.

## The amount is checked

`PaymentNotification` carries what the provider actually charged, and `applyNotification()` drops a notification whose amount does not match what the basket now holds. Do not compare the charge with the `Payment` row instead: both are written at the same moment and always agree.

A notification naming an unknown basket is **logged and dropped**, never raised — a 500 has the provider replay it for days.

## Content flags

`Basket::$contentflags` is a bitmask, contributed per line by each item provider:

`CONTENT_FLAG_DIGITAL` 1 · `CONTENT_FLAG_PHYSICAL` 2 · `CONTENT_FLAG_CF_SHIPPING` 4 · `CONTENT_FLAG_CF_DIGITAL` 8 · `CONTENT_FLAG_SERVICE` 16

It decides whether an order needs shipping, whether it is delivered by its message handler alone, and what the order page shows. Read it off `c975L\PaymentBundle\Entity\Basket` — the class lives here, not in ShopBundle.

## Pricing delivery

**Delivery is read off a grid an admin writes in the back office, and there is no flat rate any more** — `shop-shipping` is gone. A `ShippingZone` groups the countries posted at one tariff and carries its weight tiers (`ShippingRate`), both edited on one screen (`ShippingZoneCrudController`). `ShippingRateResolverInterface::resolve()` charges a parcel at the **first tier it fits in**, that tier's ceiling included; the tier with no ceiling catches everything above the others. The zone naming **no country** is the catch-all (`ShippingZone::isCatchAll()`), where a country named in no other zone falls.

**What a search engine reads of the same grid is built here too.** `OfferSnippetBuilder` gives every `Offer` of the ecosystem (a ShopBundle item, a GalleryBundle print) its `shippingDetails` (`shippingDetails(?int $weight, bool $downloaded, ?int $price)`: the grid's rate for that weight to `shop-shipping-country`, zero when `$price` alone reaches `shop-shipping-free` and `exceeds()` does not refuse the parcel, a `deliveryTime` when `shop-handling-days` and `shop-transit-days` both hold a range, zero for a download, nothing for an unweighed article or a silent grid), its `hasMerchantReturnPolicy` (`returnPolicy(bool $downloaded)`: `shop-return-days` above zero, returned by mail at the buyer's cost as the terms of sales model says, `MerchantReturnNotPermitted` for a download, `url-terms-of-sales` made absolute) and a `brand(?string $name)` falling back on `shop-name`. **Do not rebuild these nodes in a satellite bundle**: a graph and a checkout reading two copies of the rules end up disagreeing.

**Nothing written is nothing charged.** No zone at all, or a zone holding no tier, and `resolve()` answers `null` — which the basket charges as zero. That is deliberate and it is silent, so `ShippingHealthCheckProvider` (kind `payment-shipping`, site-wide, exhaustive, every row linking to `ShippingZoneCrudController`) reports an empty grid (OK rather than a warning when no provider's `shipsParcels()` answers true, see `c975l-payment-items`), a missing or duplicated catch-all zone, and on two separate rows the zones holding no tier (`ROW_ZONES_EMPTY`, posted free) and the zones whose tiers all stop short (`ROW_ZONES`, refused); it throws rather than returning an empty run when no site url is known, an exhaustive provider's empty run deleting its rows. **One silence is refused instead**: when `ShippingRateResolverInterface::exceeds()` says the parcel is heavier than every tier of a zone that has some, `validate()` throws `BasketNotOrderableException` (`error.shipping_too_heavy`) rather than posting it free - whatever `shop-shipping-free` says, the carrier's limit not being lifted by a large basket. `exceeds()` also answers true for a country no zone names on a written grid without a catch-all (`shipsTo()` false), refused with `error.shipping_unavailable` instead. The basket json carries `shippingTooHeavy` beforehand, on the shop's default country until the address is given, and `Basket:Items` shows the warning from it.

`Service\PaymentDemoFixtureProvider` writes a grid to look at rather than one to imagine, for whatever demo dataset the application installs: three zones — the country the shop is in, everything around it, and the catch-all taking the rest — each with its weight tiers. **The third one is not decoration**: a grid shipped without it reports a warning on the very screen a demo shows, and refuses every order to a country the first two miss.

The parcel's weight is summed in `updateTotals()` from the lines whose provider implements `WeighableBasketItemProviderInterface` (see `c975l-payment-items`); a line answering `null` adds nothing. **The packaging is never weighed** — a tier is written for the parcel the carrier puts on the scales.

**The basket page shows an estimate, and the checkout charges the real thing.** The country only exists once the customer gives an address, so the basket is priced on `shop-shipping-country` until then; `validate()` runs `updateTotals()` again once `CoordinatesType` has bound the address, and **refuses the order rather than charging a total no page ever showed** — the fresh shipping and the fresh discount are each compared with what the customer was last shown, the basket is flushed with its true amounts, and a `BasketNotOrderableException` sends them back to the basket that now says them. The promotional code goes through the same gate: `assertCodeStillHolds()` reads the totals of *before* the refresh, so a code falling short only on the fresh ones is caught there.

`CoordinatesType` asks for the country in a list and stores the **ISO 3166-1 alpha-2 code** — a zone naming `FR` recognises nothing in "france". Orders already placed keep whatever free text they carry: they are frozen snapshots, never priced again.

A page stating what delivery starts at reads `payment_shipping_from()` (`Twig\ShippingExtension`), the lowest price above zero the whole grid holds (zero only when every tier is free) — `null` on a grid with no tier, where the block says nothing rather than promising free delivery.

**The `payment_shipping` block is cached, and the grid is what drops it.** UiBundle's own listener only ever invalidates the `Block` that was edited, and knows nothing of what that block reads at render time. `Service\PaymentBlockCacheTagProvider` therefore puts an extra tag on the kind's entry through `BlockCacheTagProviderInterface`, and `Listener\PaymentCacheInvalidationListener` calls `PaymentBlockCacheInvalidator::invalidateShipping()` whenever a `ShippingZone` or a `ShippingRate` is written, or a `Config` row named in its own `CONFIG_SLUGS` — `shop-shipping-free` and `shop-currency`, the only two settings the block reads. The settings are dropped on `postFlush` and not per row: the back office saves the whole group at once.

## Codes: one field, two things

The basket page has **one** code field, and `Service\BasketCodeService` is what tells a promotional `Discount` from a `GiftCard` — the customer holds a code, not a category, and asking them which of the two they have is asking them to know how the shop is built. `resolve()` reads it, `apply()` writes it onto the basket, `claim()` sets it aside and `release()` gives it back. A code typed with spaces or dashes is accepted.

**One code per basket, and no stacking.** A card and a promotion applied together is a rule nobody wrote.

**A code is not guessed for free.** `BasketController::applyCode()` consumes the `payment_code` limiter (declared by `c975LPaymentBundle::prependExtension()`, 10 tries per caller in 15 minutes, `no_limit` under `test`) through UiBundle's `RateLimiterGuard::isAcceptedForIp()` and answers 429 with `error.code_too_many_attempts` past it, before the service reads anything. Never log a code whole: use `Basket::getMaskedDiscountCode()`, a gift card's code being the money on it.

**The JSON basket routes refuse a body not declared JSON.** `BasketService::readPayload()` throws `UnsupportedMediaTypeHttpException` (415) unless `Request::getContentTypeFormat()` is `json`: a cross-site `text/plain` post needs no preflight, so that header is the CSRF defence of `basket_add`, `basket_product_delete` and `basket_code_apply`. A test building a `Request` for them sets `CONTENT_TYPE`.

`Discount` comes in two kinds — `KIND_PERCENTAGE` and `KIND_AMOUNT`; a `GiftCard` is a balance, spent down over as many orders as it takes, and `GiftCardService::issue()` mints one either from a purchase or by hand from the CRUD.

**A code is claimed at `validate()` and given back when the order stops being one.** `BasketCodeService::claim()` takes the amount in a conditional statement, the marker `Basket::$discountClaimed` making it once per basket; `release()` gives it back from `reopen()`, `delete()`, the retention and the back-office, and the nightly pass lets go of a checkout given up on after 24 hours, and of a shared one after `payment-share-validity` days. `paid()` claims again an order holding no claim, and when the code cannot cover it, stops: the order stays `validated` with its payment finished (`Basket::isChargedUndelivered()`), logged as critical, named on the dashboard and delivered again by a button once the shop has settled it. `claim()` asks the database and never the entity, and `release()` only touches an order still open, so the nightly pass and a payment crossing each other neither deliver an order undebited nor credit a paid one; `payShared()` claims before it opens a checkout, a reminder coming back after that pass.

The free-shipping threshold is weighed against **what the basket holds**, not what is paid: a ten-euro code must not cost the customer the shipping they had earned. `shop-shipping-free` left unset is **no threshold at all**, and no longer "free from zero": read as an amount it made the comparison false on every basket, so a shop that had never set one was charging no delivery whatever its grid says.

## A gift card is an object, not a code

`GiftCard:Card` draws one on UiBundle's flip card in the `credit-card` ratio: the visual full-bleed on the recto under the site's logo, a line of text and the amount; the same visual mirrored and faded on the verso, with the code.

**Everything printed on a card is copied onto it at issuance** — `designImage`, `designText`, `scratch`, handed over as a `Contract\GiftCardDesign` by whichever bundle sold it (`ShopBundle`'s `ProductBasketItemProvider` reads it off the basket, never off the catalogue). A design withdrawn from sale must not blank a card somebody still holds. This bundle knows nothing of where a visual came from.

**`GiftCard::$shareToken` is the address, never the code.** A card is bought for somebody else, who has no account: `gift_card_display` (`/gift-card/{shareToken}`) is their page, `noindex` / `no-referrer` / `no-store`, and the confirmation email prints that url beside the code. 128 bits against the basket's own 64: that link opens an afternoon, this one opens money that stands for a year.

**With the panel on, the code is not in the markup.** `gift_card_reveal` serves it once the panel is rubbed off (`assets/js/gift-card.js`), because a link pasted into a chat is fetched by a robot that reads the markup and runs no script. A card switched off is refused that request and still shows its visual and its balance. Panel off, the code is printed as it stands — robots included, which is what the back-office help text says.

**`gift_card_pdf` is the same card as a file**, its two faces drawn on an A4 to cut out at the ID-1 size (`templates/gift_card/pdf.html.twig`, `PdfGeneratorInterface`). A file holds no panel to rub off, so the code is printed on it — and it is refused on a card switched off, exactly like `gift_card_reveal`.

**The card can be sent to its recipient directly.** On a basket carrying a card, the checkout asks for an optional
`Basket::$giftCardRecipientEmail` and `$giftCardRecipientMessage`. Filled in, a `gift_card_recipient` e-mail goes
out beside the buyer's confirmation, through `GiftCardRecipientMessage` and its own handler — dispatched apart so a
bounced recipient address never costs the buyer their own confirmation, and re-read there rather than trusted from
the dispatch. It carries the amount, the buyer's word and the card's address, and **no code**: that message travels
through a mailbox that is not the buyer's, which is the panel's reasoning one step earlier. Left blank, nothing
changes — the buyer forwards the links from their own confirmation. Slots `gift_cards_shared` and
`gift_card_message`; run `c975l:ui:email-templates:ensure` or that e-mail has no body.

## VAT

`Service\VatCalculator::breakdown()` reads the tax back from the rates the lines were added with. A line's `totalVat` is the tax **held in its price**, never a rate multiplied by a quantity — the two disagree as soon as a price is rounded or a discount applied. `payment_vat(basket)` renders the breakdown and `payment_vat_rate(itemData, kind)` the rate of **one** line — `VatCalculator::lineRate()`, which answers `null` on a line taxed at no rate, printed as a blank cell and never as `0 %`. `payment_gift_cards(basket)` lists the cards an order bought.

## Invoices and address labels

**A paid order is numbered, once.** `Service\InvoiceService::assign()` is called from `paid()` — the one path
`claimPaid()` has already made exactly-once — so the sequence follows settled orders and holds **no gap**. Format
`{prefix}{year}-{0000}`, prefix from `shop-invoice-prefix`. The counter is `payment_invoice_sequence`, one row per
year, **bumped by the database** (a DQL UPDATE, then a read inside the same transaction) rather than read,
incremented in PHP and written back — that read-modify-write is exactly how two orders settled in the same second
get the same number. Nothing there touches the unit of work, so drawing a number flushes nothing else.

**Who issued it is frozen with the number.** `assign()` copies the seller block (`site-owner`, `site-address`,
`site-contact-email`) and `shop-invoice-mentions` onto the order through `Basket::setInvoiceIssuer()` — the four
`invoice_seller*` / `invoice_mentions` columns — and `pdf()` reads them back from there, never from the
configuration: a shop renamed, moved or crossing the VAT threshold would otherwise reissue its old invoices under
whoever it has become since. Null falls back on the live config, for the orders billed before the freeze and for a
shop that has not said who it is yet (a blank config value freezes `null`, not `''`). Do not print the seller with
`legal_var()` anywhere on the invoice, and do not write those columns outside `assign()`.

The PDF is drawn on demand and stored nowhere — the order is the record. `shop-invoice-mentions` prints at its
foot: registration numbers, VAT number, or the exemption. Served by `basket_invoice_pdf`
(`/shop/basket/invoice/{number}/{securityToken}`), by an **Invoice** back-office action, and by
`Email\InvoiceAttachmentProvider` under the kind `payment:invoice` — that last one only on the templates it is
ticked on (see Emails).

**A cancelled order gets a credit note.** `InvoiceService::assignCreditNote()` — called once by `BasketRefundService` on a full refund or a lost chargeback, never for an order with no invoice — numbers it in a series of its own (`InvoiceSequence::KIND_CREDIT_NOTE`, prefix from `shop-credit-note-prefix`, `AV` by default) onto `Basket::$creditNoteNumber` and `$creditNoteDate`. `creditNotePdf()` draws the same `invoice/pdf.html.twig` with `credit_note` true: the same frozen seller, the invoice it cancels. Served by `basket_credit_note_pdf` (`/shop/basket/credit-note/{number}/{securityToken}`) and a **Credit note** back-office action. Do not draw credit notes from the invoices' counter: it would leave a gap in their series.

**Business details, not e-invoicing.** `Basket::$company` and `$vatNumber` (stored upper-cased, spaces and dots
dropped) are asked by `CoordinatesType`, which requires the full address once a company is given
(`validateCompany()`) and, on `SUBMIT`, drops the VAT number — and the address of an order posting nothing (`FLAG_NEEDS_SHIPPING` unset) — when the company is
emptied (`forgetBusiness()`). `BasketService::create()` prefills them from `BasketRepository::findLastBusinessByUser()`.
A Factur-X e-invoice — PDF/A-3 with its XML inside, through an approved platform — is still not what this is.

**Address labels**: a global action on the orders index, `BasketRepository::findAwaitingShipping()`, ten to an A4
at 105 × 57 mm. The sheet is a **table**, and a cell is 45 mm of content plus its padding rather than 57 mm with
the padding inside: floats and `box-sizing` are where dompdf and WeasyPrint disagree, and either mistake prints
every label off the paper. `ShippingLabelsSheetTest` guards the arithmetic. Address labels, not carrier labels —
a tracking barcode comes from the carrier's own API.

## Paying for somebody else

`validate()` with `$forSharing` numbers the order and freezes it *without* opening a checkout, answering a link to hand to whoever is going to settle it. Three routes carry it, and the token tells them apart:

| Route | Token | Shows |
| --- | --- | --- |
| `basket_shared` | `securityToken` | the customer's own page — everything, plus the link to hand over |
| `basket_shared_pay` | `shareToken` | the payer's page — what is bought, and **nothing of who it is for** |
| `basket_shared_paid` | `shareToken` | where the payer lands, which is never the customer's order page |
| `basket_short_pay` | `shareToken` | `/pay/{shareToken}` — a **302** to `basket_shared_pay`, and what both `basket_shared` and `createPaymentLink()` hand out |

**The checkout asks for no GDPR consent.** What it processes, the contract needs; `CoordinatesType` carries the
terms-of-use and terms-of-sales boxes alone, and `Basket:Validation` prints `text.gdpr_information` from the
**`ui`** catalog — core-bundle's, not `site`'s: this bundle depends on core-bundle and on nothing else — linking
to the page `url-privacy-policy` names and skipped while that setting is empty. `payment-share-validity` (days,
7) is what the checkout says a shared order is held for, and how long its code stays set aside: past it
`BasketRetentionService::releaseStaleClaims()` gives the code back, the link still answering and `payShared()`
claiming it again if it can, until the order goes at thirty days.

**Digital content or a service asks for the waiver of the right of withdrawal.** `Basket::asksWithdrawalWaiver()`
(`CONTENT_FLAG_DIGITAL` or `CONTENT_FLAG_SERVICE`, never `CONTENT_FLAG_CF_DIGITAL`, supplied after the campaign)
adds a third box to `CoordinatesType`; all three carry `IsTrue`, the HTML attribute alone letting a forged POST
through. `validate()` dates it on `withdrawalWaived`, unless the order is shared: then `basket_shared_pay` asks the
payer, `sharedPay()` refuses a POST without it, and `payShared()` dates it. `sharedPay()` is locked per order on its
POST, as `validate()` is per session: two payers at once never leave two checkouts payable. The `withdrawal_waived` slot of
`confirm_order` confirms it on a durable medium.

**`shareToken` is deliberately not `securityToken`.** Sharing the latter would hand the payer the delivery page — the recipient's name and address, which is the one thing a gift must not disclose. `GiftCard` carries a `shareToken` of its own, named the same thing for the same reason and belonging to another entity: do not confuse the two.

An order already settled, or taken back to a basket by its customer, says so and offers nothing to pay rather than opening a second checkout.

## An order written by a page of the site

`BasketServiceInterface::createOrder($kind, $item, $email, $user = null, $returnUrl = null)` writes a frozen order of one line for the provider of that kind, the visitor's own basket left alone, and answers the address to redirect them to. `createPaymentLink()` is the same with the shop's own kind and nobody's account. With a `$returnUrl` (absolute), the payer comes back there, paid or not (`Basket::getReturnUrl()`). The line is what `toBasketData()` answers and is delivered by `onBasketPaid()`: bound the amount in the provider, and keep `findItem()` null and `validateAddition()` refusing when the front must not add it. No delivery is charged nor any address asked, so nothing to ship goes this way.

## Payment links

`BasketService::createPaymentLink($label, $amount, $email, $description = null)` writes the same frozen order for something the catalogue does not sell — a deposit, a repair, an invoice — and answers the short address to send (see below). Written from **Payment link** on the orders index (`BasketCrudController::paymentLink()`), and from nowhere else on the front.

- The line is built by `Provider\PaymentLinkItemProvider`, this bundle's own `BasketItemProviderInterface`. Its `toBasketData()` is the one place the shape is written — **never hand-build that array**.
- `findItem()` answers null and `validateAddition()` refuses: the front must never be able to post itself a line worth what it chooses.
- The amount is typed **VAT included**, like every basket amount; `payment-link-vat-rate` is the rate it is taken out of.
- The line carries `CONTENT_FLAG_SERVICE`, so a settled link never joins the orders left to ship.
- **The e-mail is required.** `sendEmails()` dispatches no confirmation for an order naming nobody, and `EmailService` would otherwise fall back on the site's own address.
- The address it answers is `basket_short_pay` (`/pay/{shareToken}`), the one route of the bundle whose token is read **whatever its case** — lower-cased before the query, never left to the collation. A **302** to `basket_shared_pay` — a text message has 160 characters and the long address spends half of them. The share token is unique on its own; the number beside it guards nothing. **Do not render the payer's page there**: "already settled", "no longer available" and the `noindex` headers stay written once.
- The order is deleted after `ABANDONED_DAYS` like any unpaid one, and no reminder is ever sent for it — `findToRemind()` leaves the `CONTENT_FLAG_SERVICE` lines out, a shopkeeper who wrote the order chasing their own client themselves.

## The basket on every page

`<twig:c975LPayment:Basket:Navbar/>`, placed **once** by UiBundle's layout (an `include` with `ignore_missing`, so no site and no satellite bundle places it), is the bar shown at the bottom of the page as soon as the basket holds something — the count and the total kept up to date by `basket.js`, which asks `basket_json` once however many blocks show the basket. It **mounts the `basket` controller itself**, the layout placing it outside every element a shop or a campaign carries one on, so its count and its total — Stimulus targets both — belong to an instance wherever it sits. It is hidden while the basket is empty, so it costs nothing on a page nobody buys from. It lives in this bundle and not in a satellite one because every bundle filling the basket needs it.

`basket.js` also posts the browser's own timezone to `set_timezone` (`TimezoneController`), held in the session as `user_timezone` so the dates this bundle prints — an order registered, items shipped, a download — read in the hour of whoever is reading them. It is posted **once for the browsing session**, `sessionStorage` holding what was sent: the bar connects this controller on every page, and the post opens a session — so a cookie — for whoever is reading, buyer or not. **Only a known identifier is kept**: a session holding anything else would break every page that prints an hour, and only emptying it would get out.

Its calls go through `url()` in `assets/js/handlers.js`, which reads the folder the site is served from off the script's own address. A redirected answer to a write sends the visitor there (a site asking to sign in first); a redirected read of `basket_json` shows no basket and says nothing, the read running on every page, the sign-in page included.

## Measuring a paid order

`<twig:c975LPayment:Basket:MatomoOrder basket="{{ basket }}"/>` hands a confirmed order to Matomo's `_paq` queue (`assets/js/matomo-order.js`, the lazy `matomoOrder` controller): one `addEcommerceItem` per line, then `trackEcommerceOrder`. The figures come from `payment_matomo_order(basket)` (`Twig\MatomoOrderExtension`), in units rather than cents, the order number as its id, each line's kind as its category. It is placed by `basket/display` and `basket/shared_paid` on a **confirmed** order only, and draws nothing unless UiBundle's `matomo_enabled()` says the site measures its audience. Matomo counts an order number once, so a reload records nothing twice. **A satellite bundle adds nothing**: every basket line is already in it.

## The language being read

The basket, its validation and the two account pages answer a bare url and a localised twin — `basket_display_localized`, `basket_validate_localized`, `customer_orders_localized` and `customer_order_localized`, at `/{_locale}/...` — in **every** language the site declares: a basket and an order hold the visitor's own choices, and what is read around them is this bundle's catalogues. Each action runs ConfigBundle's `LocalizedRouteNegotiator` (`redirectToAskedLanguage()`, then `vary()`), and the three ways back to the basket out of `validate()` name the twin when the request carries a `_locale`.

**The token urls and the invoice have no twin.** A payment link, a shared order or an unsubscribe link is read in the language the order was placed in (`Basket::$locale`), and the invoice in the issuing company's.

The member's own page (ConfigBundle's `/account`) shows the three latest orders through `Management\AccountSectionProvider` (position 10, `findPaidByUser($user, 3)`, `customer/_account_section.html.twig`), linking to `customer_orders` for the rest.

Templates link these screens with `localized_path()`. A link stored in content goes through `Service\PaymentLinkLocalizer` (UiBundle's `InternalLinkLocalizerInterface`), which rewrites `/shop/basket/display`, `/shop/basket/validate` and `/account/orders` alone — a query string or an anchor travelling along, a further segment being another screen and left as it is.

## A basket that outlives its session

`EventSubscriber\BasketRecoverySubscriber` writes a `basket_recovery` cookie carrying `Basket::$recoveryToken`, so a visitor who loses their session is handed their basket back; a logged-in user is matched on their last open basket too. The cookie lives as long as `BasketRetentionService::UNVALIDATED_DAYS`, the purge and the cookie sharing one window.

`Basket::toArray()` carries **none** of the three tokens, and `BasketCrudController` exports none of them — the same way a hashed password is never exported. A dump carrying them hands over every customer's order page and every open basket.

## Retention and reminders

Two commands, scheduled by `Scheduler\PaymentMaintenanceTaskProvider` rather than listed by every site in its own `MaintenanceSchedule`:

| Command | Does |
| --- | --- |
| `c975l:payment:baskets:retention` | deletes unvalidated (14 d) and abandoned (30 d) baskets, archives delivered orders (2 y), drops what is past retention (10 y) |
| `c975l:payment:baskets:remind` | reminds a customer who validated and never paid, on the first and the seventh day |

The windows are constants on `BasketRetentionService` and `BasketReminderService` — read them, never re-type the number.
An anonymized account (`UserAnonymizedEvent`) loses its never-validated baskets at once through
`AccountDeletionSubscriber` → `BasketRetentionService::deleteUnpaidOf()`; a validated one waits its thirty days,
a payment possibly still on its way, and its paid orders stay, nominative. ConfigBundle dispatches the same event
right before a hard delete (its `UserCrudController` DELETE action, `TutorialAccount::close()`): `Basket::$user` and
`Payment::$user` are `onDelete: 'SET NULL'`, so the paid orders outlive the row, detached from it.

**A reminder asks for no consent and carries a way out.** It is the follow-up of an order the customer placed
themselves and left unpaid, not prospection: it goes out unasked, and every one carries the
`reminder_unsubscribe` slot linking to `basket_reminder_unsubscribe` — a GET only asks (link scanners follow every link), a POST to the same url stamps
`Basket::$reminderOptOutAt`, the share token being the proof. `findToRemind()` reads that opposition itself, and leaves the payment links
(`CONTENT_FLAG_SERVICE`) out. Both links of the e-mail are built on the same share token, minted on the spot when
the order has none. **Do not add a consent box to the checkout for this**, and do not read the opposition from a
caller.

## Test mode

`payment-test-mode` is switched from the dashboard tile, never edited by hand. While on: the provider's test keys are used, the order number carries a `TEST-` prefix, the basket pages carry `Basket:TestMode`, and the payment CRUD stops linking to the provider's live dashboard. The prefix follows the setting, **not** the word "test" in the secret key.

## Emails

The four transactional emails (`confirm_order`, `download_information`, `items_shipped`, `counterparts_shipped`) go through UiBundle's `EmailService` with `wrapLayout: true` — their bodies carry no `extends`, the branded layout coming from `EmailLayoutRegistry`. `Email\BasketEmailFactory` builds the shared `EmailSendRequest`, its envelope read from the six `shop-email-*` keys, a blank one falling back on the site-wide `email-*` address — blank meaning trimmed, a key holding a space alone being one an `Address` would throw on.

**The `download_information` email carries its links ready-made.** Whichever bundle sends it passes `downloadLinks` as `['title' => ..., 'url' => ..., 'size' => ...]` per file — the address built by the bundle owning the download route, as `BasketDownloadProviderInterface` already did for the order page. `Basket:DownloadLinks` lays out what it is handed and resolves nothing.

**`shop-email-bcc` is the shop's only record of what went out**, and left empty it is silent — the email simply leaves without its blind copy. `Management\PaymentAlertProvider` therefore warns on the dashboard while it is empty, linking to the **payment** group of the config listing - the six `shop-email-*` keys sit there, being the shop's own senders and not the site's, which is what the `email` group holds.

**An order email carries exactly the documents ticked on its template**, and nothing when none is ticked. Which template carries which — `payment:invoice`, and UiBundle's `legal:*` terms of sale — is ticked template by template in the email builder; `BasketEmailFactory` hands the renderer's `attachmentsFor()` answer straight to the request. There is no shop-wide switch on top: do not add one, nor filter the documents anywhere else - an attachment provider answers what it is asked for, and the template is the decision.

The handlers **throw** when a send fails, so Messenger retries rather than dropping the email silently.

**The shop is told of each sale by its own message**, `Email\ShopNotifierInterface` (`orderPaid()`, `subscriptionTaken()`, `storePurchase()`): plain text to the site's `email-to`, while `shop-sale-notification` is on (the default). It logs a failure and never throws, unlike the customer's emails. Do not write another notice in the site, nor use `shop-email-bcc` for it: that one archives what the customer received.

## Customer area

`/account/orders` lists a logged-in buyer's paid orders, `/account/orders/{number}` shows one with its tracking, its lines and its downloads. **Only baskets carrying a `user` are listed** — matching on the email address would hand someone the orders of whoever used that address before them. An order that is not the asking user's own answers **404, not 403**: order numbers run in sequence.

Downloads come from `BasketDownloadProviderInterface`; with nothing implementing it the section is left out rather than drawn empty.

The same `Basket:Downloads` component is rendered on the paid page, gated on the basket being paid, so a buyer whose email is late or filtered still takes their files — the emailed link is never the only way to them.

**Every page this bundle serves a visitor answers `noindex`**, set as `{% set robots = ... %}` in the template and read by the layout: the basket and the unsubscribe page keep `follow` so their links back to the products still pass on, the token-reached and account pages take `nofollow`. Each is one visitor's own, and an indexed copy is either an empty cart standing for a page of the shop or an order handed to whoever searched for it.

## What is checked weekly

`BasketIntegrityHealthCheckProvider` (kind `basket-integrity`) runs six checks, one dashboard row each. They all
share the same shape: two rows a shop only ever reads apart, put side by side. Nothing else — no log line, no
error page, no email — ever reports any of them.

| Row | Reads |
| --- | --- |
| `#charged-not-delivered` | a finished `Payment` whose `Basket` never reached `paid`/`shipped` — the customer was charged and nothing followed |
| `#delivered-unpaid` | a delivered order with no finished payment, orders with `getPayable() === 0` excluded (they carry no payment row at all) |
| `#amount-mismatch` | `Payment::getAmount()` against `Basket::getPayable()`, the currency compared whatever its case |
| `#missing-number` | a delivered order without its invoice number |
| `#total-mismatch` | the sum of `Basket::$items` lines against `$total`/`$quantity`, an order whose lines carry no `total` key skipped rather than reported |
| `#unresolvable-items` | a payable basket whose lines no longer resolve through `BasketItemProviderRegistry` — `has()` before `get()`, a kind whose bundle is gone being one of the answers |

Rules that keep it read rather than switched off: twelve months back only, an hour's grace on a confirmed payment
(the webhook and the customer's return settle the order within seconds), `Basket::$testMode` orders left out of
all six by the queries themselves, and each check guarded on its own — `HealthCheckRunner` drops **every** row of
a provider that throws, and no rows at all reads as "nothing to report".

---

## Do not

- **Do not deliver anything from the return url** without a payment recorded as finished.
- **Do not deliver without `claimPaid()`** — the webhook and the return race.
- **Do not raise on a notification naming an unknown basket.** Log it and drop it.
- **Do not trust the amount the basket holds** as proof of what was charged.
- **Do not leave a validated basket editable** without expiring its checkout.
- **Do not read the session in anything reachable from the webhook** — it carries none.
- **Do not `fetch` a bare route path from this bundle's scripts**: go through `url()` in `handlers.js`, or a site served from a folder calls the one around it.
- **Do not answer 403** for another user's order; 404 is the answer.
- **Do not read `payment-test-mode` from the secret key's contents.**
- **Do not send a basket email outside `BasketEmailFactory`**, nor swallow a send failure.
- **Do not stack a discount and a gift card** on one basket, nor spend a code before the payment is confirmed.
- **Do not compute VAT as a rate times a quantity** — read it back off the line.
- **Do not hand the `securityToken` to whoever is asked to pay**; `shareToken` is the payer's, and shows nothing of the address.
- **Do not add a `payment_link` line from anywhere but `createPaymentLink()`**, any other kind going through `createOrder()`, nor build its basket entry by hand instead of through the provider.
- **Do not export, serialize or log the three tokens.**
- **Do not take `#[ActivityLogUnnamed]` off `GiftCard`**: its `__toString()` is its code, which the activity log would then keep.
- **Do not add a page to this bundle without its `robots`** — every page it serves a visitor is one visitor's own, and none belongs in an index.
- **Do not weigh the free-shipping threshold against what is paid** rather than what the basket holds, and do not read an unset `shop-shipping-free` as a threshold of zero.
- **Do not price delivery anywhere but off the grid** — there is no flat-rate setting left to read.
- **Do not make the delivery block read a new setting** without adding its slug to `PaymentCacheInvalidationListener` — the block is cached, and an unlisted slug leaves a stale price on the page.
- **Do not treat the basket page's shipping as final**: the country arrives with the address, and `validate()` counts it again.
- **Do not post the timezone on every page** — the bar connects the controller everywhere, and `set_timezone` opens a session for every anonymous visitor it answers.
- **Do not place `Basket:Navbar` in a site layout, a page or a block** — UiBundle's layout already does, and a second bar is never filled.
- **Do not take the `data-controller="basket"` off `Basket:Navbar`** in the name of the one a shop page already carries — the bar sits in the layout, outside it, and its counters then belong to no instance.
- **Do not charge a total the customer was never shown** — a delivery or a code that moves on that last pass refuses the order.
- **Do not test the content flags for the withdrawal waiver anywhere but `Basket::asksWithdrawalWaiver()`** — the form, the payer's page and the dating read the same rule.
- **Do not link the basket, its validation or the order pages with `path()`** in a template — `localized_path()` keeps the visitor in the language they are reading.
- **Do not give a token url or the invoice a localised twin** — they are read in the order's language, not the reader's.
- **Do not push `trackEcommerceOrder` from anywhere but `Basket:MatomoOrder`**, nor place it on an order not yet confirmed — a validated basket is not a sale.

## An agent reading the payments

`Mcp\PaymentMcpProvider` (key `payment`, `McpToolProviderInterface` of c975l/core-bundle) gives the site's `/api/mcp` its tools behind `site-role-admin`, checked by `PaymentMcpAccess`: `payment_list` and `payment_get` read the payments with the number, status and figures of their order, `payment_discount_list` the discount codes with their uses, and `Mcp\PaymentOrderTools`, yielded by the provider, the orders - `payment_order_list` filtered on a status (`to_send` reads the paid orders as `findAwaitingShipping()` does, each flag with its own date), on the days placed and on a limit, the archive apart as on the back office, `payment_order_get` one order by its number with its lines. `Mcp\PaymentOrderActions` marks a parcel as sent, delivers again and writes a payment link through `BasketService`, and `Mcp\PaymentAdminTools` writes the discount codes (born in `PaymentTestModeInterface`'s mode, the code kept unique by hand, the table carrying no `UniqueEntity`), issues and switches off gift cards and keeps the shipping zones, all behind `site-role-admin`; a last day is valid through its last second (`PaymentMcpAccess::lastDay()`), a number typed with decimals is refused rather than rounded, a rate without its price refused rather than posted free, and a parcel already sent refused so the customer is emailed once. No tool refunds or captures, and none gives the customer's name, e-mail, address, company, message, the order's tokens or its checkout data; a line is read key by key, never spread, and a gift card's code goes out masked (`PaymentOrderTools::code()`): keep it that way when adding one.
