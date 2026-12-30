<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

// Optional credential check against the provider API, only from c975l:health-check:run since a dashboard must not block
interface VerifiableGatewayInterface
{
    // Asks the provider whether the configured keys authenticate
    /** @return string|null null when they do; the reason they do not otherwise, ready to be shown to an admin */
    public function verifyCredentials(): ?string;
}
