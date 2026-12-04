<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Registry;

use c975L\PaymentBundle\Contract\AuthorStatementProviderInterface;
use c975L\PaymentBundle\Registry\AuthorStatementProviderRegistry;
use PHPUnit\Framework\TestCase;

class AuthorStatementProviderRegistryTest extends TestCase
{
    // The providers are found by the kind of line they answer for, a kind of none answering null
    public function testProvidersByKind(): void
    {
        $registry = new AuthorStatementProviderRegistry([$this->provider('item', null)]);

        $this->assertFalse($registry->isEmpty());
        $this->assertSame('item', $registry->get('item')?->getKind());
        $this->assertNull($registry->get('other'));
        $this->assertTrue(new AuthorStatementProviderRegistry([])->isEmpty());
    }

    // The signed-in author is the first a provider knows, none when no provider knows them
    public function testTheCurrentAuthor(): void
    {
        $this->assertSame('author-1', new AuthorStatementProviderRegistry([$this->provider('item', ''), $this->provider('catalog', 'author-1')])->currentAuthor());
        $this->assertNull(new AuthorStatementProviderRegistry([$this->provider('item', null)])->currentAuthor());
    }

    private function provider(string $kind, ?string $currentAuthor): AuthorStatementProviderInterface
    {
        $provider = $this->createStub(AuthorStatementProviderInterface::class);
        $provider->method('getKind')->willReturn($kind);
        $provider->method('getCurrentAuthor')->willReturn($currentAuthor);

        return $provider;
    }
}
