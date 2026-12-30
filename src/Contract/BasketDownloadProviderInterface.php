<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

use c975L\PaymentBundle\Entity\Basket;

// Implemented by file-selling bundles for re-download from the customer area, tagged "payment.basket_download_provider"
interface BasketDownloadProviderInterface
{
    // Downloadable files for a paid, ownership-checked basket, [] if none of its kind, never minting links as the page is reread later
    /** @return list<array{title: string, url: string, size: ?int, expiresAt: ?\DateTimeInterface}> "url" being ready to render as it is, "expiresAt" what the page tells the buyer */
    public function getDownloads(Basket $basket): array;
}
