<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Service;

// A catalogue entry as the refresh reads it: an id and a price, which is all BasketService ever asks an item for
class RefreshableItem
{
    public function __construct(
        private readonly int | string $id,
        private readonly int $price,
        public readonly string $title,
    ) {
    }

    public function getId(): int | string
    {
        return $this->id;
    }

    public function getPrice(): int
    {
        return $this->price;
    }
}
