<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Service;

use c975L\UiBundle\Contract\BlockCacheTagProviderInterface;
use c975L\UiBundle\Entity\Block;

// Delivery block cached under its own tag, dropped by PaymentCacheInvalidationListener on grid or setting saves
class PaymentBlockCacheTagProvider implements BlockCacheTagProviderInterface
{
    public function getCacheTagResolvers(): array
    {
        return [
            'payment_shipping' => static fn (Block $block): array => [PaymentBlockCacheInvalidator::CACHE_TAG_SHIPPING],
        ];
    }
}
