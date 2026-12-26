<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Controller;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\ConfigBundle\Service\LocalizedRouteNegotiator;
use c975L\ConfigBundle\Service\SiteLocales;
use c975L\PaymentBundle\Contract\SubscriptionOffer;
use c975L\PaymentBundle\Contract\SubscriptionOfferProviderInterface;
use c975L\PaymentBundle\Controller\SubscriptionController;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Enum\SubscriptionStatus;
use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;
use c975L\PaymentBundle\Repository\SubscriptionRepository;
use c975L\PaymentBundle\Security\SubscriptionReference;
use c975L\PaymentBundle\Service\SubscriptionService;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

// Taking a subscription out: the waiver of the right of withdrawal checked on the server, and nothing at all on a site selling none
class SubscriptionControllerTest extends TestCase
{
    private Session $session;

    // A site selling no subscription has no such page
    public function testNothingOnASiteSellingNone(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller($this->createStub(SubscriptionService::class), false)->subscribe('item-1', 'year', $this->post([]));
    }

    // Ticked or not, the member is sent to the provider's checkout, the waiver deciding whether it starts now
    /** @param array<string, string> $waiver */
    #[TestWith([['withdrawal_waiver' => '1'], true])]
    #[TestWith([[], false])]
    public function testTheWaiverDecidesTheStart(array $waiver, bool $startNow): void
    {
        $service = $this->createMock(SubscriptionService::class);
        $service->expects($this->once())->method('subscribe')
            ->with($this->anything(), $this->anything(), 'item-1', SubscriptionInterval::Year, $this->anything(), $this->anything(), $this->anything(), null, null, $startNow)
            ->willReturn('https://checkout.stripe.com/c/pay/cs_1');

        $response = $this->controller($service)->subscribe('item-1', 'year', $this->post(['_token' => 'item-1'] + $waiver));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('https://checkout.stripe.com/c/pay/cs_1', $response->getTargetUrl());
    }

    // A subscription for a thing of the site goes only through the site's voter, which no voter means never
    public function testAReferenceIsCheckedByTheSitesVoter(): void
    {
        $service = $this->createMock(SubscriptionService::class);
        $service->expects($this->never())->method('subscribe');

        $response = $this->controller($service)->subscribe('item-1', 'year', $this->post(['_token' => 'item-1', 'withdrawal_waiver' => '1', 'reference' => 'catalog-1']));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/customer_subscriptions', $response->getTargetUrl());
    }

    // The voter letting the member, the reference and its name reach the checkout
    public function testAReferenceGrantedOpensTheCheckout(): void
    {
        $service = $this->createMock(SubscriptionService::class);
        $service->expects($this->once())->method('subscribe')
            ->with($this->anything(), $this->anything(), 'item-1', SubscriptionInterval::Year, $this->anything(), $this->anything(), $this->anything(), 'catalog-1', 'Catalog')
            ->willReturn('https://checkout.stripe.com/c/pay/cs_1');

        $response = $this->controller($service, grants: true)->subscribe('item-1', 'year', $this->post(['_token' => 'item-1', 'withdrawal_waiver' => '1', 'reference' => 'catalog-1', 'reference_label' => 'Catalog']));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('https://checkout.stripe.com/c/pay/cs_1', $response->getTargetUrl());
    }

    // Given up before its start, the member is told nothing was charged; once started, that the period paid stays open
    #[TestWith([14, 'flash.subscription_withdrawn'])]
    #[TestWith([-1, 'flash.subscription_canceled'])]
    public function testTheStopSaysWhatWasCharged(int $days, string $message): void
    {
        $subscription = new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Month, 900, 'EUR')
            ->sync(SubscriptionStatus::Active, new \DateTimeImmutable('+1 month'), false)
            ->setStartsAt(new \DateTimeImmutable($days . ' days'));

        $this->controller($this->createStub(SubscriptionService::class), subscription: $subscription)->cancel(1, $this->post(['_token' => 'item-1']));

