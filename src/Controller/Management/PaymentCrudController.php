<?php

/*
 * (c) 2025: 975L <contact@975l.com>
 * (c) 2025: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Controller\Management;

use c975L\ConfigBundle\Management\EasyAdminActionHelper;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\ConfigBundle\Service\Export\ExportFormat;
use c975L\ConfigBundle\Service\Export\TableExporter;
use c975L\PaymentBundle\Entity\Payment;
use c975L\PaymentBundle\Registry\PaymentGatewayRegistry;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\ActionGroup;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

/** @extends AbstractCrudController<Payment> */
class PaymentCrudController extends AbstractCrudController
{
    private const string TABLE = 'payment_payment';

    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly Connection $connection,
        private readonly TableExporter $tableExporter,
        private readonly TranslatorInterface $translator,
        private readonly PaymentGatewayRegistry $gatewayRegistry,
    ) {
    }

    // A payment gone through is part of the accounting records, and one tied to a basket is what the provider's webhook finds its order by: both kept, the admin told why
    public function deleteEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if (null !== $entityInstance->getBasket() || true === $entityInstance->isFinished()) {
            $this->addFlash('warning', $this->translator->trans('flash.order_not_deletable', [], 'payment'));

            return;
        }

        parent::deleteEntity($entityManager, $entityInstance);
    }

    // The basket each payment paid for read with the list, rather than one query per row as each is drawn
    #[\Override]
    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $queryBuilder = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);

        return $queryBuilder
            ->leftJoin(sprintf('%s.baskets', $queryBuilder->getRootAliases()[0]), 'indexBasket')
            ->addSelect('indexBasket');
    }

    public static function getEntityFqcn(): string
    {
        return Payment::class;
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            // Read through the entity's getter, the inverse side being a collection of one (see Payment::$baskets)
            Field::new('basket')
                ->setLabel(t('label.basket', [], 'payment'))
                ->setTemplatePath('@c975LPayment/management/field/basket.html.twig'),
            BooleanField::new('isFinished')
                ->setLabel(t('label.is_finished', [], 'payment')),
            IntegerField::new('amount')
                ->setLabel(t('label.amount', [], 'payment')),
            TextField::new('currency')
                ->setLabel(t('label.currency', [], 'payment')),
            TextField::new('gateway')
                ->setLabel(t('label.gateway', [], 'payment')),
            TextField::new('transaction_id')
                ->setLabel(t('label.transaction_id', [], 'payment'))
                ->formatValue(function ($value, $payment) {
                    $url = $this->getTransactionUrl($payment);

                    return null === $url ? $value : sprintf('<a href="%s" target="_blank">%s</a>', $url, $value);
                }),
            TextField::new('payment_method')
                ->setLabel(t('label.payment_method', [], 'payment')),
            DateTimeField::new('creation')
                ->setLabel(t('label.creation', [], 'payment'))
                ->hideOnIndex()
                ->setFormTypeOption('disabled', 'disabled')
                ->onlyOnDetail(),
            DateTimeField::new('modification')
                ->setLabel(t('label.modification', [], 'payment'))
                ->hideOnIndex()
                ->setFormTypeOption('disabled', 'disabled')
                ->onlyOnDetail(),
        ];
    }

    // The provider's own page for a transaction, asked of the gateway that charged it - a payment recorded before this bundle named its provider carries no slug and falls back on the active one
    private function getTransactionUrl(Payment $payment): ?string
    {
        $transactionId = $payment->getTransactionId();
        if (null === $transactionId || '' === $transactionId) {
            return null;
        }

        $slug = $payment->getGateway();
        $gateway = null !== $slug && $this->gatewayRegistry->has($slug) ? $this->gatewayRegistry->get($slug) : $this->gatewayRegistry->getActive();

        return $gateway->getTransactionUrl($transactionId);
    }

    public function configureActions(Actions $actions): Actions
    {
        $role = $this->configService->get('site-role-admin');

        $viewTransaction = EasyAdminActionHelper::toIconOnly(Action::new('viewTransaction', t('label.transaction', [], 'payment'), 'fa fa-credit-card')
            ->linkToUrl(fn (Payment $payment) => $this->getTransactionUrl($payment) ?? '#')
            ->displayIf(fn (Payment $payment) => null !== $this->getTransactionUrl($payment)), $this->translator->trans('label.transaction', [], 'payment'));

        // Same flat table dump as the baskets it pays for (see BasketCrudController), the provider's reference travelling with it: it is what a payment is reconciled by, and the admin already reads it on the index
        $exportGroup = ActionGroup::new('export', t('label.export', [], 'payment'), 'fa fa-download')
            ->createAsGlobalActionGroup()
            ->addAction(Action::new('exportSql', 'SQL')->linkToCrudAction('exportSql'))
            ->addAction(Action::new('exportCsv', 'CSV')->linkToCrudAction('exportCsv'))
            ->addAction(Action::new('exportJson', 'JSON')->linkToCrudAction('exportJson'))
        ;

        // EasyAdmin's own Delete and Detail as icons on the list, their label kept as the title
        $actions->add(Crud::PAGE_INDEX, Action::DETAIL);
        EasyAdminActionHelper::iconOnlyDefaults($actions, $this->translator, [Action::DELETE, Action::DETAIL]);

        return $actions
            ->disable(Action::NEW, Action::EDIT)
            ->add(Crud::PAGE_INDEX, $viewTransaction)
            ->add(Crud::PAGE_INDEX, $exportGroup)
            ->setPermission(Action::INDEX, $role)
            ->setPermission(Action::DELETE, $role)
            ->setPermission(Action::DETAIL, $role)
            ->setPermission('viewTransaction', $role)
            ->setPermission('exportSql', $role)
            ->setPermission('exportCsv', $role)
            ->setPermission('exportJson', $role)
        ;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->showEntityActionsInlined()
            ->setEntityPermission($this->configService->get('site-role-admin'))
            ->overrideTemplate('crud/index', '@c975LPayment/management/payment_crud_index.html.twig')
        ;
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(BooleanFilter::new('isFinished'))
        ;
    }

    #[AdminRoute]
    public function exportSql(AdminContext $context): Response
    {
        $this->denyAccessUnlessGranted($this->configService->get('site-role-admin'));

        return $this->tableExporter->export(ExportFormat::Sql, self::TABLE, $this->fetchExportRows());
    }

    #[AdminRoute]
    public function exportCsv(AdminContext $context): Response
    {
        $this->denyAccessUnlessGranted($this->configService->get('site-role-admin'));

        return $this->tableExporter->export(ExportFormat::Csv, self::TABLE, $this->fetchExportRows());
    }

    #[AdminRoute]
    public function exportJson(AdminContext $context): Response
    {
        $this->denyAccessUnlessGranted($this->configService->get('site-role-admin'));

        return $this->tableExporter->export(ExportFormat::Json, self::TABLE, $this->fetchExportRows());
    }

    private function fetchExportRows(): array
    {
        return $this->connection->fetchAllAssociative('SELECT * FROM `' . self::TABLE . '` ORDER BY `id`');
    }
}
