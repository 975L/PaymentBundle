<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// Card visual handed over by the selling bundle (see ShopBundle's ProductBasketItemProvider), copied at issuance (GiftCardService::issue()) to survive withdrawal
readonly class GiftCardDesign
{
    public function __construct(
        // The picture of the recto, as an asset path the page can render as it stands - the very string the basket already carries for the article it was sold as
        public ?string $image = null,
        // The words printed beside the picture and the amount, i.e. what makes it a birthday card rather than a voucher
        public ?string $text = null,
        // Whether the code is under a scratch panel, in which case it is not in the page until rubbed off (GiftCardController::reveal())
        public bool $scratch = true,
    ) {
    }
}
