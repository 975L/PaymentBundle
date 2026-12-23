<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Service;

use c975L\PaymentBundle\Contract\SubscriptionCard;
use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\UiBundle\Contract\GalleryShowcaseProviderInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

// Shows this bundle's two block kinds in a block showcase (see UiBundle's GalleryShowcaseRegistry). Neither fits BlockFixtureProviderInterface: "payment_shipping" reads its rate from the configuration and "payment_subscription_offers" what the site sells, and a site running a showcase sells nothing, so both would render nothing at all. Rendered here instead, directly against the same templates, with sample amounts handed over
class GalleryShowcaseProvider implements GalleryShowcaseProviderInterface
{
    private const string TEMPLATE = '@c975LPayment/components/Basket/Shipping.html.twig';
    private const string OFFERS_TEMPLATE = '@c975LPayment/subscription/_offers.html.twig';

    // In cents, as every amount of this bundle
    private const int FREE_FROM = 5000;
    private const int FLAT_RATE = 490;
    private const array OFFERS = ['item-1' => [400, 4000], 'item-2' => [700, 7000]];

    public function __construct(
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
    ) {
    }

    // Each stands in for its own kind, so the showcase suppresses that kind's own empty preview card. One variant per sentence the shipping component can say, and the offers with and without a free one
    public function getShowcases(): array
    {
        return [
            $this->translator->trans('label.block_shipping', [], 'payment') => [
                'description' => $this->translator->trans('label.block_shipping_description', [], 'payment'),
                'kind' => 'payment_shipping',
                'variants' => [
                    'Seuil de gratuité' => $this->render(['free' => self::FREE_FROM]),
                    'Forfait' => $this->render(['shipping' => self::FLAT_RATE, 'free' => 0]),
                    'Livraison offerte' => $this->render(['shipping' => 0, 'free' => 0]),
                ],
            ],
            $this->translator->trans('label.block_subscription_offers', [], 'payment') => [
                'description' => $this->translator->trans('label.block_subscription_offers_description', [], 'payment'),
                'kind' => 'payment_subscription_offers',
                'wide' => true,
                'variants' => [
                    'Avec une offre gratuite' => $this->renderOffers('showcase-free', [new SubscriptionCard('free', 'Gratuit', features: ['Lorem ipsum', 'Dolor sit amet']), ...$this->sampleCards()]),
                    'Offres payantes seules' => $this->renderOffers('showcase-paid', $this->sampleCards()),
                ],
            ],
        ];
    }

    // Two offers, the second holding everything of the first
    /** @return list<SubscriptionCard> */
    private function sampleCards(): array
    {
        $cards = [];
        foreach (self::OFFERS as $id => [$monthly, $yearly]) {
            $name = 'Offre ' . (\count($cards) + 1);
            $cards[] = new SubscriptionCard($id, $name, new SubscriptionOffer($id, ['fr' => $name], $monthly, $yearly), 'Lorem ipsum dolor sit amet', ['Consectetur adipiscing', 'Sed do eiusmod'], $cards[0]->name ?? null, [] === $cards);
        }

        return $cards;
    }

    // Without the forms, nothing being sold there, and the buttons leading nowhere; the name keeps the switch of one variant apart from the other's
    /** @param list<SubscriptionCard> $cards */
    private function renderOffers(string $name, array $cards): string
    {
        return $this->twig->render(self::OFFERS_TEMPLATE, ['cards' => $cards, 'subscribe' => false, 'link' => '#', 'currency' => 'EUR', 'name' => $name]);
    }

    // The currency goes with the amounts, being read from the same unset configuration
    /**
     * @param array<string, int> $amounts
     */
    private function render(array $amounts): string
    {
        return $this->twig->render(self::TEMPLATE, $amounts + ['currency' => 'EUR']);
    }
}
