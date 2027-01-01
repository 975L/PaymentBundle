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
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

// UiBundle's "france/terms-of-sales" model includes these by name, "ignore missing" hiding any mistake: each locale must exist, and its "in-app-purchases" unit show only on a site selling in an app
class LegalTermsOfSalesTest extends TestCase
{
    /** @return iterable<array{string, string}> */
    public static function locales(): iterable
    {
        yield ['fr', "<h2>Achats dans l'application</h2>"];
        yield ['en', '<h2>In-app purchases</h2>'];
        yield ['es', '<h2>Compras en la aplicación</h2>'];
        yield ['it', '<h2>Acquisti nell\'applicazione</h2>'];
        yield ['no', '<h2>Kjøp i appen</h2>'];
        yield ['pt', '<h2>Compras na aplicação</h2>'];
        yield ['sv', '<h2>Köp i appen</h2>'];
        yield ['nl', '<h2>Aankopen in de app</h2>'];
        yield ['de', '<h2>Käufe in der App</h2>'];
        yield ['fi', '<h2>Sovellusostot</h2>'];
        yield ['da', '<h2>Køb i appen</h2>'];
        yield ['pl', '<h2>Zakupy w aplikacji</h2>'];
        yield ['el', '<h2>Αγορές μέσα από την εφαρμογή</h2>'];
        yield ['cs', '<h2>Nákupy v aplikaci</h2>'];
        yield ['hu', '<h2>Alkalmazáson belüli vásárlások</h2>'];
        yield ['ro', '<h2>Achiziții în aplicație</h2>'];
        yield ['sk', '<h2>Nákupy v aplikácii</h2>'];
        yield ['bg', '<h2>Покупки в приложението</h2>'];
        yield ['hr', '<h2>Kupnje u aplikaciji</h2>'];
        yield ['sl', '<h2>Nakupi v aplikaciji</h2>'];
        yield ['et', '<h2>Rakendusesisesed ostud</h2>'];
        yield ['lv', '<h2>Pirkumi lietotnē</h2>'];
        yield ['lt', '<h2>Pirkimai programėlėje</h2>'];
        yield ['is', '<h2>Kaup í appinu</h2>'];
    }

    #[DataProvider('locales')]
    public function testNothingWithoutAStore(string $locale, string $title): void
    {
        $this->assertSame('', trim($this->render($locale, [])));
    }

    #[DataProvider('locales')]
    public function testTheSectionOnceAStoreIsSetUp(string $locale, string $title): void
    {
        $html = $this->render($locale, ['apple']);
        $this->assertStringContainsString('<section data-legal-id="in-app-purchases">', $html);
        $this->assertStringContainsString($title, $html);
        $this->assertStringContainsString('L 221-28', $html);
        $this->assertStringContainsString('Example site', $html);
    }

    // A subscription taken out in the app is told apart only on a site selling some in an app
    #[DataProvider('locales')]
    public function testTheStoreSubscriptionsAreToldApart(string $locale, string $title): void
    {
        $this->assertStringContainsString('Apple', $this->render($locale, ['apple'], true, 'subscriptions'));
        $this->assertStringNotContainsString('Apple', $this->render($locale, [], true, 'subscriptions'));
    }

    // Both starts of a subscription are told: at once with the waiver, after the right of withdrawal without it
    #[TestWith(['fr', 'quatorze jours'])]
    #[TestWith(['en', 'fourteen-day'])]
    #[TestWith(['es', 'catorce días'])]
    #[TestWith(['it', 'quattordici giorni'])]
    #[TestWith(['no', 'fjorten dager'])]
    #[TestWith(['pt', 'catorze dias'])]
    #[TestWith(['sv', 'fjorton dagar'])]
    #[TestWith(['nl', 'veertien dagen'])]
    #[TestWith(['de', 'vierzehntägig'])]
    #[TestWith(['fi', 'neljäntoista päivän'])]
    #[TestWith(['da', 'fjorten dage'])]
    #[TestWith(['pl', 'czternastu dni'])]
    #[TestWith(['el', 'δεκατεσσάρων ημερών'])]
    #[TestWith(['cs', 'čtrnácti dnů'])]
    #[TestWith(['hu', 'tizennégy nap'])]
    #[TestWith(['ro', 'paisprezece zile'])]
    #[TestWith(['sk', 'štrnástich dní'])]
    #[TestWith(['bg', 'четиринадесет дни'])]
    #[TestWith(['hr', 'četrnaest dana'])]
    #[TestWith(['sl', 'štirinajstih dneh'])]
    #[TestWith(['et', 'neljateistkümne päeva'])]
    #[TestWith(['lv', 'četrpadsmit dienas'])]
    #[TestWith(['lt', 'keturiolika dienų'])]
    #[TestWith(['is', 'fjórtán daga'])]
    public function testTheTwoStartsAreTold(string $locale, string $period): void
    {
        $html = $this->render($locale, [], true, 'subscriptions');

        $this->assertStringContainsString('L 221-28', $html);
        $this->assertStringContainsString($period, $html);
    }

    // The template alone, from a section on when asked, the stores and legal_var() stubbed, an unknown legal var failing rather than rendering empty
    /** @param list<string> $stores */
    private function render(string $locale, array $stores, bool $subscriptions = false, string $from = ''): string
    {
        $twig = new Environment(new FilesystemLoader(\dirname(__DIR__, 2) . '/templates/legal'));
        $twig->addFunction(new TwigFunction('payment_in_app_stores', static fn (): array => $stores));
        $twig->addFunction(new TwigFunction('payment_sells_subscriptions', static fn (): bool => $subscriptions));
        $twig->addFunction(new TwigFunction('legal_var', static fn (string $slug): string => 'site-name' === $slug ? 'Example site' : throw new \LogicException('Unknown legal var ' . $slug)));

        $html = $twig->render('terms-of-sales.' . $locale . '.html.twig');

        return '' === $from ? $html : (string) strstr($html, 'data-legal-id="' . $from . '"');
    }
}
