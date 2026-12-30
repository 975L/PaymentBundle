<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\EventSubscriber;

use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Enum\BasketStatus;
use c975L\PaymentBundle\Repository\BasketRepository;
use c975L\PaymentBundle\Service\BasketRetentionService;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;

// Restores a lost basket from the recovery cookie then the account, only re-seating the id in session, cookie synced on response
class BasketRecoverySubscriber
{
    public const COOKIE_NAME = 'basket_recovery';

    public function __construct(
        private readonly BasketRepository $basketRepository,
        private readonly TokenStorageInterface $tokenStorage,
    ) {
    }

    // Re-seats the visitor's basket in the session when it names none, at the default priority so the firewall (8) has named the user by then
    #[AsEventListener(event: KernelEvents::REQUEST)]
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if (!$request->hasSession()) {
            return;
        }

        $token = $request->cookies->get(self::COOKIE_NAME);
        $user = $this->getUser();

        // Checked before touching the session, which would set a cookie on every anonymous page and break caching
        if (null === $token && null === $user) {
            return;
        }

        $session = $request->getSession();
        if (null !== $session->get('basket')) {
            return;
        }

        $basket = $this->findByCookie($token, $user) ?? $this->findByUser($user);
        if (null !== $basket) {
            $session->set('basket', $basket->getId());
        }
    }

    // Writes the recovery cookie of the basket the session holds, or takes it away
    #[AsEventListener(event: KernelEvents::RESPONSE)]
    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        // A request with no session - the payment provider's webhook - had no chance to recover anything, so it is in no position to say a cookie is stale either
        if (!$request->hasSession()) {
            return;
        }

        $basket = $this->getSessionBasket($request);
        $token = $request->cookies->get(self::COOKIE_NAME);

        if (null !== $basket && BasketStatus::New === $basket->getStatus() && null !== $basket->getRecoveryToken()) {
            // Cookie set on every response so it lasts from the last visit as long as the basket from its last change
            $event->getResponse()->headers->setCookie($this->createCookie($request, $basket->getRecoveryToken()));

            return;
        }

        // No open basket left: the order went through, the customer emptied it, or the purge took the row away - and the cookie goes with it rather than naming something that is no longer theirs to come back to
        if (null !== $token) {
            $event->getResponse()->headers->clearCookie(self::COOKIE_NAME, '/', null, $request->isSecure(), true, Cookie::SAMESITE_LAX);
        }
    }

    // The basket the cookie names, if it is one this visitor may be handed
    private function findByCookie(?string $token, ?UserInterface $user): ?Basket
    {
        if (null === $token) {
            return null;
        }

        $basket = $this->basketRepository->findRecoverable($token);

        // An owned basket is restored only to its owner, so a leftover cookie on a shared computer opens nothing
        if (null === $basket || (null !== $basket->getUser() && $basket->getUser() !== $user)) {
            return null;
        }

        return $basket;
    }

    // The basket the customer's account carries, for a cookie cleared or a browser they have never shopped on
    private function findByUser(?UserInterface $user): ?Basket
    {
        return null === $user ? null : $this->basketRepository->findLastOpenByUser($user);
    }

    // The basket the session names as this request leaves, read from the database so a row removed along the way reads as gone
    private function getSessionBasket(Request $request): ?Basket
    {
        $session = $request->getSession();
        if (!$session->isStarted()) {
            return null;
        }

        $id = $session->get('basket');

        return null === $id ? null : $this->basketRepository->find($id);
    }

    // Kept out of JavaScript's reach and, by Symfony's own default, sent on same-site requests only: it names a basket carrying what the customer is about to buy
    private function createCookie(Request $request, string $token): Cookie
    {
        // Kept for the very window the purge works to, so the visitor is never sent back to a basket it has already taken away
        $expires = new \DateTimeImmutable('+' . BasketRetentionService::UNVALIDATED_DAYS . ' days');

        return new Cookie(
            name: self::COOKIE_NAME,
            value: $token,
            expire: $expires,
            secure: $request->isSecure(),
            httpOnly: true,
        );
    }

    // Gets user
    private function getUser(): ?UserInterface
    {
        $token = $this->tokenStorage->getToken();

        return $token?->getUser();
    }
}
