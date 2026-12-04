<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Registry;

use c975L\PaymentBundle\Contract\AuthorStatementProviderInterface;

// Every provider of authors installed, by the kind of basket line it answers for - empty on a site selling no work of an author, which keeps the statement out of its menu, guided projects and agent tools
class AuthorStatementProviderRegistry
{
    /** @var array<string, AuthorStatementProviderInterface>|null */
    private ?array $byKind = null;

    /** @param iterable<AuthorStatementProviderInterface> $providers */
    public function __construct(private readonly iterable $providers)
    {
    }

    // The providers by kind, read on first use
    /** @return array<string, AuthorStatementProviderInterface> */
    public function all(): array
    {
        if (null === $this->byKind) {
            $this->byKind = [];
            foreach ($this->providers as $provider) {
                $this->byKind[$provider->getKind()] = $provider;
            }
        }

        return $this->byKind;
    }

    // The provider of a kind of basket line, null for a kind owing no author anything
    public function get(string $kind): ?AuthorStatementProviderInterface
    {
        return $this->all()[$kind] ?? null;
    }

    // Whether anything installed sells works of authors
    public function isEmpty(): bool
    {
        return [] === $this->all();
    }

    // The author the signed-in account writes as for the first provider knowing them, null for anyone else
    public function currentAuthor(): ?string
    {
        foreach ($this->all() as $provider) {
            $author = $provider->getCurrentAuthor();
            if (null !== $author && '' !== $author) {
                return $author;
            }
        }

        return null;
    }
}
