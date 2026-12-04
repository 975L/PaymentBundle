<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Security;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Contract\AuthorStatementProviderInterface;
use c975L\PaymentBundle\Registry\AuthorStatementProviderRegistry;
use c975L\PaymentBundle\Security\AuthorStatementVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

// Who reads the author statement: the staff every author, an author their own lines, nobody on a site selling no work of an author
class AuthorStatementVoterTest extends TestCase
{
    // An editor, an admin or the super admin reads every author
    public function testTheStaffReadEveryAuthor(): void
    {
        foreach (['ROLE_EDITOR', 'ROLE_ADMIN', 'ROLE_SUPER_ADMIN'] as $role) {
            $voter = $this->voter([$role], 'author-1');

            $this->assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote(new NullToken(), null, [AuthorStatementVoter::READ]));
            $this->assertNull($voter->reader());
        }
    }

    // An author reads their own lines, anyone else is refused
    public function testAnAuthorReadsTheirOwnLines(): void
    {
        $author = $this->voter([], 'author-1');

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $author->vote(new NullToken(), null, [AuthorStatementVoter::READ]));
        $this->assertSame('author-1', $author->reader());
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter([], null)->vote(new NullToken(), null, [AuthorStatementVoter::READ]));
    }

    // A site selling no work of an author shows the statement to nobody, and the voter abstains on any other attribute
    public function testNothingWithoutProvider(): void
    {
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->voter(['ROLE_ADMIN'], null, false)->vote(new NullToken(), null, [AuthorStatementVoter::READ]));
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter(['ROLE_ADMIN'], null)->vote(new NullToken(), null, ['ROLE_ADMIN']));
    }

    // A voter for an account holding some roles, an author or not, on a site selling works of authors or not
    /** @param list<string> $roles */
    private function voter(array $roles, ?string $author, bool $sellsWorks = true): AuthorStatementVoter
    {
        $provider = $this->createStub(AuthorStatementProviderInterface::class);
        $provider->method('getKind')->willReturn('item');
        $provider->method('getCurrentAuthor')->willReturn($author);
        $configService = $this->createStub(ConfigServiceInterface::class);
        $configService->method('get')->willReturnCallback(static fn (string $slug): string => ['site-role-editor' => 'ROLE_EDITOR', 'site-role-admin' => 'ROLE_ADMIN'][$slug] ?? '');
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(static fn (string $role): bool => \in_array($role, $roles, true));

        return new AuthorStatementVoter(new AuthorStatementProviderRegistry($sellsWorks ? [$provider] : []), $configService, $security);
    }
}
