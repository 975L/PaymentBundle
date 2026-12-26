<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Controller;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\ConfigBundle\Service\LocalizedRouteNegotiator;
use c975L\ConfigBundle\Service\SiteLocales;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;
use c975L\PaymentBundle\Repository\SubscriptionRepository;
use c975L\PaymentBundle\Security\SubscriptionReference;
use c975L\PaymentBundle\Service\SubscriptionService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

// A member's subscriptions: taking one out from the form a site places beside its offers (see @c975LPayment/subscription/_subscribe_form.html.twig), and on their own page reading them, stopping the renewal in one click and reaching the provider's page for their card. Answered 404 on a site selling none
#[IsGranted('IS_AUTHENTICATED_FULLY')]
class SubscriptionController extends AbstractController
{
    public function __construct(
        private readonly SubscriptionService $subscriptionService,
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly SubscriptionOfferRegistry $offerRegistry,
        private readonly LocalizedRouteNegotiator $negotiator,
        private readonly SiteLocales $siteLocales,
        private readonly LoggerInterface $logger,
        private readonly TranslatorInterface $translator,
    ) {
    }

    // SUBSCRIBE - the member is sent to the provider's checkout, starting at once with the waiver of the right of withdrawal ticked, once that right has run out without it
    #[Route('/payment/subscription/{offer}/{interval}', name: 'payment_subscribe', requirements: ['offer' => '[a-z0-9][a-z0-9_-]{0,63}', 'interval' => 'month|year'], methods: ['POST'])]
    public function subscribe(string $offer, string $interval, Request $request): Response
    {
        $this->guardAvailable();
        $back = $this->back($request);

        if (!$this->isCsrfTokenValid('payment_subscribe', (string) $request->request->get('_token'))) {
            return $this->refuse($back, 'flash.subscription_expired');
        }

        // A subscription for one of the site's things is taken out only by whom its voter lets
        $reference = trim($request->request->getString('reference')) ?: null;
        if (null !== $reference && !$this->isGranted(SubscriptionReference::SUBSCRIBE, $reference)) {
            return $this->refuse($back, 'flash.subscription_not_available');
        }

        try {
            return new RedirectResponse($this->subscriptionService->subscribe(
                $this->member(),
                (string) $this->member()->getUserIdentifier(),
                $offer,
                SubscriptionInterval::from($interval),
                $request->getLocale(),
                $this->generateUrl('customer_subscriptions', ['subscribed' => 1], UrlGeneratorInterface::ABSOLUTE_URL),
                $back,
                $reference,
                null !== $reference ? trim($request->request->getString('reference_label')) : null,
                $request->request->getBoolean('withdrawal_waiver'),
            ));
        } catch (\InvalidArgumentException) {
            return $this->refuse($back, 'flash.subscription_not_available');
        } catch (\Throwable $exception) {
            $this->logger->error('Subscription checkout could not be opened', ['offer' => $offer, 'error' => $exception->getMessage()]);

            return $this->refuse($back, 'flash.subscription_not_available');
        }
    }

    // MY SUBSCRIPTIONS - in every language the site declares, as the order history is
    #[Route('/{_locale}/account/subscriptions', name: 'customer_subscriptions_localized', requirements: ['_locale' => '%c975l_config.locales_pattern%'], methods: ['GET'])]
    #[Route('/account/subscriptions', name: 'customer_subscriptions', methods: ['GET'])]
    public function subscriptions(Request $request): Response
    {
        $this->guardAvailable();

        // Back from the checkout: confirmed with the provider now, then shown on a url that asks it nothing more when reloaded
        if ($request->query->has('session_id')) {
            $this->subscriptionService->confirmReturn($request, $this->member());

            return $this->redirectToRoute('customer_subscriptions', ['subscribed' => 1]);
        }

        $askedLanguage = $this->negotiator->redirectToAskedLanguage($request, $this->siteLocales->all(), 'customer_subscriptions');
        if (null !== $askedLanguage) {
            return $this->negotiator->vary($request, $askedLanguage);
        }

        return $this->negotiator->vary($request, $this->render('@c975LPayment/customer/subscriptions.html.twig', [
            'subscriptions' => $this->subscriptionRepository->findByUser($this->member()),
            'offers' => $this->offerRegistry->all(),
            // Back from the checkout: the provider's confirmation is on its way, the page says so rather than showing nothing yet
            'subscribed' => $request->query->getBoolean('subscribed'),
        ]));
    }

    // STOP THE RENEWAL - one click from the member's page (art. L 215-1-1 of the French consumer code), the period paid staying open
    #[Route('/account/subscriptions/{id}/cancel', name: 'customer_subscription_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(int $id, Request $request): Response
    {
        $subscription = $this->owned($id, $request, 'customer_subscription_cancel');

        // Read before it ends: nothing was charged of one not started
        $message = $subscription->isWaiting() ? 'flash.subscription_withdrawn' : 'flash.subscription_canceled';

        try {
            $this->subscriptionService->cancel($subscription);
            $this->flash('success', $message);
        } catch (\Throwable $exception) {
            $this->logger->error('Subscription could not be canceled', ['id' => $subscription->getGatewaySubscriptionId(), 'error' => $exception->getMessage()]);
            $this->flash('danger', 'flash.subscription_cancel_failed');
        }

        return $this->redirectToRoute('customer_subscriptions');
    }

