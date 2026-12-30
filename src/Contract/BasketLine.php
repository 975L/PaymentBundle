<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// Single shape of a basket line and place upgrading old ones, needed for orders kept ten years and never rebuilt
final class BasketLine
{
    // Line schema version, bumped only for changes unreadable from data (renamed key, unit, meaning), 1 being the rewritten engine
    public const int VERSION = 1;

    // Marks a line as written in the current shape, which is what tells normalize() what it is looking at years later
    public static function stamp(array $line): array
    {
        $line['v'] = self::VERSION;

        return $line;
    }

    // Fills keys added over time with the defaults formerly assumed so old orders read unchanged, future migrations branching on 'v'
    public static function normalize(array $line): array
    {
        $line['totalVat'] ??= 0;
        // The age the line's item is meant for, as its provider wrote it ("18-"): what the checkout waits behind an age verification for (see Basket::getMinimumAge())
        $line['age'] ??= null;

        $line['item'] = ($line['item'] ?? []) + [
            'vat' => 0.0,
            'description' => '',
            'media' => null,
            'slug' => null,
            'limitedQuantity' => 0,
            'orderedQuantity' => 0,
        ];

        $line['parent'] = ($line['parent'] ?? []) + [
            'title' => '',
            'slug' => null,
            'image' => false,
        ];

        // "service", "file", "digital" and "requiresShipping" stay unset since Item:Type distinguishes a line naming them from one not
        return $line;
    }
}
