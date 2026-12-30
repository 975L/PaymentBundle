<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Templates;

use c975L\PaymentBundle\Contract\SubscriptionCard;
use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Enum\SubscriptionStatus;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\TokenParser\TransDefaultDomainTokenParser;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

// The offers side by side, and what each reader may do of them: paying twice for the same thing is what this page must never offer
class SubscriptionOffersTest extends TestCase
{
    // A visitor compares, nothing more
    public function testAVisitorSeesThePricesWithoutAForm(): void
    {
        $html = $this->render(null, null);

        $this->assertStringContainsString('text.subscription_free', $html);
        $this->assertStringContainsString('text.subscription_saving_year', $html);
        $this->assertStringContainsString('value="year" checked', $html);
        $this->assertStringNotContainsString('<form', $html);
    }

    // Every card holds the same rows, what lets the grid line their prices up
    public function testTheCardsShareTheirRows(): void
    {
        $cards = [new SubscriptionCard('free', 'Item', pitch: 'Pitch', features: ['Feature']), new SubscriptionCard('item-1', 'Item', new SubscriptionOffer('item-1', ['fr' => 'Item'], 500, null), pitch: 'Pitch', features: ['Feature'])];
        $html = $this->render(null, null, cards: $cards);

        foreach (['pitch', 'period', 'content'] as $row) {
            $this->assertSame(2, substr_count($html, 'subscription-offers__' . $row . '"'), $row);
        }
    }

    // A button per card, the same place for all, and none where a form is placed
    public function testEachCardLeadsAVisitorOn(): void
    {
        $html = $this->render(null, null, link: '/sign-up');

        $this->assertSame(3, substr_count($html, 'subscription-offers__pick'));
        $this->assertSame(3, substr_count($html, 'href="/sign-up"'));
        $this->assertStringNotContainsString('subscription-offers__pick', $this->render(null, null));
        $this->assertStringNotContainsString('subscription-offers__pick', $this->render('member', null, link: '/sign-up'));
    }

    // An address naming the card and the period: a button per period, the switch showing the one picked
    public function testTheLinkTellsTheCardAndThePeriod(): void
    {
        $html = $this->render(null, null, link: '/spaces?plan=__card__&interval=__interval__');

        $this->assertStringContainsString('subscription-offers__period--month"><a class="btn btn-primary" href="/spaces?plan=item-1&amp;interval=month"', $html);
        $this->assertStringContainsString('href="/spaces?plan=item-1&amp;interval=year"', $html);
        $this->assertStringContainsString('href="/spaces?plan=free&amp;interval="', $html);
        $this->assertSame(5, substr_count($html, 'href="/spaces'));
        $this->assertStringNotContainsString('__', (string) preg_replace('/[a-z]__[a-z]/', '', $html));
    }

    // The id of the card goes into the address encoded, whatever the site names it
    public function testTheCardInTheLinkIsEncoded(): void
    {
        $html = $this->render(null, null, cards: [new SubscriptionCard('item 1&x', 'Item')], link: '/spaces?plan=__card__');

        $this->assertStringContainsString('href="/spaces?plan=item%201%26x"', $html);
    }

    // The buttons close each card, after what it holds, whoever reads
    public function testTheButtonsComeAfterTheFeatures(): void
    {
        $cards = [new SubscriptionCard('item-1', 'Item', new SubscriptionOffer('item-1', ['fr' => 'Item'], 500, 4000), features: ['Feature'])];

        foreach ([$this->render(null, null, link: '/sign-up', cards: $cards), $this->render('member', null, cards: $cards)] as $html) {
            $this->assertSame(1, substr_count($html, 'class="card-data"'));
            $this->assertGreaterThan(strpos($html, 'card-features'), strpos($html, 'class="card-data"'));
            $this->assertStringNotContainsString('<form', strstr($html, 'class="card-data"', true) ?: '');
        }
        $this->assertStringNotContainsString('class="card-data"', $this->render(null, null, cards: $cards));
    }

