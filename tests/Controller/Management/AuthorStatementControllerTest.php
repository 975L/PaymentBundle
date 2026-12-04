<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Controller\Management;

use c975L\PaymentBundle\Controller\Management\AuthorStatementController;
use c975L\PaymentBundle\Security\AuthorStatementVoter;
use c975L\PaymentBundle\Service\AuthorStatement;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

// The screen of the author statement: refused below its bar, the month asked for read for whoever reads it, with the months around it
class AuthorStatementControllerTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $context = [];

    // An account the voter refuses never reads a line
    public function testRefusedBelowItsBar(): void
    {
        $statement = $this->createMock(AuthorStatement::class);
        $statement->expects($this->never())->method('month');

        $this->expectException(AccessDeniedException::class);
        $this->controller($statement, false)->index(new Request());
    }

    // An author reads their own lines of the month asked for, the buttons leading to the months around it
    public function testAnAuthorReadsTheirMonth(): void
    {
        $statement = $this->createMock(AuthorStatement::class);
        $statement->expects($this->once())->method('month')->with(new \DateTimeImmutable('2026-11-01 00:00'), 'author-1')->willReturn([]);
        $statement->method('currency')->willReturn('EUR');

        $this->controller($statement, true)->index(new Request(['month' => '2026-11']));

        $this->assertSame('/statement?month=2026-10', $this->context['previousUrl']);
        $this->assertSame('/statement?month=2026-12', $this->context['nextUrl']);
        $this->assertSame([], $this->context['lines']);
    }

    // A month PHP would roll over ("2026-13") is no month: the current one is read
    public function testAMonthWrittenOtherwiseReadsTheCurrentOne(): void
    {
        $statement = $this->createMock(AuthorStatement::class);
        $statement->expects($this->once())->method('month')->with(new \DateTimeImmutable('first day of this month midnight'), 'author-1')->willReturn([]);
        $statement->method('currency')->willReturn('EUR');

        $this->controller($statement, true)->index(new Request(['month' => '2026-13']));
    }

    private function controller(AuthorStatement $statement, bool $granted): AuthorStatementController
    {
        $voter = $this->createStub(AuthorStatementVoter::class);
        $voter->method('reader')->willReturn('author-1');
        $controller = new AuthorStatementController($statement, $voter);

        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn($granted);
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => '/statement?month=' . $parameters['month']);
        $twig = $this->createStub(Environment::class);
        $twig->method('render')->willReturnCallback(function (string $template, array $context): string {
            $this->context = $context;

            return $template;
        });

        $services = ['security.authorization_checker' => $checker, 'router' => $router, 'twig' => $twig];
        $container = $this->createStub(ContainerInterface::class);
        $container->method('has')->willReturnCallback(static fn (string $id): bool => isset($services[$id]));
        $container->method('get')->willReturnCallback(static fn (string $id) => $services[$id] ?? null);
        $controller->setContainer($container);

        return $controller;
    }
}
