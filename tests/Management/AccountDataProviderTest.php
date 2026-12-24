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
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\BasketStatus;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Management\AccountDataProvider;
use c975L\PaymentBundle\Repository\BasketRepository;
use c975L\PaymentBundle\Repository\SubscriptionRepository;
use PHPUnit\Framework\TestCase;

class AccountDataProviderTest extends TestCase
{
    // Each basket of the account, with what it holds and where it went
    public function testExportsTheBasketsOfTheAccount(): void
    {
        $basket = new Basket()->setNumber('2026-000123')->setStatus(BasketStatus::Paid)->setCurrency('EUR')->setName('Laurent')->setCity('Annecy');
        $basket->setTotal(4500);

        $data = $this->provider([$basket])->getAccountData($this->createStub(UserInterface::class));

        $this->assertSame('2026-000123', $data['orders'][0]['number']);
        $this->assertSame(4500, $data['orders'][0]['total']);
        $this->assertSame('Annecy', $data['orders'][0]['city']);
    }

    // No basket, no "orders" key: the export says nothing it does not hold
    public function testNothingWithoutBaskets(): void
    {
        $this->assertSame([], $this->provider([])->getAccountData($this->createStub(UserInterface::class)));
    }

    // A subscription not started yet is exported with its start
    public function testTheStartOfASubscriptionIsExported(): void
    {
        $start = new \DateTimeImmutable('+14 days');
        $subscription = new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Month, 900, 'EUR')->setStartsAt($start);
        $data = $this->provider([], [$subscription])->getAccountData($this->createStub(UserInterface::class));

        $this->assertSame($start, $data['subscriptions'][0]['startsAt']);
    }

    /**
     * @param list<Basket>       $baskets
     * @param list<Subscription> $subscriptions
     */
    private function provider(array $baskets, array $subscriptions = []): AccountDataProvider
    {
        $repository = $this->createStub(BasketRepository::class);
        $repository->method('findBy')->willReturn($baskets);

        $subscriptionRepository = $this->createStub(SubscriptionRepository::class);
        $subscriptionRepository->method('findByUser')->willReturn($subscriptions);

        return new AccountDataProvider($repository, $subscriptionRepository);
    }
}
