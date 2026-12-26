<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Contract;

use c975L\PaymentBundle\Enum\SubscriptionInterval;

// What opening a subscription asks of a provider, in terms no provider owns: SubscriptionService builds it, a SubscriptionGatewayInterface maps it to its own API. $amount is in cents, VAT included; $metadata is what the provider hands back on every event of the subscription
final readonly class SubscriptionCheckoutRequest
{
    /** @param array<string, string> $metadata */
    public function __construct(
        public string $currency,
        public string $name,
        public int $amount,
        public SubscriptionInterval $interval,
        public string $successUrl,
        public string $cancelUrl,
        public string $email,
        public array $metadata,
        // When the first period starts and is charged, null for at once
        public ?\DateTimeImmutable $startsAt = null,
        // Whether that start may be later than a whole period away, which a provider may ask for otherwise (time already paid, not the right of withdrawal)
        public bool $prepaid = false,
    ) {
    }
}
