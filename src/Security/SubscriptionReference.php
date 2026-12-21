<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Security;

// The attribute a site's voter answers to let a member take a subscription out for one of its things (a family, a workspace...), the reference posted being its subject: with no voter saying yes, none is ever taken out for a reference
final class SubscriptionReference
{
    public const string SUBSCRIBE = 'PAYMENT_SUBSCRIBE_FOR';
}