    // Signed in where the offers are only compared: every card keeps its button, the free one's included
    public function testAMemberIsLedOnFromEveryCard(): void
    {
        $html = $this->twig('member', null)->render('@c975LPayment/subscription/_offers.html.twig', ['subscribe' => false, 'link' => '/offers', 'cards' => $this->cards()]);

        $this->assertSame(3, substr_count($html, 'href="/offers"'));
    }

    // The block leads its buttons where it is written, else to the sign-in, and gives a member the forms instead
    public function testTheBlockLeadsEveryButtonToTheSamePlace(): void
    {
        $template = '@c975LPayment/blocks/SubscriptionOffers.html.twig';
        $visitor = $this->twig(null, null);

        $this->assertSame(4, substr_count($visitor->render($template, ['ctaLabel' => 'Start', 'ctaUrl' => '/sign-up']), 'href="/sign-up"'));
        $this->assertSame(4, substr_count($visitor->render($template), 'href="/app_login"'));
        $this->assertStringNotContainsString('/app_login', $this->twig('member', null)->render($template));
    }

    // Two paid offers, each for the month and the year
    public function testAMemberWithoutASubscriptionPicksOne(): void
    {
        $html = $this->render('member', null);

        $this->assertSame(4, substr_count($html, '<form'));
        $this->assertStringNotContainsString('customer_subscription_change', $html);
    }

    // Their own offer said, the three other ways of paying a change of the same subscription
    public function testThePayerMovesTheirSubscription(): void
    {
        $html = $this->render('member', $this->subscription('stripe', 'member'));

        $this->assertStringContainsString('value="month" checked', $html);
        $this->assertSame(1, substr_count($html, 'subscription-offers__current'));
        $this->assertSame(3, substr_count($html, 'customer_subscription_change'));
        $this->assertStringContainsString('label.subscription_change_to_year', $html);
        $this->assertStringNotContainsString('<form', $html);
    }

    // Time paid ahead: a cheaper offer says the day it opens in place of its button, the others keep theirs
    public function testACheaperOfferSaysTheDayItOpens(): void
    {
        $html = $this->render('member', ['waitsFor' => 'item-2', 'periodEnd' => new \DateTimeImmutable('+30 days')] + $this->subscription('stripe', 'member'));

        $this->assertSame(2, substr_count($html, 'text.subscription_change_from_date'));
        $this->assertSame(1, substr_count($html, 'customer_subscription_change'));
    }

    // Payment overdue: the change the site would refuse is not offered, the reason said in its place
    public function testAnOverdueSubscriptionIsNotOfferedAChange(): void
    {
        $html = $this->render('member', ['status' => SubscriptionStatus::PastDue] + $this->subscription('stripe', 'member'));

        $this->assertSame(1, substr_count($html, 'subscription-offers__current'));
        $this->assertSame(3, substr_count($html, 'text.subscription_change_past_due'));
        $this->assertStringNotContainsString('customer_subscription_change', $html);
        $this->assertStringNotContainsString('<form', $html);
    }

    // Not started yet: said on its card with its date, neither taken out twice nor moved
    public function testAWaitingSubscriptionIsOnlyTold(): void
    {
        $html = $this->render('member', ['isWaiting' => true, 'startsAt' => new \DateTimeImmutable('+14 days')] + $this->subscription('stripe', 'member'));

        $this->assertSame(1, substr_count($html, 'text.subscription_starts_on'));
        $this->assertStringNotContainsString('customer_subscription_change', $html);
        $this->assertStringNotContainsString('<form', $html);
    }

    // Both starts explained above a box nobody is made to tick
    public function testTheWaiverIsNeverRequired(): void
    {
        $html = $this->render('member', null);

        $this->assertSame(4, substr_count($html, 'text.subscription_start_deferred'));
        $this->assertStringContainsString('name="withdrawal_waiver"', $html);
        $this->assertStringNotContainsString('required', $html);
    }