        $this->assertSame([$message], $this->session->getFlashBag()->get('success'));
    }

    // A subscription taken out in a store is stopped there alone: its cancel and portal answer as missing, nothing asked of a provider
    public function testAStoreSubscriptionIsNotStoppedHere(): void
    {
        $subscription = new Subscription('apple', '1000', 'token', 'item-1', SubscriptionInterval::Month, 900, 'EUR');
        $service = $this->createMock(SubscriptionService::class);
        $service->method('isFromStore')->willReturn(true);
        $service->expects($this->never())->method('cancel');
        $controller = $this->controller($service, subscription: $subscription);

        $this->expectException(NotFoundHttpException::class);
        $controller->cancel(1, $this->post(['_token' => 'item-1']));
    }

    // Moving a subscription charges the member: without the waiver nothing is asked of the provider, and the page comes back
    public function testAChangeWithoutTheWaiverIsRefused(): void
    {
        $service = $this->createMock(SubscriptionService::class);
        $service->expects($this->never())->method('change');

        $response = $this->controller($service, subscription: $this->subscription())->change(1, 'item-1', 'year', $this->post(['_token' => 'item-1']));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/customer_subscription_change', $response->getTargetUrl());
    }

    // The waiver ticked, the subscription is moved and its owner sent back to the list
    public function testAChangeConfirmedIsMade(): void
    {
        $subscription = $this->subscription();
        $service = $this->createMock(SubscriptionService::class);
        $service->expects($this->once())->method('change')->with($subscription, 'item-1', SubscriptionInterval::Year);

        $response = $this->controller($service, subscription: $subscription)->change(1, 'item-1', 'year', $this->post(['_token' => 'item-1', 'withdrawal_waiver' => '1']));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/customer_subscriptions', $response->getTargetUrl());
    }

    // A card refused leaves the subscription as it was, the member told instead of meeting an error page
    public function testAChangeTheProviderRefusesIsTold(): void
    {
        $service = $this->createStub(SubscriptionService::class);
        $service->method('change')->willThrowException(new \RuntimeException('Card declined'));

        $response = $this->controller($service, subscription: $this->subscription())->change(1, 'item-1', 'year', $this->post(['_token' => 'item-1', 'withdrawal_waiver' => '1']));

        $this->assertSame('/customer_subscriptions', $response->headers->get('Location'));
    }

    // An offer the subscription cannot move to sends its owner back to the list, no page priced for it
    public function testAChangeNotAvailableIsNotPreviewed(): void
    {
        $service = $this->createStub(SubscriptionService::class);
        $service->method('previewChange')->willThrowException(new \InvalidArgumentException('Not sold'));

        $response = $this->controller($service, subscription: $this->subscription())->change(1, 'item-1', 'month', new Request());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/customer_subscriptions', $response->getTargetUrl());
    }

    // Moved while time is paid ahead, the page is given the day of the next charge
    public function testAChangeOfPaidTimeSaysItsDay(): void
    {
        $chargeAt = new \DateTimeImmutable('+50 days');
        $service = $this->createStub(SubscriptionService::class);
        $service->method('changeDate')->willReturn($chargeAt);
        $twig = $this->createMock(Environment::class);
        $twig->expects($this->once())->method('render')
            ->with('@c975LPayment/subscription/change.html.twig', $this->callback(static fn (array $context): bool => $chargeAt === $context['chargeAt'] && 0 === $context['due']))
            ->willReturn('');

        $this->controller($service, subscription: $this->subscription(), twig: $twig)->change(1, 'item-1', 'year', new Request());
    }

    // Another member's subscription answers as missing, before anything is previewed
    public function testAnotherMembersSubscriptionIsNotChanged(): void
    {
        $service = $this->createMock(SubscriptionService::class);
        $service->expects($this->never())->method('previewChange');
        $subscription = $this->subscription();
        $controller = $this->controller($service, subscription: $subscription);
        $subscription->setUser($this->createStub(UserInterface::class));

        $this->expectException(NotFoundHttpException::class);
        $controller->change(1, 'item-1', 'year', new Request());
    }

    // Back from the checkout, the subscription is confirmed once, on a url then left for one that asks nothing more
    public function testAReturnIsConfirmedThenLeavesTheSessionOut(): void
    {
        $service = $this->createMock(SubscriptionService::class);
        $service->expects($this->once())->method('confirmReturn');

        $response = $this->controller($service)->subscriptions(new Request(['subscribed' => '1', 'session_id' => 'cs_1']));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/customer_subscriptions', $response->getTargetUrl());
    }

    // A monthly subscription to "item-1"
    private function subscription(): Subscription
    {
        return new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Month, 900, 'EUR');
    }

    /** @param array<string, string> $data */
    private function post(array $data): Request
    {
        $request = new Request([], $data);
        $request->setMethod('POST');

        return $request;
    }

    private function controller(SubscriptionService $service, bool $sells = true, ?Subscription $subscription = null, bool $grants = false, ?Environment $twig = null): SubscriptionController
    {
        $offers = $this->createStub(SubscriptionOfferProviderInterface::class);
        $offers->method('getSubscriptionOffers')->willReturn($sells ? [new SubscriptionOffer('item-1', ['fr' => 'Item'], 900, 9000)] : []);

        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturnCallback(static fn (string $name): string => '/' . $name);
        $siteLocales = new SiteLocales(['fr'], 'fr');

        $user = $this->createStub(UserInterface::class);
        $user->method('getId')->willReturn(1);
        $user->method('getUserIdentifier')->willReturn('item-1@example.test');
        $user->method('getRoles')->willReturn(['ROLE_USER']);
        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', ['ROLE_USER']));

        $csrf = $this->createStub(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturn(true);
        $request = new Request();
        $this->session = new Session(new MockArraySessionStorage());
        $request->setSession($this->session);
        $requestStack = new RequestStack([$request]);

        $authorization = $this->createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturnCallback(static fn (string $attribute, mixed $subject = null): bool => SubscriptionReference::SUBSCRIBE === $attribute && 'catalog-1' === $subject && $grants);

        $services = ['router' => $router, 'security.token_storage' => $tokenStorage, 'security.csrf.token_manager' => $csrf, 'request_stack' => $requestStack, 'security.authorization_checker' => $authorization, 'twig' => $twig];
        $container = $this->createStub(ContainerInterface::class);
        $container->method('has')->willReturnCallback(static fn (string $id): bool => isset($services[$id]));
        $container->method('get')->willReturnCallback(static fn (string $id) => $services[$id] ?? null);

        $subscription?->setUser($user);
        $repository = $this->createStub(SubscriptionRepository::class);
        $repository->method('find')->willReturn($subscription);

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $controller = new SubscriptionController(
            $service,
            $repository,
            new SubscriptionOfferRegistry([$offers]),
            new LocalizedRouteNegotiator($siteLocales, new LocaleSwitcher('fr', []), $router),
            $siteLocales,
            new NullLogger(),
            $translator,
        );
        $controller->setContainer($container);

        return $controller;
    }
}
