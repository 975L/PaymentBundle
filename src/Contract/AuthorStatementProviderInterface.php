<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// Implemented by sellers of authored works to tell which works a line covers and their authors, for AuthorStatement shares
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
