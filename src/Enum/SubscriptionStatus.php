<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Enum;

// Where a subscription stands as its provider says it, reduced to what the site decides on: whether it still opens what it sells
enum SubscriptionStatus: string
{
    // Opened at checkout, the first charge not through yet
    case Incomplete = 'incomplete';
    case Active = 'active';
    case Trialing = 'trialing';
    // A renewal failed and is being retried: access is kept while the provider retries, as the customer has not stopped paying
    case PastDue = 'past_due';
    // The retries ran out, or the first charge never went through
    case Unpaid = 'unpaid';
    case Paused = 'paused';
    case Canceled = 'canceled';

    // A status no case names is read as one that opens nothing, a provider's new state never granting what it was not meant to
    public static function fromGateway(string $status): self
    {
        return match ($status) {
            'incomplete_expired' => self::Canceled,
            default => self::tryFrom($status) ?? self::Incomplete,
        };
    }

    // Whether the subscription opens what it sells today
    public function grantsAccess(): bool
    {
        return \in_array($this, [self::Active, self::Trialing, self::PastDue], true);
    }
}
