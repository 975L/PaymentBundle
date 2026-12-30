<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Service;

// The same, carrying a file: what tells BasketService the article is downloaded rather than shipped
class DownloadableItem extends AddableItem
{
    public function getFile(): object
    {
        return new DownloadableFile();
    }
}
