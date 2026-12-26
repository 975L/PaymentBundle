<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Event;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Enum\SubscriptionInterval;

// Dispatched before the checkout of a subscription opens, for a site that already sold time on what it pays for: the subscription then starts, and is first charged, when that time ends. A listener throwing an \InvalidArgumentException refuses the subscription
final class SubscriptionOpeningEvent
{
    private ?\DateTimeImmutable $startsAt = null;

    public function __construct(
        public readonly UserInterface $user,
        public readonly SubscriptionOffer $offer,
        public readonly SubscriptionInterval $interval,
        public readonly ?string $reference,
    ) {
    }

    // Puts the start off to that day, the latest one asked winning
    public function startAt(\DateTimeImmutable $startsAt): void
    {
        $this->startsAt = null === $this->startsAt ? $startsAt : max($this->startsAt, $startsAt);
    }

    // The start asked for, null when nothing puts it off
    public function getStartsAt(): ?\DateTimeImmutable
    {
        return $this->startsAt;
    }
}
