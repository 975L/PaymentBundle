<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// Implemented by an application or a bundle selling works written by authors (courses, books...): it says which works a basket line of its kind covers and who wrote each, so the author statement (Service\AuthorStatement) pays each author their share of what was collected. Collected by AuthorStatementProviderRegistry; a site implementing none sees nothing of the statement
interface AuthorStatementProviderInterface
{
    // The kind of the basket lines this provider answers for, the one its BasketItemProviderInterface sells
    public function getKind(): string;

    // The works a line of that kind covers: its own code for a single work, each work of a pack for a pack, split evenly between them; none for a line owing nothing
    /** @return list<string> */
    public function getWorks(string $code): array;

    // The author of a work, an id unique across the site, null for a work of the house, which owes nothing
    public function getAuthor(string $work): ?string;

    // The author the signed-in account writes as, null for anyone else
    public function getCurrentAuthor(): ?string;
}
