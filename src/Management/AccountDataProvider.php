<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Management;

use c975L\ConfigBundle\Account\AccountDataProviderInterface;
use c975L\ConfigBundle\Contract\UserInterface;
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Repository\BasketRepository;
use c975L\PaymentBundle\Repository\SubscriptionRepository;

// The orders part of a member's data export (ConfigBundle's /account/export): every basket tied to the account, with what it holds and where it was sent, and its subscriptions
class AccountDataProvider implements AccountDataProviderInterface
{
    public function __construct(
        private readonly BasketRepository $basketRepository,
        private readonly SubscriptionRepository $subscriptionRepository,
    ) {
    }

    // Under "orders" and "subscriptions", newest first, each left out when the account holds none
    public function getAccountData(UserInterface $user): array
    {
        $baskets = $this->basketRepository->findBy(['user' => $user], ['creation' => 'DESC']);
        $subscriptions = $this->subscriptionRepository->findByUser($user);

        return array_filter([
            'orders' => array_map($this->order(...), $baskets),
            'subscriptions' => array_map($this->subscription(...), $subscriptions),
        ]);
    }

    // One subscription as the member reads it, its amount in the currency's minor unit
    /** @return array<string, mixed> */
    private function subscription(Subscription $subscription): array
    {
        return [
            'offer' => $subscription->getOffer(),
            'interval' => $subscription->getInterval()->value,
            'amount' => $subscription->getAmount(),
            'currency' => $subscription->getCurrency(),
            'status' => $subscription->getStatus()->value,
            'date' => $subscription->getCreation(),
            'startsAt' => $subscription->getStartsAt(),
            'periodEnd' => $subscription->getPeriodEnd(),
            'renewalStopped' => $subscription->isCancelAtPeriodEnd(),
            'withdrawalWaived' => $subscription->getWithdrawalWaived(),
            'email' => $subscription->getEmail(),
        ];
    }

    // One basket as the member reads it, amounts in the currency's minor unit as stored
    /** @return array<string, mixed> */
    private function order(Basket $basket): array
    {
        return [
            'number' => $basket->getNumber(),
            'status' => $basket->getStatus()->value,
            'date' => $basket->getCreation(),
            'total' => $basket->getTotal(),
            'currency' => $basket->getCurrency(),
            'items' => $basket->getItems(),
            'email' => $basket->getEmail(),
            'name' => $basket->getName(),
            'company' => $basket->getCompany(),
            'vatNumber' => $basket->getVatNumber(),
            'address' => $basket->getAddress(),
            'zip' => $basket->getZip(),
            'city' => $basket->getCity(),
            'country' => $basket->getCountry(),
        ];
    }
}
