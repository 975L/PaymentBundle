<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Service;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\PaymentBundle\Contract\SubscriptionCard;
use c975L\PaymentBundle\Contract\SubscriptionCardProviderInterface;
use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Contract\SubscriptionOfferProviderInterface;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Enum\SubscriptionStatus;
use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;
use c975L\PaymentBundle\Repository\SubscriptionRepository;
use c975L\PaymentBundle\Service\SubscriptionCards;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

// The cards a page compares, and which of them its reader already holds
class SubscriptionCardsTest extends TestCase
{
    // Without a provider, the offers as declared, in the reader's language, the ones taken out several times left out
    public function testTheOffersOnSaleMakeTheCards(): void
    {
        $cards = $this->cards()->all();

        $this->assertSame(['item-1', 'item-2'], array_map(static fn (SubscriptionCard $card): string => $card->id, $cards));
        $this->assertSame(['First', 'What it is'], [$cards[0]->name, $cards[0]->pitch]);
        $this->assertSame(['month', 'year'], array_keys($cards[0]->prices()));
    }

    // The site's own cards replace them, a free one included
    public function testTheCardsOfTheSiteReplaceThem(): void
    {
        $cards = $this->cards([new SubscriptionCard('free', 'Free')])->all();

        $this->assertCount(1, $cards);
        $this->assertSame([], $cards[0]->prices());
    }

    // A free card alone would compare nothing
    public function testNothingIsShownWhenNothingIsSold(): void
    {
        $this->assertSame([], $this->cards([new SubscriptionCard('free', 'Free')], sells: false)->all());
    }

    // The highest card first, whatever the order they were taken out in
    public function testTheHighestRunningCardIsTheCurrentOne(): void
    {
        $this->assertSame('item-2', $this->cards(held: [$this->subscription('item-1'), $this->subscription('item-2')])->current(null, 'thing-1')?->getOffer());
    }

    // An offer withdrawn from sale still runs, one sold beside the cards is another matter, and one that ended is over
    public function testWhatCountsAsRunning(): void
    {
        $this->assertSame('withdrawn', $this->cards(held: [$this->subscription('withdrawn')])->current(null, 'thing-1')?->getOffer());
        // Not started yet, it is held all the same: never sold a second time
        $this->assertSame('item-1', $this->cards(held: [$this->subscription('item-1')->setStartsAt(new \DateTimeImmutable('+14 days'))])->current(null, 'thing-1')?->getOffer());
        $this->assertNull($this->cards(held: [$this->subscription('unit')])->current(null, 'thing-1'));
        $this->assertNull($this->cards(held: [$this->subscription('item-1', SubscriptionStatus::Canceled)])->current(null, 'thing-1'));
    }

    // Without a reference, a member's own subscription alone, never the one paid for a thing of the site
    public function testAMemberIsAskedForTheirOwn(): void
    {
        $user = $this->createStub(UserInterface::class);

        $this->assertSame('item-1', $this->cards(held: [$this->subscription('item-1')])->current($user)?->getOffer());
        $this->assertNull($this->cards(held: [$this->subscription('item-1')->setReference('thing-1')])->current($user));
        $this->assertNull($this->cards(held: [$this->subscription('item-1')])->current(null));
    }

    private function subscription(string $offer, SubscriptionStatus $status = SubscriptionStatus::Active): Subscription
    {
        return new Subscription('stripe', 'sub_1', 'cus_1', $offer, SubscriptionInterval::Month, 400, 'EUR')
            ->sync($status, new \DateTimeImmutable(SubscriptionStatus::Active === $status ? '+1 month' : '-1 day'), false);
    }

    /**
     * @param list<SubscriptionCard> $cards
     * @param list<Subscription>     $held
     */
    private function cards(array $cards = [], array $held = [], bool $sells = true): SubscriptionCards
    {
        $cardProvider = $this->createStub(SubscriptionCardProviderInterface::class);
        $cardProvider->method('getSubscriptionCards')->willReturn($cards);
        $offerProvider = $this->createStub(SubscriptionOfferProviderInterface::class);
        $offerProvider->method('getSubscriptionOffers')->willReturn([
            new SubscriptionOffer('item-1', ['fr' => 'Premier', 'en' => 'First'], 400, 4000, descriptions: ['en' => 'What it is']),
            new SubscriptionOffer('item-2', ['fr' => 'Second'], 700, 7000),
            new SubscriptionOffer('unit', ['fr' => 'Unit'], 100, null, repeatable: true),
        ]);
        $repository = $this->createStub(SubscriptionRepository::class);
        $repository->method('findAllByReference')->willReturn($held);
        $repository->method('findByUser')->willReturn($held);
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('getLocale')->willReturn('en');

        return new SubscriptionCards([$cardProvider], new SubscriptionOfferRegistry($sells ? [$offerProvider] : []), $repository, $translator);
    }
}
