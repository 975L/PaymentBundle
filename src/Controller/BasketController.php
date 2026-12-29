<?php

/*
 * (c) 2025: 975L <contact@975l.com>
 * (c) 2025: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Controller;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\ConfigBundle\Service\LocalizedRouteNegotiator;
use c975L\ConfigBundle\Service\SiteLocales;
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Enum\BasketStatus;
use c975L\PaymentBundle\Exception\BasketNotOrderableException;
use c975L\PaymentBundle\Exception\PaymentUnavailableException;
use c975L\PaymentBundle\Registry\BasketDownloadRegistry;
use c975L\PaymentBundle\Registry\BasketItemProviderRegistry;
use c975L\PaymentBundle\Registry\BasketRecommendationRegistry;
use c975L\PaymentBundle\Repository\BasketRepository;
use c975L\PaymentBundle\Service\BasketServiceInterface;
use c975L\PaymentBundle\Service\InvoiceService;
use c975L\UiBundle\Service\AgeVerifier;
use c975L\UiBundle\Service\RateLimiterGuard;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Attribute\Lock;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Main Controller class.
 *
 * @author Laurent Marquet <laurent.marquet@laposte.net>
 * @copyright 2024 975L <contact@975l.com>
 */
class BasketController extends AbstractController
{
    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly BasketServiceInterface $basketService,
        private readonly BasketRecommendationRegistry $recommendationRegistry,
        private readonly BasketDownloadRegistry $basketDownloadRegistry,
        private readonly TranslatorInterface $translator,
        private readonly InvoiceService $invoiceService,
        private readonly LocalizedRouteNegotiator $negotiator,
        private readonly SiteLocales $siteLocales,
        private readonly BasketItemProviderRegistry $itemProviderRegistry,
        private readonly AgeVerifier $ageVerifier,
        private readonly RateLimiterGuard $rateLimiterGuard,
        private readonly ?RateLimiterFactoryInterface $codeLimiterFactory = null,
    ) {
    }

    // Every language the site declares, with nothing to gate on: a basket holds the visitor's own choices, not content written in one language - what is read around them is this bundle's interface, which ships as a catalogue per language, and the items name themselves as they were named when they were put in
    /** @return list<string> */
    private function everyLanguage(): array
    {
        return $this->siteLocales->all();
    }

    // Back to the basket in the language it is being read in: naming basket_display would drop an English visitor into the writing language halfway through their own checkout
    private function backToBasket(Request $request): Response
    {
        $locale = $request->attributes->get('_locale');

        return \is_string($locale) && '' !== $locale
            ? $this->redirectToRoute('basket_display_localized', ['_locale' => $locale], Response::HTTP_SEE_OTHER)
            : $this->redirectToRoute('basket_display', [], Response::HTTP_SEE_OTHER);
    }

    // GETS BASKET JSON
    #[Route(
        '/shop/basket/json',
        name: 'basket_json',
        methods: ['GET']
    )]
    public function getJson(): JsonResponse
    {
        return new JsonResponse($this->basketService->getJson());
    }

    // DISPLAY - the same basket, in another language: the writing language keeps "/shop/basket/display" byte for byte, the others go through "/{_locale}/shop/basket/display". The pattern holds the languages the site declares beside the one it is written in, and matches nothing while there are none (see ConfigBundle's c975LConfigBundle::declareLocalesPattern())
    #[Route(
        '/{_locale}/shop/basket/display',
        name: 'basket_display_localized',
        requirements: ['_locale' => '%c975l_config.locales_pattern%'],
        methods: ['GET']
    )]
    #[Route(
        '/shop/basket/display',
        name: 'basket_display',
        methods: ['GET']
    )]
    public function display(Request $request): Response
    {
        $askedLanguage = $this->negotiator->redirectToAskedLanguage($request, $this->everyLanguage(), 'basket_display');
        if (null !== $askedLanguage) {
            return $this->negotiator->vary($request, $askedLanguage);
        }

        $basket = $this->basketService->get();

        $recommendations = [];
        $recommendationsTemplate = null;

        if ($basket && !empty($basket->getItems())) {
            $recommendations = $this->recommendationRegistry->getRecommendations($basket, 4);
            $recommendationsTemplate = $this->recommendationRegistry->getTemplate();
        }

        // Renders the page
        return $this->negotiator->vary($request, $this->render('@c975LPayment/basket/display.html.twig', [
            'action' => 'display',
            'basket' => $basket,
            'recommendations' => $recommendations,
            'recommendationsTemplate' => $recommendationsTemplate,
        ]));
    }

    // VALIDATE - the step right after the basket, and the one place a language break costs an order: a visitor who filled in their address in English has no reason to be handed a French form back
    #[Route(
        '/{_locale}/shop/basket/validate',
        name: 'basket_validate_localized',
        requirements: ['_locale' => '%c975l_config.locales_pattern%'],
        methods: ['GET', 'POST']
    )]
    #[Route(
        '/shop/basket/validate',
        name: 'basket_validate',
        methods: ['GET', 'POST']
    )]
    // One validation at a time per visitor: a second click on "pay" waits for the first to finish rather than racing it over the same basket, its checkout and its code, then finds the order validated and opens the checkout again
    #[Lock(new Expression('"basket-validate-" ~ request.getSession().getId()'), blocking: true, methods: 'POST')]
    public function validate(Request $request): Response
    {
        $askedLanguage = $this->negotiator->redirectToAskedLanguage($request, $this->everyLanguage(), 'basket_validate');
        if (null !== $askedLanguage) {
            return $this->negotiator->vary($request, $askedLanguage);
        }

        $basket = $this->basketService->get();

        if (null === $basket) {
            return $this->backToBasket($request);
        }

        // An order the session still names, its customer having paid and never come back, is not checked out again: delete() only lets go of it, and the visitor starts over
        if ($basket->isOrder()) {
            $this->basketService->delete();

            return $this->backToBasket($request);
        }

        // Signing in asked here and not before: the basket is filled freely, and the visitor comes back to this very page once signed in, the basket following them (see BasketRecoverySubscriber)
        if ($this->itemProviderRegistry->requiresAccount(array_keys($basket->getItems())) && null === $this->getUser()) {
            $this->addFlash('info', $this->translator->trans('flash.sign_in_to_order', [], 'payment'));

            return $this->redirectToRoute('app_login', ['_target_path' => $request->getRequestUri()], Response::HTTP_SEE_OTHER);
        }

        // Defines form
        $form = $this->basketService->createForm('coordinates', $basket);
        $form->handleRequest($request);

        // A line for adults is paid for once the age verification found the visitor of age: the page draws the gate in place of the form, and a form posted around it is turned back here (see UiBundle's AgeVerifier)
        if ($form->isSubmitted() && $this->ageVerifier->isGateClosed($basket->getMinimumAge())) {
            $this->addFlash('danger', $this->translator->trans('flash.age_verification_required', [], 'payment'));

            return $this->backToBasket($request);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            // A shop whose payment keys are missing takes no order rather than answering a 500: the basket is untouched and the same thing is said on the dashboard (see PaymentAlertProvider)
            try {
                // Two buttons, one form: the coordinates are the recipient's either way, only who is asked for the money changes
                $url = $this->basketService->validate($request, $request->request->has('share'));
            } catch (PaymentUnavailableException) {
                $this->addFlash('danger', $this->translator->trans('flash.payment_unavailable', [], 'payment'));

                return $this->backToBasket($request);
            } catch (BasketNotOrderableException $exception) {
                // The provider's own message, already translated: only the bundle owning the item can say whether it ran out, was withdrawn or was taken offline. The basket is untouched, so the visitor comes back to it and takes out what no longer holds
                $this->addFlash('danger', $exception->getMessage());

                return $this->backToBasket($request);
            }

            return $this->redirect($url, Response::HTTP_SEE_OTHER);
        }

        // Renders the page
        return $this->negotiator->vary($request, $this->render('@c975LPayment/basket/display.html.twig', [
            'action' => 'validate',
            'form' => $form->createView(),
            'basket' => $basket,
        ]));
    }

    // INVOICE - the order's invoice as a file, opened by the customer from their own order page
    #[Route(
        '/shop/basket/invoice/{number:basket}/{securityToken:basket}',
        name: 'basket_invoice_pdf',
        requirements: [
            'number' => '.{15,20}',
            'securityToken' => '[a-f0-9]{16}',
        ],
        methods: ['GET']
    )]
    public function invoice(?Basket $basket): Response
    {
        // Numbered when it was paid, so an order still being settled has nothing to show and a wrong token has nothing to guess at
        $pdf = null === $basket ? null : $this->invoiceService->pdf($basket);

        return $this->pdfResponse($pdf, null === $basket ? '' : $this->invoiceService->filename($basket));
    }

    // CREDIT NOTE - the document cancelling the invoice of an order taken back, opened from the same order page
    #[Route(
        '/shop/basket/credit-note/{number:basket}/{securityToken:basket}',
        name: 'basket_credit_note_pdf',
        requirements: [
            'number' => '.{15,20}',
            'securityToken' => '[a-f0-9]{16}',
        ],
        methods: ['GET']
    )]
    public function creditNote(?Basket $basket): Response
    {
        $pdf = null === $basket ? null : $this->invoiceService->creditNotePdf($basket);

        return $this->pdfResponse($pdf, null === $basket ? '' : $this->invoiceService->creditNoteFilename($basket));
    }

    // A document of the order, or a 404 when there is none to show
    private function pdfResponse(?string $pdf, string $filename): Response
    {
        if (null === $pdf) {
            throw $this->createNotFoundException();
        }

        $response = new Response($pdf, Response::HTTP_OK, ['Content-Type' => 'application/pdf']);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $filename));

        // Somebody's name, address and what they bought: never cached anywhere but the browser that asked for it, and never indexed
        $response->headers->set('X-Robots-Tag', 'noindex,nofollow,noarchive');
        $response->headers->set('Cache-Control', 'private, no-store, no-cache, must-revalidate');

        return $response;
    }

    // SHARED - the customer's own page once they asked somebody else to settle their order, where they copy the link to send
    #[Route(
        '/shop/basket/shared/{number:basket}/{securityToken:basket}',
        name: 'basket_shared',
        requirements: [
            'number' => '.{15,20}',
            'securityToken' => '[a-f0-9]{16}',
        ],
        methods: ['GET']
    )]
    public function shared(?Basket $basket): Response
    {
        // The security token is the customer's own, so this page may show everything - it is the payer's page below that shows nothing of the address
        if (null === $basket || !$basket->isShared()) {
            throw $this->createNotFoundException();
        }

        return $this->render('@c975LPayment/basket/shared.html.twig', [
            'basket' => $basket,
            // The short address, which is the one the customer is going to send: they copy it into a text message as readily as into an e-mail, and it is the same page either way (see shortPay())
            'payUrl' => $this->generateUrl('basket_short_pay', ['shareToken' => $basket->getShareToken()], UrlGeneratorInterface::ABSOLUTE_URL),
        ]);
    }

    // SHORT PAY - the same page at an address short enough to travel in a text message, which is how a payment link is often sent
    /**
     * The share token alone names the order, being unique in its own right - the number beside it in the long
     * address guards nothing, and dropping it takes 28 characters off a link that has 160 to live in.
     *
     * A redirection and not a second page: the "already settled", the "no longer available" and the noindex
     * headers stay written once, where the payer's page has always held them. Sixty-four bits are what a shared
     * order has always been reached by, and are not enumerable - GiftCard is reached by its own token in the
     * same way.
     */
    #[Route(
        '/pay/{shareToken}',
        name: 'basket_short_pay',
        requirements: ['shareToken' => '[a-fA-F0-9]{16}'],
        methods: ['GET']
    )]
    public function shortPay(string $shareToken, BasketRepository $basketRepository): Response
    {
        // Read here rather than left to the route's own resolution: this address is dictated over the telephone and retyped, and a token capitalised on the way must open the order it names. Lower-cased before the query and not left to the database, a site whose collation is binary telling the two apart where another does not
        $basket = $basketRepository->findOneBy(['shareToken' => strtolower($shareToken)]);

        if (null === $basket || !$basket->isShared()) {
            throw $this->createNotFoundException();
        }

        return $this->redirectToRoute(
            'basket_shared_pay',
            [
                'number' => $basket->getNumber(),
                'shareToken' => $basket->getShareToken(),
            ],
            Response::HTTP_FOUND
        );
    }

    // SHARED PAY - the payer's own page: what is being bought and what it costs, and nothing of who it is for
    #[Route(
        '/shop/basket/pay/{number:basket}/{shareToken:basket}',
        name: 'basket_shared_pay',
        requirements: [
            'number' => '.{15,20}',
            'shareToken' => '[a-f0-9]{16}',
        ],
        methods: ['GET', 'POST']
    )]
    // One payment opened at a time per order, whoever follows the link: a second click waits, and the order is only read once it is its turn, so it finds the checkout to call off
    #[Lock(new Expression('"basket-shared-pay-" ~ request.getPathInfo()'), blocking: true, methods: 'POST')]
    public function sharedPay(?Basket $basket, Request $request): Response
    {
        if (null === $basket || !$basket->isShared()) {
            throw $this->createNotFoundException();
        }

        // Already settled, or taken back to a basket by its customer: the page says so and offers nothing to pay, rather than opening a second checkout
        $payable = BasketStatus::Validated === $basket->getStatus() && !$basket->isChargedUndelivered() && $basket->getPayable() > 0;

        // The waiver the checkout asked of whoever shared the order is asked again here, of the one who pays and so contracts; a POST without it charges nothing
        $waiverMissing = $request->isMethod('POST') && $basket->asksWithdrawalWaiver() && !$request->request->getBoolean('withdrawalWaiver');
        if ($waiverMissing) {
            $this->addFlash('danger', $this->translator->trans('flash.withdrawal_waiver_required', [], 'payment'));
        }

        if ($request->isMethod('POST') && $payable && !$waiverMissing) {
            try {
                return $this->redirect($this->basketService->payShared($basket), Response::HTTP_SEE_OTHER);
            } catch (PaymentUnavailableException $e) {
                // An article no longer orderable is said in the provider's own words, already translated
                $previous = $e->getPrevious();
                $this->addFlash('danger', $previous instanceof BasketNotOrderableException ? $previous->getMessage() : $this->translator->trans('flash.payment_unavailable', [], 'payment'));
            }
        }

        return $this->render('@c975LPayment/basket/shared_pay.html.twig', [
            'basket' => $basket,
            'payable' => $payable,
            'settled' => $basket->getStatus()->isSettled(),
            'fromReminder' => $this->isCustomersOwn($basket, $request),
        ]);
    }

    // Whether the payer's page is the customer's own, followed from a reminder or from the page of the site that wrote the order: same order, same button, other words
    private function isCustomersOwn(Basket $basket, Request $request): bool
    {
        return $request->query->getBoolean('reminder') || null !== $basket->getReturnUrl();
    }

    // SHARED PAID - where the payer lands once the provider is done with them, which is never the customer's own order page
    #[Route(
        '/shop/basket/pay/{number:basket}/{shareToken:basket}/done',
        name: 'basket_shared_paid',
        requirements: [
            'number' => '.{15,20}',
            'shareToken' => '[a-f0-9]{16}',
        ],
        methods: ['GET']
    )]
    public function sharedPaid(?Basket $basket, Request $request): Response
    {
        if (null === $basket || !$basket->isShared()) {
            throw $this->createNotFoundException();
        }

        $this->basketService->confirmReturn($basket, $request);

        // The page of the site that wrote the order tells the rest; an order still being confirmed says so here first
        if (null !== $basket->getReturnUrl() && $basket->getStatus()->isSettled()) {
            return $this->redirect($basket->getReturnUrl(), Response::HTTP_SEE_OTHER);
        }

        return $this->render('@c975LPayment/basket/shared_paid.html.twig', [
            'basket' => $basket,
            'confirmed' => $basket->getStatus()->isSettled(),
        ]);
    }

    // REMINDER UNSUBSCRIBE - the way out carried by every reminder of an unpaid order
    #[Route(
        '/shop/basket/pay/{number:basket}/{shareToken:basket}/no-reminder',
        name: 'basket_reminder_unsubscribe',
        requirements: [
            'number' => '.{15,20}',
            'shareToken' => '[a-f0-9]{16}',
        ],
        methods: ['GET', 'POST']
    )]
    public function unsubscribeReminder(?Basket $basket, Request $request, EntityManagerInterface $entityManager): Response
    {
        if (null === $basket || !$basket->isShared()) {
            throw $this->createNotFoundException();
        }

        // A GET only asks: link scanners open every link of an e-mail on its arrival, and would stop the reminders before anyone read them. The share token in the url is the proof
        if (!$request->isMethod('POST')) {
            return $this->render('@c975LPayment/basket/reminder_unsubscribe.html.twig', [
                'basket' => $basket,
            ]);
        }

        // Written again on a second visit rather than left alone, the date being of no use beyond saying the opposition was made
        $basket->setReminderOptOutAt(new \DateTimeImmutable());
        $entityManager->flush();

        return $this->render('@c975LPayment/basket/reminder_unsubscribed.html.twig');
    }

    // PAID
    #[Route(
        '/shop/basket/paid/{number:basket}/{securityToken:basket}',
        name: 'basket_paid',
        requirements: [
            'number' => '.{15,20}',
            'securityToken' => '[a-f0-9]{16}',
        ],
        methods: ['GET']
    )]
    public function paid(?Basket $basket, Request $request): Response
    {
        if (null !== $basket) {
            $this->basketService->confirmReturn($basket, $request);
        }

        // The files are offered on the page itself, so a buyer whose email never arrived still gets them - read only once the payment is confirmed, never for a basket still being paid
        $confirmed = null !== $basket && $basket->getStatus()->isSettled();

        return $this->render('@c975LPayment/basket/display.html.twig', [
            'action' => 'paid',
            'basket' => $basket,
            'downloads' => $confirmed ? $this->basketDownloadRegistry->getDownloads($basket) : [],
        ]);
    }

    // ADD PRODUCT ITEM
    #[Route(
        '/shop/basket',
        name: 'basket_add',
        methods: ['POST']
    )]
    public function add(Request $request): JsonResponse
    {
        return new JsonResponse($this->basketService->addItem($request));
    }

    // APPLY A CODE (promotional code or gift card - the service tells them apart)
    #[Route(
        '/shop/basket/code',
        name: 'basket_code_apply',
        methods: ['POST']
    )]
    public function applyCode(Request $request): JsonResponse
    {
        // A body not declared JSON is refused before it costs a try, or a page of another site could spend the visitor's tries in their name
        if ('json' !== $request->getContentTypeFormat()) {
            throw new UnsupportedMediaTypeHttpException('The request body must be sent as application/json.');
        }

        // Counted per caller rather than per session, which a guesser drops with its cookie; no client ip fails open rather than lumping every such visitor onto one shared bucket, as UiBundle's own routes do
        $clientIp = $request->getClientIp();
        if (null !== $clientIp && !$this->rateLimiterGuard->isAcceptedForIp($this->codeLimiterFactory, $clientIp)) {
            return new JsonResponse(['error' => $this->translator->trans('error.code_too_many_attempts', [], 'payment')], Response::HTTP_TOO_MANY_REQUESTS);
        }

        return new JsonResponse($this->basketService->applyCode($request));
    }

    // REMOVE THAT CODE
    #[Route(
        '/shop/basket/code',
        name: 'basket_code_remove',
        methods: ['DELETE']
    )]
    public function removeCode(): JsonResponse
    {
        return new JsonResponse($this->basketService->removeCode());
    }

    // DELETE PRODUCT ITEM
    #[Route(
        '/shop/basket/delete',
        name: 'basket_product_delete',
        methods: ['DELETE']
    )]
    public function remove(Request $request): JsonResponse
    {
        return new JsonResponse($this->basketService->deleteItem($request));
    }

    // DELETE
    #[Route(
        '/shop/basket',
        name: 'basket_delete',
        methods: ['DELETE']
    )]
    public function delete(): JsonResponse
    {
        return new JsonResponse($this->basketService->delete());
    }

    // ITEMS SHIPPED - reached by a link from the back-office, which writes nothing and asks: an address an admin can be sent to must not move an order or email a customer on its own. Only the form that page posts, with the token of this admin's session, does
    #[Route(
        '/shop/basket/items-shipped/{number}/{type}',
        name: 'items_shipped',
        requirements: [
            'number' => '.{15,20}',
            'type' => 'product|crowdfunding',
        ],
        methods: ['GET', 'POST']
    )]
    public function itemsShipped(Request $request, string $number, string $type): Response
    {
        $this->denyAccessUnlessGranted($this->configService->get('site-role-admin'));

        // Asked again on a token that does not hold, which a form left open past its session comes to as well as a forged one
        if (!$request->isMethod('POST') || !$this->isCsrfTokenValid('items_shipped_' . $number, $request->request->getString('_token'))) {
            return $this->render('@c975LPayment/basket/ship_confirm.html.twig', [
                'number' => $number,
                'type' => $type,
            ]);
        }

        $basket = $this->basketService->itemsShipped($number, $type);

        // Not cached for an hour as it used to be: this page reports a write, and the admin's own browser served its copy back rather than the state of the order they had just changed - the same copy standing in for the page that carries what the email debug mode held back
        return $this->render(
            '@c975LPayment/basket/shipped.html.twig',
            [
                'basket' => $basket,
            ]
        );
    }
}
