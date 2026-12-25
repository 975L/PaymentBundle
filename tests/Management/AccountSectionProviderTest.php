<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Management;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Contract\SubscriptionOfferProviderInterface;
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Management\AccountSectionProvider;
use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;
use c975L\PaymentBundle\Repository\BasketRepository;
use c975L\PaymentBundle\Repository\SubscriptionRepository;
use PHPUnit\Framework\TestCase;

class AccountSectionProviderTest extends TestCase
{
    // One section, the member's latest orders only, read in this bundle's own domain
    public function testListsTheLatestOrdersOfTheMember(): void
    {
        $user = $this->createStub(UserInterface::class);
        $baskets = [new Basket()];

        $repository = $this->createMock(BasketRepository::class);
        $repository->expects($this->once())->method('findOrdersByUser')->with($user, 3)->willReturn($baskets);

        $sections = new AccountSectionProvider($repository, $this->createStub(SubscriptionRepository::class), new SubscriptionOfferRegistry([]))->getAccountSections($user);

        $this->assertCount(1, $sections);
        $this->assertSame('label.my_orders', $sections[0]['title']);
        $this->assertSame('payment', $sections[0]['translation_domain']);
        $this->assertSame('@c975LPayment/customer/_account_section.html.twig', $sections[0]['template']);
        $this->assertSame(['baskets' => $baskets], $sections[0]['context']);
    }

    // On a site selling subscriptions, the section shows once the member has one, never empty
    public function testListsTheSubscriptionsOfAMemberWithSome(): void
    {
        $user = $this->createStub(UserInterface::class);
        $provider = $this->createStub(SubscriptionOfferProviderInterface::class);
        $provider->method('getSubscriptionOffers')->willReturn([new SubscriptionOffer('item-1', ['fr' => 'Item'], 500, null)]);
        $offers = new SubscriptionOfferRegistry([$provider]);
        $subscriptions = [new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Year, 9000, 'EUR')];
        $titles = function (array $found) use ($user, $offers): array {
            $repository = $this->createStub(SubscriptionRepository::class);
            $repository->method('findByUser')->willReturn($found);

            return array_column(new AccountSectionProvider($this->createStub(BasketRepository::class), $repository, $offers)->getAccountSections($user), 'title');
        };

        $this->assertSame(['label.my_orders'], $titles([]));
        $this->assertSame(['label.my_orders', 'label.my_subscriptions'], $titles($subscriptions));
    }
}
