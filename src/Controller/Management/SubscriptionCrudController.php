<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Controller\Management;

use c975L\ConfigBundle\Management\EasyAdminActionHelper;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Entity\Subscription;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

// The members' subscriptions, read only: the provider charges them and every change comes from it, so the screen answers a member - what they took, how far it is paid, whether it renews. Each period paid is an order of its own, on the orders' screen
class SubscriptionCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Subscription::class;
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            TextField::new('offer')
                ->setLabel(t('label.subscription_offer', [], 'payment')),
            TextField::new('referenceLabel')
                ->setLabel(t('label.subscription_reference', [], 'payment')),
            TextField::new('email')
                ->setLabel(t('label.email', [], 'payment')),
            TextField::new('interval.value')
                ->setLabel(t('label.subscription_interval', [], 'payment')),
            MoneyField::new('amount')
                ->setLabel(t('label.amount', [], 'payment'))
                ->setCurrencyPropertyPath('currency')
                ->setStoredAsCents(),
            TextField::new('status.value')
                ->setLabel(t('label.status', [], 'payment')),
            DateTimeField::new('periodEnd')
                ->setLabel(t('label.subscription_period_end', [], 'payment')),
            BooleanField::new('cancelAtPeriodEnd')
                ->setLabel(t('label.subscription_cancel_at_period_end', [], 'payment'))
                ->renderAsSwitch(false),
            BooleanField::new('testMode')
                ->setLabel(t('label.test_mode', [], 'payment'))
                ->renderAsSwitch(false),
            TextField::new('gatewaySubscriptionId')
                ->setLabel(t('label.transaction_id', [], 'payment'))
                ->onlyOnDetail(),
            DateTimeField::new('withdrawalWaived')
                ->setLabel(t('label.withdrawal_waived_at', [], 'payment'))
                ->onlyOnDetail(),
            DateTimeField::new('startsAt')
                ->setLabel(t('label.subscription_starts_at', [], 'payment'))
                ->onlyOnDetail(),
            DateTimeField::new('creation')
                ->setLabel(t('label.creation', [], 'payment')),
        ];
    }

    // Nothing to create, edit or delete: a row mirrors the provider, and deleting one would let a member be charged without the site knowing it
    public function configureActions(Actions $actions): Actions
    {
        $role = $this->configService->get('site-role-admin');

        $actions->add(Crud::PAGE_INDEX, Action::DETAIL);
        EasyAdminActionHelper::iconOnlyDefaults($actions, $this->translator, [Action::DETAIL]);

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->setPermission(Action::INDEX, $role)
            ->setPermission(Action::DETAIL, $role)
        ;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->showEntityActionsInlined()
            ->setEntityPermission($this->configService->get('site-role-admin'))
            ->setDefaultSort(['creation' => 'DESC'])
            ->setHelp(Crud::PAGE_INDEX, t('label.info_subscription', [], 'payment'))
        ;
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add('offer')
            ->add('status')
            ->add(BooleanFilter::new('cancelAtPeriodEnd'))
        ;
    }
}
