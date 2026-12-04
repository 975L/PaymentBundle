<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Controller\Management;

use c975L\PaymentBundle\Security\AuthorStatementVoter;
use c975L\PaymentBundle\Service\AuthorStatement;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

// The author statement of a month, read only: what the works of each author brought in and each author's share, the staff reading every author and an author their own lines
class AuthorStatementController extends AbstractController
{
    // EasyAdmin prefixes the AdminRoute name with the Dashboard's own route name
    public const string ROUTE = 'management_payment_author_statement';

    public function __construct(
        private readonly AuthorStatement $authorStatement,
        private readonly AuthorStatementVoter $voter,
    ) {
    }

    // The statement of the month asked for ("2026-11"), the current one by default or for a month written otherwise
    #[AdminRoute(path: '/author-statement', name: 'payment_author_statement')]
    public function index(Request $request): Response
    {
        $this->denyAccessUnlessGranted(AuthorStatementVoter::READ);

        $month = AuthorStatement::parseMonth($request->query->getString('month')) ?? new \DateTimeImmutable('first day of this month midnight');
        $lines = $this->authorStatement->month($month, $this->voter->reader());

        return $this->render('@c975LPayment/management/author_statement.html.twig', [
            'month' => $month,
            'lines' => $lines,
            'totals' => $this->authorStatement->totals($lines),
            'share' => $this->authorStatement->share(),
            'currency' => $this->authorStatement->currency(),
            'previousUrl' => $this->generateUrl(self::ROUTE, ['month' => $month->modify('-1 month')->format('Y-m')]),
            'nextUrl' => $this->generateUrl(self::ROUTE, ['month' => $month->modify('+1 month')->format('Y-m')]),
        ]);
    }
}
