<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Security;

// Attribute a site voter answers to allow a subscription for its thing by reference, none allowed without a yes
final class SubscriptionReference
{
    public const string SUBSCRIBE = 'PAYMENT_SUBSCRIBE_FOR';

    // What names the thing paid for, kept to what a provider's metadata and a url take as it is
    public static function isValid(string $reference): bool
    {
        return 1 === preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,63}$/', $reference);
    }
}
