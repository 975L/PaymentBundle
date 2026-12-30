<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Twig;

use c975L\PaymentBundle\Contract\InAppStoreInterface;
use c975L\PaymentBundle\Registry\InAppStoreRegistry;
use Twig\Attribute\AsTwigFunction;

// Whether in-app purchases can be announced, needing store keys and not just an app identifier
class InAppStoreExtension
{
    public function __construct(private readonly InAppStoreRegistry $storeRegistry)
    {
    }

    // The slugs of the stores fully set up
    /** @return list<string> */
    #[AsTwigFunction('payment_in_app_stores')]
    public function stores(): array
    {
        return array_keys(array_filter($this->storeRegistry->all(), static fn (InAppStoreInterface $store): bool => $store->isConfigured()));
    }
}
