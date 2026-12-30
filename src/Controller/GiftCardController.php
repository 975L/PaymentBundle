<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Controller;

use c975L\PaymentBundle\Entity\GiftCard;
use c975L\UiBundle\Contract\PdfGeneratorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

// Gift card page for its recipient, unknown to the site, so no account and reached by its own address (GiftCard::$shareToken)
class GiftCardController extends AbstractController
{
    // The card cut out of an A4, which is the only sheet a home printer takes - the two faces are drawn at the 85.6 by 54 millimetres of an ID-1 card, one above the other, inside a cutting line
    private const string PDF_TEMPLATE = '@c975LPayment/gift_card/pdf.html.twig';

    public function __construct(
        private readonly PdfGeneratorInterface $pdfGenerator,
    ) {
    }

    // Card addressed by token, never code, as urls leak via history, referrers, chat servers and previews
    #[Route(
        '/gift-card/{shareToken:giftCard}',
        name: 'gift_card_display',
        requirements: ['shareToken' => '[a-f0-9]{32}'],
        methods: ['GET']
    )]
    public function display(GiftCard $giftCard): Response
    {
        $response = $this->render('@c975LPayment/gift_card/display.html.twig', [
            'giftCard' => $giftCard,
        ]);

        return $this->headers($response);
    }

    // Code fetched on demand so forwarded links and robot previews find none in the markup, no extra authorization being involved
    #[Route(
        '/gift-card/{shareToken:giftCard}/code',
        name: 'gift_card_reveal',
        requirements: ['shareToken' => '[a-f0-9]{32}'],
        methods: ['GET']
    )]
    public function reveal(GiftCard $giftCard): Response
    {
        // A card taken out of circulation - one reported stolen - shows its visual and its balance and hands out no code: the page is what the holder was given, the code is what spends the money
        if (!$giftCard->isActive()) {
            return $this->headers(new JsonResponse(['error' => 'inactive'], Response::HTTP_FORBIDDEN));
        }

        return $this->headers(new JsonResponse(['code' => $giftCard->getCode()]));
    }

    // Card as a printable file showing its code, hence refused for a switched-off card like the scratch panel
    #[Route(
        '/gift-card/{shareToken:giftCard}/pdf',
        name: 'gift_card_pdf',
        requirements: ['shareToken' => '[a-f0-9]{32}'],
        methods: ['GET']
    )]
    public function pdf(GiftCard $giftCard): Response
    {
        if (!$giftCard->isActive()) {
            throw new NotFoundHttpException();
        }

        $response = new Response($this->pdfGenerator->render(self::PDF_TEMPLATE, ['giftCard' => $giftCard]));
        $response->headers->set('Content-Type', 'application/pdf');
        // "inline": a card is looked at before it is saved, and a browser showing it is what lets the holder check it is the right one
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition('inline', sprintf('carte-cadeau-%s.pdf', $giftCard->getCode())));

        return $this->headers($response);
    }

    // Bearer instrument pages are kept out of indexes, referrers and caches, as balances change and machines are shared
    private function headers(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'private, no-store, no-cache, must-revalidate');

        return $response;
    }
}
