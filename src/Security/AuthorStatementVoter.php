<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Security;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Registry\AuthorStatementProviderRegistry;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

// Grants READ, the bar of the author statement's screen, menu entry, guided project and agent tool, on a site selling works of authors: to the staff (editors, admins and the super admin, no role hierarchy being shipped), who read every author, and to an author, who reads their own lines (see reader())
/** @extends Voter<string, mixed> */
class AuthorStatementVoter extends Voter
{
    public const string READ = 'PAYMENT_AUTHOR_STATEMENT';

    public function __construct(
        private readonly AuthorStatementProviderRegistry $registry,
        private readonly ConfigServiceInterface $configService,
        private readonly Security $security,
    ) {
    }

    // The author whose lines the signed-in account reads, null for the staff reading every author
    public function reader(): ?string
    {
        return $this->isStaff() ? null : $this->registry->currentAuthor();
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::READ === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        if ($this->registry->isEmpty()) {
            return false;
        }

        return $this->isStaff() || null !== $this->registry->currentAuthor();
    }

    // Editors and admins, each named by its config entry, and the super admin above them, each held outright
    private function isStaff(): bool
    {
        return $this->security->isGranted('ROLE_SUPER_ADMIN') || array_any(['site-role-editor', 'site-role-admin'], function (string $slug): bool {
            $role = (string) $this->configService->get($slug);

            return '' !== $role && $this->security->isGranted($role);
        });
    }
}
