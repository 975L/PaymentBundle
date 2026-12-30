<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

// Browser timezone kept in session for printed dates, here because basket.js sends it and this bundle's templates read it
class TimezoneController extends AbstractController
{
    #[Route(
        '/set-timezone',
        name: 'set_timezone',
        methods: ['POST']
    )]
    public function setTimezone(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        // Only a known identifier is kept, a poisoned session otherwise breaking every page that prints an hour until it is emptied
        $timezone = \is_string($data['timezone'] ?? null) && \in_array($data['timezone'], \DateTimeZone::listIdentifiers(), true) ? $data['timezone'] : 'Europe/Paris';

        // Stores in session
        $request->getSession()->set('user_timezone', $timezone);

        return new JsonResponse(['success' => true]);
    }
}