    // CHANGE - to another offer or period: what it charges now shown first, then the waiver ticked again and the subscription moved at once
    #[Route('/account/subscriptions/{id}/change/{offer}/{interval}', name: 'customer_subscription_change', requirements: ['id' => '\d+', 'offer' => '[a-z0-9][a-z0-9_-]{0,63}', 'interval' => 'month|year'], methods: ['GET', 'POST'])]
    public function change(int $id, string $offer, string $interval, Request $request): Response
    {
        $subscription = $this->ownSubscription($id);
        $period = SubscriptionInterval::from($interval);

        try {
            if (!$request->isMethod('POST')) {
                return $this->render('@c975LPayment/subscription/change.html.twig', [
                    'subscription' => $subscription,
                    'current' => $this->offerRegistry->get($subscription->getOffer()),
                    'due' => $this->subscriptionService->previewChange($subscription, $offer, $period),
                    'offer' => $this->offerRegistry->get($offer),
                    'interval' => $period,
                    // Time already paid is moved along, nothing being charged before that day
                    'chargeAt' => $this->subscriptionService->changeDate($subscription, $offer, $period),
                ]);
            }

            $refusal = $this->changeRefusal($id, $request);
            if (null !== $refusal) {
                $this->flash('danger', $refusal);

                return $this->redirectToRoute('customer_subscription_change', ['id' => $id, 'offer' => $offer, 'interval' => $interval]);
            }

            $this->subscriptionService->change($subscription, $offer, $period);
            $this->flash('success', 'flash.subscription_changed');
        } catch (\InvalidArgumentException) {
            $this->flash('danger', 'flash.subscription_not_available');
        } catch (\Throwable $exception) {
            $this->logger->error('Subscription could not be changed', ['id' => $subscription->getGatewaySubscriptionId(), 'offer' => $offer, 'error' => $exception->getMessage()]);
            $this->flash('danger', 'flash.subscription_change_failed');
        }

        return $this->redirectToRoute('customer_subscriptions');
    }

    // THE PROVIDER'S PAGE - the card and the past charges, back here afterwards
    #[Route('/account/subscriptions/{id}/manage', name: 'customer_subscription_manage', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function manage(int $id, Request $request): Response
    {
        $subscription = $this->owned($id, $request, 'customer_subscription_manage');

        try {
            return new RedirectResponse($this->subscriptionService->portalUrl($subscription, $this->generateUrl('customer_subscriptions', [], UrlGeneratorInterface::ABSOLUTE_URL)));
        } catch (\Throwable $exception) {
            $this->logger->error('Subscription portal could not be opened', ['id' => $subscription->getGatewaySubscriptionId(), 'error' => $exception->getMessage()]);
            $this->flash('danger', 'flash.subscription_manage_failed');

            return $this->redirectToRoute('customer_subscriptions');
        }
    }

    // A site selling no subscription has none of these pages
    private function guardAvailable(): void
    {
        if ($this->offerRegistry->isEmpty()) {
            throw new NotFoundHttpException();
        }
    }

    // One of the member's own subscriptions, its form's token checked
    private function owned(int $id, Request $request, string $tokenId): Subscription
    {
        $subscription = $this->ownSubscription($id);
        if (!$this->isCsrfTokenValid($tokenId . '_' . $id, (string) $request->request->get('_token'))) {
            throw new NotFoundHttpException();
        }

        return $subscription;
    }

    // One of the member's own subscriptions taken out on the site: another's, or one a store alone stops, is answered as missing
    private function ownSubscription(int $id): Subscription
    {
        $this->guardAvailable();
        $subscription = $this->subscriptionRepository->find($id);
        if (!$subscription instanceof Subscription || $subscription->getUser() !== $this->member() || $this->subscriptionService->isFromStore($subscription)) {
            throw new NotFoundHttpException();
        }

        return $subscription;
    }

    // Why a change posted goes no further, null when it may: the form expired, or the waiver not ticked
    private function changeRefusal(int $id, Request $request): ?string
    {
        return match (true) {
            !$this->isCsrfTokenValid('customer_subscription_change_' . $id, (string) $request->request->get('_token')) => 'flash.subscription_expired',
            !$request->request->getBoolean('withdrawal_waiver') => 'flash.subscription_waiver_required',
            default => null,
        };
    }

    private function member(): UserInterface
    {
        $user = $this->getUser();
        if (!$user instanceof UserInterface) {
            throw new NotFoundHttpException();
        }

        return $user;
    }

    // The page the form was posted from, this site's own only, where a refusal sends the member back
    private function back(Request $request): string
    {
        $referer = (string) $request->headers->get('referer');

        return str_starts_with($referer, $request->getSchemeAndHttpHost() . '/') ? $referer : $this->generateUrl('customer_subscriptions', [], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    private function refuse(string $back, string $message): Response
    {
        $this->flash('danger', $message);

        return new RedirectResponse($back);
    }

    // A flash translated here, the layout printing it as it is
    private function flash(string $type, string $key): void
    {
        $this->addFlash($type, $this->translator->trans($key, [], 'payment'));
    }
}
