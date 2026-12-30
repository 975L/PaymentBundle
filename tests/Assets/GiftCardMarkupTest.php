<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Assets;

use PHPUnit\Framework\TestCase;

// Checks template and stylesheet match the tested controller, above all that a fetched code is not in the markup
class GiftCardMarkupTest extends TestCase
{
    private const string COMPONENT = 'templates/components/GiftCard/Card.html.twig';
    private const string BARREL = 'assets/controllers.js';
    private const string STYLESHEET = 'sass/_gift-card.scss';

    // The panel hides a request, not an element, as link preview robots read the markup without running scripts
    public function testThePanelIsOnlyDrawnWhereTheCodeIsFetchedRatherThanWritten(): void
    {
        $component = $this->read(self::COMPONENT);

        $this->assertStringContainsString('{% set hasScratch = scratch and revealUrl and not code %}', $component);
        $this->assertStringContainsString('<span class="gift-card-code" data-giftCard-target="code" hidden></span>', $component, 'The panel writes the code into the page instead of leaving it to be asked for.');
    }

    // Basket:Items is read-only on shared order pages, so the code used shows only on the holder's editable basket
    public function testTheBasketPrintsTheCodeOnlyWhereItIsTheReadersOwn(): void
    {
        $component = $this->read('templates/components/Basket/Items.html.twig');

        $this->assertStringContainsString('{% if editable %} {{ basket.discountCode }}{% endif %}', $component);
        $this->assertStringNotContainsString('|trans }} {{ basket.discountCode }}', $component, 'The code is printed whatever the page, the payer of a shared order included.');
    }

    // Recipient emails show amount and address but never the code, as forwarding the mail would spend the balance
    public function testTheEmailToTheRecipientCarriesNoCode(): void
    {
        $component = $this->read('templates/components/Basket/GiftCardsShared.html.twig');

        $this->assertStringNotContainsString('giftCard.code', $component);
        $this->assertStringContainsString("url('gift_card_display'", $component);
    }

    // A card sold without a panel must not get one back: a prop holding false comes down as the empty string it was rendered as, which "|default(true)" reads as absent
    public function testThePanelIsReadWithoutTheDefaultFilterThatWouldTurnFalseBackIntoTrue(): void
    {
        $component = $this->read(self::COMPONENT);

        $this->assertStringContainsString('{% set scratch = scratch is defined ? scratch|to_bool : true %}', $component);
        $this->assertStringNotContainsString('scratch|default(true)', $component);
    }

    // The shape of a card held in the hand, which is UiBundle's own (see its FlipCardType::RATIO_CHOICES) - and the fold, the toggles and the inert face that come with it
    public function testTheCardIsBuiltOnTheFlipCardInItsCreditCardShape(): void
    {
        $component = $this->read(self::COMPONENT);

        $this->assertStringContainsString('class="gift-card flip-card flip-card-ratio-credit-card"', $component);
        $this->assertStringContainsString('data-flipCard-target="face"', $component);
        $this->assertStringContainsString('data-action="flipCard#toggle"', $component);
    }

    // Registered lazily like the basket's, the layout loading this barrel site-wide while a card is on a handful of pages
    public function testTheScratchControllerIsRegisteredUnderTheNameTheTemplateWrites(): void
    {
        $this->assertStringContainsString("giftCard: () => import('./js/gift-card.js'),", $this->read(self::BARREL));
        $this->assertStringContainsString('data-controller="flipCard{% if revealUrl %} giftCard{% endif %}"', $this->read(self::COMPONENT));
    }

    // The half GiftCardBehaviourTest cannot see: it mounts markup of its own, so the targets and the address it drives the controller through are ones it wrote itself
    public function testTheTemplateDeclaresTheTargetsAndTheAddressTheControllerReads(): void
    {
        $component = $this->read(self::COMPONENT);

        $this->assertStringContainsString('data-giftCard-url-value=', $component);
        $this->assertStringContainsString('data-giftCard-target="scratch"', $component);
        $this->assertStringContainsString('data-giftCard-target="code"', $component);
    }

    // A class rather than a style attribute due to CSP without unsafe-inline, checking that it is painted
    public function testThePanelIsRubbedOffThroughAClassTheStylesheetDeclares(): void
    {
        $this->assertStringContainsString('.gift-card-scratched .gift-card-scratch {', $this->read(self::STYLESHEET));
    }

    // The verso is the recto seen from behind, mirrored by the stylesheet: an admin asked for a second file would sooner or later attach an unrelated one
    public function testTheBackVisualIsTheFrontOneTurnedOverRatherThanASecondUpload(): void
    {
        $this->assertStringContainsString('class="gift-card-visual gift-card-visual-back"', $this->read(self::COMPONENT));
        $this->assertStringContainsString('transform: scaleX(-1);', $this->read(self::STYLESHEET));
    }

    private function read(string $path): string
    {
        $file = \dirname(__DIR__, 2) . '/' . $path;

        $this->assertFileExists($file);

        return (string) file_get_contents($file);
    }
}
