<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Email;

use c975L\ConfigBundle\Service\CatalogueLocales;
use c975L\ConfigBundle\Service\SiteLocales;
use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Contract\SubscriptionOfferProviderInterface;
use c975L\PaymentBundle\Email\PaymentEmailTemplateProvider;
use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\Translator;

// Checks slot block names against rendering templates both ways, using real catalogues so missing keys show
class PaymentEmailTemplateProviderTest extends TestCase
{
    private const string SLOTS_DIR = __DIR__ . '/../../templates/emails/slots';

    // Every fragment a seeded template asks for is one this bundle knows how to render
    public function testEverySlotNameHasATemplateRenderingIt(): void
    {
        foreach ($this->declaredSlotNames() as $name) {
            $this->assertFileExists(self::SLOTS_DIR . '/' . $name . '.html.twig', sprintf('Slot "%s" is composed into an email but nothing renders it', $name));
        }
    }

    // And the other way round, so a fragment nobody places any more is noticed rather than rendered for nothing on every send
    public function testEverySlotTemplateIsPlacedInAtLeastOneEmail(): void
    {
        $declared = $this->declaredSlotNames();

        foreach (glob(self::SLOTS_DIR . '/*.html.twig') as $path) {
            $name = basename($path, '.html.twig');
            $this->assertContains($name, $declared, sprintf('Slot "%s" is rendered on every send and placed in no email', $name));
        }
    }

    // The seven emails, each written in the three languages this bundle ships
    public function testEveryEmailIsDeclaredInEveryLanguageTheBundleShips(): void
    {
        $templates = $this->provider()->getEmailTemplates();

        $this->assertCount(7, $templates);
        foreach ($templates as $name => $blocksByLocale) {
            $this->assertSame(['fr', 'en', 'es'], array_keys($blocksByLocale), $name);
        }
    }

    // A language the site does not offer is left out, and so is one offered without a payment catalogue, never filled by the fallback
    public function testEmailsAreDeclaredOnlyInTheLanguagesOfferedAndShipped(): void
    {
        foreach ($this->provider([], ['fr', 'en', 'ja'])->getEmailTemplates() as $name => $blocksByLocale) {
            $this->assertSame(['fr', 'en'], array_keys($blocksByLocale), $name);
        }
    }

    // The opt-out is a slot in both reminders only, as data blocks alone are backfilled into existing site templates
    public function testBothRemindersCarryTheUnsubscribeSlotAndNoOtherEmailDoes(): void
    {
        foreach ($this->provider()->getEmailTemplates() as $name => $blocksByLocale) {
            foreach ($blocksByLocale as $locale => $blocks) {
                $slots = array_column(array_filter($blocks, static fn (array $block): bool => 'slot' === $block[0]), 4);

                $this->assertSame(
                    str_starts_with($name, 'basket_reminder_'),
                    in_array('reminder_unsubscribe', $slots, true),
                    sprintf('"%s" (%s) carries the unsubscribe slot where it should not, or lacks it where it should', $name, $locale)
                );
            }
        }
    }

    // Nothing composed into an email is a translation key left unresolved, in any of the three languages
    public function testEverySentenceIsTranslatedInEveryLanguage(): void
    {
        foreach ($this->provider()->getEmailTemplates() as $name => $blocksByLocale) {
            foreach ($blocksByLocale as $locale => $blocks) {
                foreach ($blocks as [$type, $heading, , $content, $label]) {
                    foreach ([$heading, $content, 'slot' === $type ? null : $label] as $wording) {
                        $this->assertDoesNotMatchRegularExpression(
                            '/^(label|text)\./',
                            (string) $wording,
                            sprintf('"%s" (%s, %s) holds an untranslated key, which would be mailed as-is', $wording, $name, $locale)
                        );
                    }
                }
            }
        }
    }

    // The e-mails of a subscription, declared on a site selling one alone, the start put off told with its date in each language
    public function testASiteSellingSubscriptionsDeclaresTheirEmails(): void
    {
        $offers = $this->createStub(SubscriptionOfferProviderInterface::class);
        $offers->method('getSubscriptionOffers')->willReturn([new SubscriptionOffer('item-1', ['fr' => 'Item'], 900, 9000)]);
        $templates = $this->provider([$offers])->getEmailTemplates();

        $this->assertArrayNotHasKey('subscription_deferred', $this->provider()->getEmailTemplates());
        foreach (['fr', 'en', 'es'] as $locale) {
            $wording = implode(' ', array_map(strval(...), array_merge(...$templates['subscription_deferred'][$locale])));

            $this->assertStringContainsString('{{ starts_at }}', $wording);
            $this->assertDoesNotMatchRegularExpression('/rétractation|withdrawal|desistimiento/', $wording);
            $this->assertDoesNotMatchRegularExpression('/\b(label|text)\./', $wording);
        }
    }

    // Read from translations/, so a catalogue and a declaration cannot drift the way this bundle's Twig bodies had
    /**
     * @param list<SubscriptionOfferProviderInterface> $offers
     * @param list<string>                             $enabledLocales
     */
    private function provider(array $offers = [], array $enabledLocales = ['fr', 'en', 'es']): PaymentEmailTemplateProvider
    {
        $translator = new Translator('fr');
        $translator->addLoader('xlf', new XliffFileLoader());
        foreach (['fr', 'en', 'es', 'it', 'no', 'pt', 'sv', 'nl', 'de', 'fi', 'da', 'pl', 'el', 'cs', 'hu', 'ro', 'sk', 'bg', 'hr', 'sl', 'et', 'lv', 'lt', 'is'] as $locale) {
            $translator->addResource('xlf', __DIR__ . '/../../translations/payment.' . $locale . '.xlf', $locale, 'payment');
        }

        return new PaymentEmailTemplateProvider($translator, new SubscriptionOfferRegistry($offers), new CatalogueLocales($translator, new SiteLocales($enabledLocales, 'fr')));
    }

    /** @return string[] */
    private function declaredSlotNames(): array
    {
        $names = [];
        foreach ($this->provider()->getEmailTemplates() as $blocksByLocale) {
            foreach ($blocksByLocale as $blocks) {
                foreach ($blocks as [$type, , , , $label]) {
                    if ('slot' === $type) {
                        $names[] = $label;
                    }
                }
            }
        }

        return array_values(array_unique($names));
    }
}
