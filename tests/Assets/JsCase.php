<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Assets;

use c975L\UiBundle\Testing\JsCase as UiJsCase;

// Declares where this bundle's assets are, for the JavaScript test harness shipped by UiBundle
/**
 * @author Laurent Marquet <laurent.marquet@laposte.net>
 * @copyright 2026 975L <contact@975l.com>
 */
abstract class JsCase extends UiJsCase
{
    protected function bundleRoot(): string
    {
        return \dirname(__DIR__, 2);
    }
}