    // Time already paid: its last day told in place of the start at once, the 14 days staying told while they may end later
    #[TestWith(['+60 days', 4, 0, 0])]
    #[TestWith(['+5 days', 4, 0, 4])]
    #[TestWith(['-1 day', 0, 4, 4])]
    public function testTheFormTellsTheStartPutOffByPaidTime(string $startsAt, int $startsOn, int $now, int $deferred): void
    {
        $html = $this->twig('member', null)->render('@c975LPayment/subscription/_offers.html.twig', ['subscribe' => true, 'cards' => $this->cards(), 'starts_at' => new \DateTimeImmutable($startsAt)]);

        $this->assertSame($startsOn, substr_count($html, 'text.subscription_starts_on'));
        $this->assertSame($now, substr_count($html, 'text.subscription_start_now'));
        $this->assertSame($deferred, substr_count($html, 'text.subscription_start_deferred'));
        $this->assertSame(4, substr_count($html, 'name="withdrawal_waiver"'));
    }

    // Paid by someone else: neither a second subscription nor a hand on theirs
    public function testAnotherMemberCanDoNothing(): void
    {
        $html = $this->render('other', $this->subscription('stripe', 'member'));

        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringNotContainsString('customer_subscription_change', $html);
        $this->assertStringNotContainsString('subscription-offers__current', $html);
    }

    // Taken out in a store, which alone changes it
    public function testAStoreSubscriptionSendsToTheStore(): void
    {
        $html = $this->render('member', $this->subscription('apple', 'member'), 'https://apps.apple.com/account/subscriptions');

        $this->assertStringContainsString('label.subscription_manage_apple', $html);
        $this->assertStringNotContainsString('customer_subscription_change', $html);
        $this->assertStringNotContainsString('<form', $html);
    }

    // One period sold: no switch, and a price no rule may hide
    public function testASinglePeriodHasNoSwitch(): void
    {
        $html = $this->render(null, null, cards: [new SubscriptionCard('item-1', 'Item', new SubscriptionOffer('item-1', ['fr' => 'Item'], null, 4000))]);

        $this->assertStringNotContainsString('<fieldset', $html);
        $this->assertStringNotContainsString('subscription-offers__period--', $html);
        $this->assertStringContainsString('text.subscription_billed_year', $html);
        $this->assertStringNotContainsString('subscription-saving', $html);
    }

    // A phone shows one card at a time: the one put forward first, and the one paid for once there is one
    public function testAPhoneSwitchesBetweenTheCards(): void
    {
        $visitor = $this->render(null, null);
        $subscription = ['offer' => 'item-2'] + $this->subscription('stripe', 'member');

        $this->assertSame(3, substr_count($visitor, 'name="subscription-period-card"'));
        $this->assertStringContainsString('name="subscription-period-card" value="2" checked', $visitor);
        $this->assertStringContainsString('name="subscription-period-card" value="3" checked', $this->render('member', $subscription));
        $this->assertStringContainsString('name="subscription-period-card" value="1" checked', $this->render(null, null, cards: [new SubscriptionCard('item-1', 'First'), new SubscriptionCard('item-2', 'Second')]));
    }

    // Past the eight positions the style sheet knows, a switch would leave the last cards out of reach: they stay one under the other
    public function testNoSwitchPastEightCards(): void
    {
        $cards = array_map(static fn (int $i): SubscriptionCard => new SubscriptionCard('item-' . $i, 'Item ' . $i), range(1, 9));

        $this->assertStringNotContainsString('subscription-offers__switch', $this->render(null, null, cards: $cards));
        $this->assertStringContainsString('subscription-offers__switch', $this->render(null, null, cards: \array_slice($cards, 0, 8)));
    }

