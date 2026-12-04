<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Management;

use c975L\ConfigBundle\Management\MenuProviderInterface;
use c975L\PaymentBundle\Controller\Management\AuthorStatementController;
use c975L\PaymentBundle\Controller\Management\BasketCrudController;
use c975L\PaymentBundle\Controller\Management\DiscountCrudController;
use c975L\PaymentBundle\Controller\Management\GiftCardCrudController;
use c975L\PaymentBundle\Controller\Management\PaymentCrudController;
use c975L\PaymentBundle\Controller\Management\ShippingZoneCrudController;
use c975L\PaymentBundle\Controller\Management\StorePurchaseCrudController;
use c975L\PaymentBundle\Controller\Management\SubscriptionCrudController;
use c975L\PaymentBundle\Registry\AuthorStatementProviderRegistry;
use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;
use c975L\PaymentBundle\Security\AuthorStatementVoter;

class MenuProvider implements MenuProviderInterface
{
    public function __construct(
        private readonly SubscriptionOfferRegistry $offerRegistry,
        private readonly AuthorStatementProviderRegistry $authorStatementRegistry,
    ) {
    }

    public function getMenuSection(): array
    {
        return [
            'label' => 'label.payment',
            'translation_domain' => 'payment',
            'icon' => 'fas fa-credit-card',
        ];
    }

    public function getMenus(): array
    {
        return [
            'basket' => [
                'controller' => BasketCrudController::class,
                // Lists what happened rather than what an admin makes: empty, it is no feature left unused (see UnusedFeatureBuilder)
                'creatable' => false,
                'label' => 'label.baskets',
                'narration' => 'narration.baskets',
                'translation_domain' => 'payment',
                'icon' => 'fas fa-basket-shopping',
                'description' => 'label.info_basket',
            ],
            'payment' => [
                'controller' => PaymentCrudController::class,
                // Lists what happened rather than what an admin makes: empty, it is no feature left unused (see UnusedFeatureBuilder)
                'creatable' => false,
                'label' => 'label.payments',
                'narration' => 'narration.payments',
                'translation_domain' => 'payment',
                'icon' => 'fas fa-money-bill-wave',
                'description' => 'label.info_payment',
            ],
            'store_purchase' => [
                'controller' => StorePurchaseCrudController::class,
                // Written by the stores rather than made by an admin: empty, it is no feature left unused (see UnusedFeatureBuilder)
                'creatable' => false,
                'label' => 'label.store_purchases',
                'narration' => 'narration.store_purchases',
                'translation_domain' => 'payment',
                'icon' => 'fas fa-mobile-screen-button',
                'description' => 'label.info_store_purchase',
            ],
        ] + $this->subscriptionMenu() + [
            'discount' => [
                'controller' => DiscountCrudController::class,
                'label' => 'label.discounts',
                'narration' => 'narration.discounts',
                'translation_domain' => 'payment',
                'icon' => 'fas fa-tags',
                'description' => 'label.info_discount',
            ],
            'shipping_zone' => [
                'controller' => ShippingZoneCrudController::class,
                'label' => 'label.shipping_zones',
                'narration' => 'narration.shipping_zones',
                'translation_domain' => 'payment',
                'icon' => 'fas fa-truck',
                'description' => 'label.info_shipping_zone',
            ],
            'gift_card' => [
                'controller' => GiftCardCrudController::class,
                'label' => 'label.gift_cards',
                'narration' => 'narration.gift_cards',
                'translation_domain' => 'payment',
                'icon' => 'fas fa-gift',
                'description' => 'label.info_gift_card',
            ],
        ];
    }

    // The members' subscriptions, on a site selling any: the others' sidebar stays as it was
    /** @return array<string, array<string, mixed>> */
    private function subscriptionMenu(): array
    {
        if ($this->offerRegistry->isEmpty()) {
            return [];
        }

        return [
            'subscription' => [
                'controller' => SubscriptionCrudController::class,
                // Written by the provider rather than made by an admin: empty, it is no feature left unused (see UnusedFeatureBuilder)
                'creatable' => false,
                'label' => 'label.subscriptions',
                'narration' => 'narration.subscriptions',
                'translation_domain' => 'payment',
                'icon' => 'fas fa-arrows-rotate',
                'description' => 'label.info_subscription',
            ],
        ];
    }

    // The author statement, a screen of its own drawn in this section, on a site selling works of authors: opened to the staff and to the authors, who read their own lines
    public function getLinks(): array
    {
        if ($this->authorStatementRegistry->isEmpty()) {
            return [];
        }

        return [
            'payment_author_statement' => [
                'name' => AuthorStatementController::ROUTE,
                'label' => 'label.author_statement',
                'narration' => 'narration.author_statement',
                'translation_domain' => 'payment',
                'icon' => 'fas fa-file-invoice',
                'role' => AuthorStatementVoter::READ,
                'description' => 'label.info_author_statement',
            ],
        ];
    }
}
