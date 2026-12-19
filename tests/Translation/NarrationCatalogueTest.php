<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Translation;

use c975L\ConfigBundle\Test\NarrationCatalogueTestCase;

// The bundle's narrations against its catalogues (see ConfigBundle's README, "NarrationCatalogueTestCase")
class NarrationCatalogueTest extends NarrationCatalogueTestCase
{
    // The bundle's root
    protected function bundleDirectory(): string
    {
        return \dirname(__DIR__, 2);
    }

    // The domain of the bundle's drawn texts
    protected function domain(): string
    {
        return 'payment';
    }
}
