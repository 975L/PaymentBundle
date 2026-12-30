<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Management;

use c975L\ConfigBundle\Controller\Management\ConfigCrudController;
use c975L\ConfigBundle\Entity\Config;
use c975L\ConfigBundle\Management\AlertProviderInterface;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Controller\Management\BasketCrudController;
use c975L\PaymentBundle\Enum\BasketStatus;
use c975L\PaymentBundle\Registry\PaymentGatewayRegistry;
use c975L\PaymentBundle\Repository\BasketRepository;
use c975L\PaymentBundle\Service\PaymentTestModeInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Form\Type\ComparisonType;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// Dashboard alert that orders cannot be charged, asking isConfigured() since test mode or unreadable keys look filled
class PaymentAlertProvider implements AlertProviderInterface
{
    public function __construct(
        private readonly PaymentGatewayRegistry $gatewayRegistry,
        private readonly PaymentTestModeInterface $testMode,
        private readonly ConfigServiceInterface $configService,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
        private readonly TranslatorInterface $translator,
        private readonly BasketRepository $basketRepository,
    ) {
    }

    public function getAlerts(): array
    {
        return [...$this->gatewayAlerts(), ...$this->archiveAlerts(), ...$this->partialRefundAlerts(), ...$this->chargedUndeliveredAlerts()];
    }

    // Whether the shop can charge at all.
    /** @return list<array{label: string, description: ?string, severity: Config::SEVERITY_*, url: string, role?: string}> */
    private function gatewayAlerts(): array
    {
        // Said whatever else the shop can charge with: "payment-gateway" naming a provider no bundle registers is a typo, and the provider the basket pre-selects is then not the one the shopkeeper meant
        $gateway = $this->gatewayRegistry->getActiveOrNull();
        if (null === $gateway) {
            return [$this->alert('label.payment_gateway_unavailable', 'description.payment_gateway_unavailable', [], Config::SEVERITY_DANGER, Config::GROUP_PAYMENT, true)];
        }

        // A shop charges as long as one provider holds its keys, the customer picking between those that do - the default alone holding none is no longer a shop that cannot sell
        if ([] !== $this->gatewayRegistry->getOffered()) {
            return [];
        }

        return [$this->alert(
            'label.payment_keys_missing',
            $this->testMode->isEnabled() ? 'description.payment_keys_missing_test' : 'description.payment_keys_missing',
            ['%gateway%' => $gateway->getSlug()],
            Config::SEVERITY_DANGER,
            Config::GROUP_PAYMENT,
            true,
        )];
    }

    // Warns when "shop-email-bcc" is empty, the only record of sent confirmations and download links in a dispute
    /** @return list<array{label: string, description: ?string, severity: Config::SEVERITY_*, url: string, role?: string}> */
    private function archiveAlerts(): array
    {
        if ('' !== trim((string) $this->configService->get('shop-email-bcc'))) {
            return [];
        }

        return [$this->alert(
            'label.shop_email_bcc_missing',
            'description.shop_email_bcc_missing',
            [],
            Config::SEVERITY_WARNING,
            Config::GROUP_PAYMENT,
            false,
        )];
    }

    // Recent partial refunds still delivering goods, possibly a short full refund, shown a month from the latest refund
    /** @return list<array{label: string, description: ?string, severity: Config::SEVERITY_*, url: string, role?: string}> */
    private function partialRefundAlerts(): array
    {
        $count = $this->basketRepository->countPartiallyRefundedSince(new \DateTimeImmutable('-30 days'));
        if (0 === $count) {
            return [];
        }

        return [[
            'label' => $this->translator->trans('label.partial_refunds', [], 'payment'),
            'description' => $this->translator->trans('description.partial_refunds', ['%count%' => $count], 'payment'),
            'severity' => Config::SEVERITY_WARNING,
            // Opened on the orders money went back on, the refund being shown on the order alone
            'url' => $this->adminUrlGenerator
                ->unsetAll()
                ->setController(BasketCrudController::class)
                ->setAction(Action::INDEX)
                ->set('filters', ['refundedAmount' => ['comparison' => ComparisonType::GT, 'value' => 0]])
                ->generateUrl(),
            'role' => (string) $this->configService->get('site-role-admin'),
        ]];
    }

    // Paid but undelivered orders with a redeliver button, shown a month, the integrity check naming them after
    /** @return list<array{label: string, description: ?string, severity: Config::SEVERITY_*, url: string, role?: string}> */
    private function chargedUndeliveredAlerts(): array
    {
        $count = $this->basketRepository->countChargedUndeliveredSince(new \DateTimeImmutable('-30 days'));
        if (0 === $count) {
            return [];
        }

        return [[
            'label' => $this->translator->trans('label.charged_undelivered', [], 'payment'),
            'description' => $this->translator->trans('description.charged_undelivered', ['%count%' => $count], 'payment'),
            'severity' => Config::SEVERITY_DANGER,
            'url' => $this->adminUrlGenerator
                ->unsetAll()
                ->setController(BasketCrudController::class)
                ->setAction(Action::INDEX)
                ->set('filters', ['status' => ['comparison' => ComparisonType::EQ, 'value' => BasketStatus::Validated->value]])
                ->generateUrl(),
            'role' => (string) $this->configService->get('site-role-admin'),
        ]];
    }

    // Links to the config group to fill, using "showSensitive" and its role since the gateway keys are sensitive
    /**
     * @param array<string, string> $parameters
     *
     * @return array{label: string, description: ?string, severity: Config::SEVERITY_*, url: string, role?: string}
     */
    private function alert(string $label, string $description, array $parameters, string $severity, string $group, bool $showSensitive): array
    {
        $url = $this->adminUrlGenerator
            ->unsetAll()
            ->setController(ConfigCrudController::class)
            ->setAction(Action::INDEX)
            ->set('group', $group);

        if ($showSensitive) {
            $url->set('showSensitive', 1);
        }

        return [
            'label' => $this->translator->trans($label, [], 'payment'),
            'description' => $this->translator->trans($description, $parameters, 'payment'),
            'severity' => $severity,
            'url' => $url->generateUrl(),
            // "site-role-admin" is defaulted by ConfigService, so it is read as is like other consumers
            'role' => (string) $this->configService->get('site-role-admin'),
        ];
    }
}
