<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Registry;

use c975L\PaymentBundle\Contract\AccountBasketItemProviderInterface;
use c975L\PaymentBundle\Contract\BasketItemProviderInterface;
use c975L\PaymentBundle\Contract\CatalogueBasketItemProviderInterface;
use c975L\PaymentBundle\Contract\ShippingBasketItemProviderInterface;

class BasketItemProviderRegistry
{
    /** @var array<string, BasketItemProviderInterface>|null */
    private ?array $indexed = null;

    // The providers are only read on first use, so one of them may depend on a service that needs this registry (BasketService, SubscriptionCheckerInterface) without a circular construction
    /** @param iterable<BasketItemProviderInterface> $providers */
    public function __construct(
        private readonly iterable $providers,
    ) {
    }

    public function get(string $kind): BasketItemProviderInterface
    {
        if (!isset($this->providers()[$kind])) {
            throw new \InvalidArgumentException(sprintf('No BasketItemProviderInterface registered for kind "%s"', $kind));
        }

        return $this->providers()[$kind];
    }

    public function has(string $kind): bool
    {
        return isset($this->providers()[$kind]);
    }

    // The listing the basket sends the customer back to, taken from the first provider that has one - null when nothing installed sells out of a catalogue (see CatalogueBasketItemProviderInterface)
    public function getCatalogueUrl(): ?string
    {
        foreach ($this->providers() as $provider) {
            if ($provider instanceof CatalogueBasketItemProviderInterface && null !== $url = $provider->getCatalogueUrl()) {
                return $url;
            }
        }

        return null;
    }

    // Whether anything installed currently sells what is posted (see ShippingBasketItemProviderInterface)
    public function shipsParcels(): bool
    {
        return array_any(
            $this->providers(),
            static fn (BasketItemProviderInterface $provider): bool => $provider instanceof ShippingBasketItemProviderInterface && $provider->shipsParcels(),
        );
    }

    // Whether one of these kinds is sold to an account only, the checkout then asking an anonymous visitor to sign in first (see AccountBasketItemProviderInterface)
    /** @param iterable<string> $kinds */
    public function requiresAccount(iterable $kinds): bool
    {
        foreach ($kinds as $kind) {
            if (($this->providers()[$kind] ?? null) instanceof AccountBasketItemProviderInterface) {
                return true;
            }
        }

        return false;
    }

    /** @return string[] */
    public function getKinds(): array
    {
        return array_keys($this->providers());
    }

    // The providers keyed on their kind, indexed once
    /** @return array<string, BasketItemProviderInterface> */
    private function providers(): array
    {
        if (null === $this->indexed) {
            $this->indexed = [];
            foreach ($this->providers as $provider) {
                $this->indexed[$provider->getKind()] = $provider;
            }
        }

        return $this->indexed;
    }
}
