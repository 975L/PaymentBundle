<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Management;

use c975L\ConfigBundle\Entity\HealthCheckResult;
use c975L\ConfigBundle\Management\HealthCheckProviderInterface;
use c975L\PaymentBundle\Contract\PaymentGatewayInterface;
use c975L\PaymentBundle\Contract\VerifiableGatewayInterface;
use c975L\PaymentBundle\Registry\PaymentGatewayRegistry;
use c975L\PaymentBundle\Service\PaymentTestModeInterface;

// Checks offered providers' keys really authenticate, only from c975l:health-check:run as dashboard pages must not block
class GatewayHealthCheckProvider implements HealthCheckProviderInterface
{
    public const string KIND = 'payment-gateway';

    public function __construct(
        private readonly PaymentGatewayRegistry $paymentGatewayRegistry,
        private readonly PaymentTestModeInterface $paymentTestMode,
    ) {
    }

    public function getKind(): string
    {
        return self::KIND;
    }

    public function runChecks(): array
    {
        $mode = $this->paymentTestMode->isEnabled() ? 'test' : 'live';

        // One row per offered provider, not only the default, a shop offering none being simply not selling
        $results = [];
        foreach ($this->paymentGatewayRegistry->getOffered() as $slug => $gateway) {
            $results[] = $this->check($slug, $gateway, $mode);
        }

        return $results;
    }

    private function check(string $slug, PaymentGatewayInterface $gateway, string $mode): array
    {
        $label = $slug . ' (' . $mode . ')';

        // A provider that cannot be asked is reported as unchecked rather than left out, so the dashboard says why nothing is known about it
        if (!$gateway instanceof VerifiableGatewayInterface) {
            return [
                'url' => $slug,
                'label' => $label,
                'status' => HealthCheckResult::STATUS_SKIPPED,
                'summary' => 'This provider offers no way to verify its credentials',
            ];
        }

        $error = $gateway->verifyCredentials();

        return [
            'url' => $slug,
            'label' => $label,
            'status' => null === $error ? HealthCheckResult::STATUS_OK : HealthCheckResult::STATUS_ERROR,
            'summary' => $error ?? 'The ' . $mode . ' keys authenticate',
            'details' => ['gateway' => $slug, 'mode' => $mode],
        ];
    }
}
