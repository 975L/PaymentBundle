<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Templates;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Extra\Intl\IntlExtension;
use Twig\Loader\ArrayLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

// The month stands alone in the title: several languages decline it inside a date, "tammikuuta", "stycznia", "ledna", and not here
class AuthorStatementTitleTest extends TestCase
{
    private string $locale;

    protected function setUp(): void
    {
        $this->locale = \Locale::getDefault();
    }

    protected function tearDown(): void
    {
        \Locale::setDefault($this->locale);
    }

    /** @return iterable<array{string, string}> */
    public static function months(): iterable
    {
        yield ['en', 'January 2026'];
        yield ['fr', 'janvier 2026'];
        yield ['fi', 'tammikuu 2026'];
        yield ['da', 'januar 2026'];
        yield ['pl', 'styczeń 2026'];
        yield ['el', 'Ιανουάριος 2026'];
        yield ['cs', 'leden 2026'];
        yield ['hr', 'siječanj 2026'];
        yield ['lt', 'sausis 2026'];
    }

    #[DataProvider('months')]
    public function testTheMonthIsWrittenStandingAlone(string $locale, string $expected): void
    {
        \Locale::setDefault($locale);

        $twig = new Environment(new ArrayLoader([
            '@EasyAdmin/page/content.html.twig' => '{% block content_title %}{% endblock %}',
            'statement' => (string) file_get_contents(\dirname(__DIR__, 2) . '/templates/management/author_statement.html.twig'),
        ]));
        $twig->addExtension(new IntlExtension());
        $twig->addFilter(new TwigFilter('trans', static fn (string $key, array $parameters = []): string => $parameters['%month%'] ?? $key));
        $twig->registerUndefinedFunctionCallback(static fn (string $name): TwigFunction => new TwigFunction($name, static fn (): string => ''));
        $twig->registerUndefinedFilterCallback(static fn (string $name): TwigFilter => new TwigFilter($name, static fn (): string => ''));

        $title = $twig->load('statement')->renderBlock('content_title', ['month' => new \DateTimeImmutable('2026-01-15')]);

        $this->assertSame($expected, $title);
    }
}
