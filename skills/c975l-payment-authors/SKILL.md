---
name: c975l-payment-authors
description: "Use this skill when a site sells works written by authors (courses by trainers, books by contributors) and pays each author a share of what their works brought in — declaring which works a basket line covers and who wrote them, reading the author statement, its screen, its MCP tool and who may read it. Triggers on: author statement, relevé des auteurs, royalties, droits d'auteur, author share, payment-author-share, AuthorStatementProviderInterface, AuthorStatementProviderRegistry, AuthorStatement, AuthorStatementVoter, PAYMENT_AUTHOR_STATEMENT, AuthorStatementController, payment_author_statement, pack split between authors."
---

# c975L PaymentBundle — paying the authors

> The site says which works a basket line covers and who wrote each; the bundle counts, month by month, what was really collected for them and each author's share.

**Package:** `c975l/payment-bundle` · **Bundle:** `c975L\PaymentBundle\`

**Key source paths** (relative to the package root):
`src/Contract/AuthorStatementProviderInterface.php`, `src/Registry/AuthorStatementProviderRegistry.php`, `src/Service/AuthorStatement.php`, `src/Security/AuthorStatementVoter.php`, `src/Controller/Management/AuthorStatementController.php`, `src/Mcp/AuthorStatementTools.php`, `templates/management/author_statement.html.twig`

**Related skills:** `c975l-payment-items` (the basket line the works are sold through) in this same bundle.

## The site's side

One `AuthorStatementProviderInterface` per kind of basket line, autoconfigured (no tag, no YAML):

| Method | Answers |
| --- | --- |
| `getKind()` | the kind its `BasketItemProviderInterface` sells |
| `getWorks($code)` | the works a line covers: `[$code]` for a single work, each work of a pack for a pack (split evenly), `[]` for a line owing nothing |
| `getAuthor($work)` | the author's id, unique across the site, `null` for a work of the house |
| `getCurrentAuthor()` | the author the signed-in account writes as, `null` for anyone else |

A site implementing none sees nothing of the statement: no link, no guided project, no MCP tool, the screen refused.

## How the amount is counted

- Real orders delivered in the month only, by the day of their invoice (`BasketRepository::findInvoicedBetween()`): paid, shipped or refunded, one a gift card covered in full included, never a test one.
- A line's frozen total, lowered by its part of a promotional code (a gift card used to pay lowers nothing, a gift card bought in the order is never lowered), refunds taken off in proportion of what the provider charged, nothing kept once the order is refunded in full, the shipping never counted as a work. A refund coming later lowers the month of the order's invoice, never the month it came in: a month already paid to its author is evened out by hand.
- Before VAT at the line's own rate (`VatCalculator::included()`), then `payment-author-share` percent of it (50 by default, kept between 0 and 100).

## Who reads it

`AuthorStatementVoter::READ` (`PAYMENT_AUTHOR_STATEMENT`) is the one bar of the screen, its menu link, its guided project and the `payment_author_statement` tool: editors, admins and the super admin read every author, an account `getCurrentAuthor()` names reads its own lines, anyone else is refused. `AuthorStatementVoter::reader()` says which author an account reads, `null` for the staff.

## What an agent gets wrong

- **Counting the current price.** The statement reads the frozen line of the order, never the catalogue.
- **Paying on test orders.** They are left out by the query; never count them by hand.
- **Naming the house as an author.** A work without an author returns `null`, which keeps it out of the statement rather than paying anybody.
- **Writing an `overrideTemplate` or a screen of its own.** The screen is the bundle's; a site wanting the authors to reach it from one of its own screens links to the route `management_payment_author_statement`.
