<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\EventSubscriber;

use c975L\ConfigBundle\Service\CspFormAction;
use c975L\PaymentBundle\Registry\PaymentGatewayRegistry;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

// Adds every offered checkout to "form-action", checked over the whole redirect chain, following the back office config
class CheckoutCspSubscriber
{
    public function __construct(
        private readonly PaymentGatewayRegistry $gatewayRegistry,
    ) {
    }

    // Behind everything that writes a policy: NelmioSecurityBundle's own listener sits at 0, and the WebProfiler rebuilds the header from its directives at -128
    #[AsEventListener(event: KernelEvents::RESPONSE, priority: -1000)]
    public function onKernelResponse(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        if (!$event->isMainRequest() || !CspFormAction::hasPolicy($response)) {
            return;
        }

        // All offered providers, not only the default, since a missing host would lose the customer at payment
        $domains = [];
        foreach ($this->gatewayRegistry->getOffered() as $gateway) {
            $domains = array_merge($domains, $gateway->getCheckoutDomains());
        }

        CspFormAction::widen($response, array_values(array_unique($domains)));
    }
}
