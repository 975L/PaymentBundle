<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\EventSubscriber;

use c975L\PaymentBundle\Repository\BasketRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

// Attaches past guest orders on login to the account, only for proven addresses (isEnabled()) lest orders reach strangers
class BasketAccountLinkSubscriber
{
    // The logger is optional: an app without Monolog leaves it null and everything else works the same
    public function __construct(
        private readonly BasketRepository $basketRepository,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    #[AsEventListener(event: LoginSuccessEvent::class)]
    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();

        // isEnabled() is the app's own (see ConfigBundle's scaffolded User), declared by no Symfony interface - an entity without it is read as proved, since nothing refuses its login either
        if (method_exists($user, 'isEnabled') && true !== $user->isEnabled()) {
            return;
        }

        $attached = $this->basketRepository->attachOrphansTo($user, $user->getUserIdentifier());

        if ($attached > 0) {
            $this->logger?->info(sprintf('%d order(s) placed as a guest were attached to "%s" on login.', $attached, $user->getUserIdentifier()));
        }
    }
}