    // Two blocks without an anchor on one page: each switch its own, or picking the year in one would uncheck the other's
    public function testEachBlockHasASwitchOfItsOwn(): void
    {
        $twig = $this->twig(null, null);
        $html = $twig->render('@c975LPayment/blocks/SubscriptionOffers.html.twig', ['block' => ['id' => 7]]) . $twig->render('@c975LPayment/blocks/SubscriptionOffers.html.twig', ['block' => ['id' => 8]]);

        $this->assertSame(2, substr_count($html, 'name="subscription-period-7"'));
        $this->assertSame(2, substr_count($html, 'name="subscription-period-8"'));
        $this->assertSame(3, substr_count($html, 'name="subscription-period-7-card"'));
        $this->assertSame(3, substr_count($html, 'name="subscription-period-8-card"'));
    }

    // The payer is compared by identity in the template, so the entity is stood in for by what it reads of it
    /** @return array<string, mixed> */
    private function subscription(string $gateway, string $payer): array
    {
        return ['id' => 1, 'user' => $payer, 'offer' => 'item-1', 'interval' => SubscriptionInterval::Month, 'gateway' => $gateway, 'status' => SubscriptionStatus::Active, 'isWaiting' => false, 'cancelAtPeriodEnd' => false];
    }

    /**
     * @param array<string, mixed>|null   $current
     * @param list<SubscriptionCard>|null $cards
     */
    private function render(?string $user, ?array $current, ?string $storeUrl = null, ?array $cards = null, ?string $link = null): string
    {
        return $this->twig($user, $current, $storeUrl)->render('@c975LPayment/subscription/_offers.html.twig', ['subscribe' => true, 'link' => $link, 'cards' => $cards ?? $this->cards()]);
    }

    // The three cards most tests compare: a free one and two paid for the month or the year
    /** @return list<SubscriptionCard> */
    private function cards(): array
    {
        return [
            new SubscriptionCard('free', 'Free'),
            new SubscriptionCard('item-1', 'First', new SubscriptionOffer('item-1', ['fr' => 'First'], 400, 4000), featured: true),
            new SubscriptionCard('item-2', 'Second', new SubscriptionOffer('item-2', ['fr' => 'Second'], 700, 7000), includes: 'First'),
        ];
    }

    // The bundle's templates, and UiBundle's for the block's head, with what they call stood in for
    /** @param array<string, mixed>|null $current */
    private function twig(?string $user, ?array $current, ?string $storeUrl = null): Environment
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 2) . '/templates', 'c975LPayment');
        $loader->addPath(\dirname(__DIR__, 2) . '/vendor/c975l/core-bundle/UiBundle/templates', 'c975LUi');
        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $key): string => $key));
        $twig->addFilter(new TwigFilter('payment_short_price', static fn (int $cents): string => (string) ($cents / 100)));
        $twig->addFunction(new TwigFunction('config', static fn (): string => 'EUR'));
        $twig->addFunction(new TwigFunction('payment_subscription_current', static fn (): ?array => $current));
        $twig->addFunction(new TwigFunction('payment_subscription_waits_for_paid_days', static fn (array $subscription, SubscriptionOffer $offer): bool => $offer->id === ($subscription['waitsFor'] ?? null)));
        $twig->addFunction(new TwigFunction('payment_subscription_store_url', static fn (): ?string => $storeUrl));
        $twig->addFunction(new TwigFunction('path', static fn (string $route): string => '/' . $route));
        $twig->addFunction(new TwigFunction('csrf_token', static fn (): string => 'token'));
        $twig->addGlobal('app', ['user' => $user, 'request' => ['locale' => 'fr']]);
        $twig->addFilter(new TwigFilter('sanitize_html', static fn (string $html): string => $html));
        $twig->addFunction(new TwigFunction('payment_subscription_cards', fn (): array => $this->cards()));
        $twig->addFunction(new TwigFunction('payment_sells_subscriptions', static fn (): bool => true));
        $twig->addTokenParser(new TransDefaultDomainTokenParser());

        return $twig;
    }
}
