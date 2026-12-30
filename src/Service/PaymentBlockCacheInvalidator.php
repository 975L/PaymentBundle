<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Service;

use Symfony\Contracts\Cache\TagAwareCacheInterface;

// Cache tag of the delivery block, as UiBundle's listener ignores grid and setting changes
class PaymentBlockCacheInvalidator
{
    public const string CACHE_TAG_SHIPPING = 'payment_shipping';

    public function __construct(private readonly TagAwareCacheInterface $cache)
    {
    }

    public function invalidateShipping(): void
    {
        $this->cache->invalidateTags([self::CACHE_TAG_SHIPPING]);
    }
}
