<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Service;

use c975L\ConfigBundle\Service\ConfigServiceInterface;

// A setting rather than detecting "test" in keys, which could turn a live shop into a rehearsal or charge nobody
class PaymentTestMode implements PaymentTestModeInterface
{
    public function __construct(
        private readonly ConfigServiceInterface $configService,
    ) {
    }

    public function isEnabled(): bool
    {
        return (bool) $this->configService->get('payment-test-mode');
    }
}
