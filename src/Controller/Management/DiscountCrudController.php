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
use c975L\PaymentBundle\Entity\Discount;
use c975L\PaymentBundle\Service\PaymentTestModeInterface;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

// The only one of the two codes written by hand, gift cards being issued by their buying order (GiftCardCrudController)
class DiscountCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly ConfigServiceInterface $configService,
        private readonly PaymentTestModeInterface $testMode,
        private readonly TranslatorInterface $translator,
    ) {
    }

    // Set on write and not editable, so a test-mode code can never become spendable in live mode
    #[\Override]
    public function persistEntity(EntityManagerInterface $entityManager, mixed $entityInstance): void
    {
        if ($entityInstance instanceof Discount) {
            $entityInstance->setTestMode($this->testMode->isEnabled());
        }

        parent::persistEntity($entityManager, $entityInstance);
    }

    public static function getEntityFqcn(): string
    {
        return Discount::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->showEntityActionsInlined()
            ->setEntityPermission($this->configService->get('site-role-admin'))
            ->setDefaultSort(['creation' => 'DESC'])
            ->setEntityLabelInSingular(t('label.discount', [], 'payment'))
            ->setEntityLabelInPlural(t('label.discounts', [], 'payment'))
            ->overrideTemplate('crud/index', '@c975LPayment/management/discount_crud_index.html.twig')
        ;
    }

    // Icon-only row buttons, as everywhere else in the back office: worded ones widen a table that already carries ten columns
    public function configureActions(Actions $actions): Actions
    {
        // The list too: its search would tell anyone else whether a code exists
        $role = $this->configService->get('site-role-admin');
        foreach ([Action::INDEX, Action::NEW, Action::EDIT, Action::DELETE] as $actionName) {
            $actions->setPermission($actionName, $role);
        }

        return EasyAdminActionHelper::iconOnlyDefaults($actions, $this->translator);
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            TextField::new('code')
                ->setLabel(t('label.code_promotional', [], 'payment'))
                ->setHelp(t('help.discount_code', [], 'payment')),
            ChoiceField::new('kind')
                ->setLabel(t('label.discount_kind', [], 'payment'))
                // Two choices: a native select is enough, and unlike TomSelect it keeps the #Discount_kind the guided project highlights visible
                ->renderAsNativeWidget()
                // setTranslatableChoices() since plain choice keys resolve in the dashboard's "config" domain while t() keeps its own domain
                ->setTranslatableChoices([
                    Discount::KIND_PERCENTAGE => t('label.discount_percentage', [], 'payment'),
                    Discount::KIND_AMOUNT => t('label.discount_amount', [], 'payment'),
                ]),
            // Cents or percent according to the kind above, which is the whole reason the two share one column
            IntegerField::new('value')
                ->setLabel(t('label.discount_value', [], 'payment'))
                ->setHelp(t('help.discount_value', [], 'payment')),
            TextField::new('currency')
                ->setLabel(t('label.currency', [], 'payment'))
                ->setHelp(t('help.discount_currency', [], 'payment'))
                ->hideOnIndex(),
            DateTimeField::new('validFrom')
                ->setLabel(t('label.valid_from', [], 'payment'))
                ->setRequired(false),
            DateTimeField::new('validUntil')
                ->setLabel(t('label.valid_until', [], 'payment'))
                ->setRequired(false),
            MoneyField::new('minimumTotal')
                ->setLabel(t('label.minimum_total', [], 'payment'))
                ->setHelp(t('help.discount_minimum', [], 'payment'))
                ->setCurrency($this->currency())
                ->setStoredAsCents(),
            IntegerField::new('maxUses')
                ->setLabel(t('label.max_uses', [], 'payment'))
                ->setHelp(t('help.discount_max_uses', [], 'payment')),
            // Raised by the orders holding the code alone (see BasketCodeService::claim()), so an admin never has to keep it
            IntegerField::new('usedCount')
                ->setLabel(t('label.used_count', [], 'payment'))
                ->setFormTypeOption('disabled', 'disabled'),
            BooleanField::new('active')
                ->setLabel(t('label.active', [], 'payment')),
            BooleanField::new('testMode')
                ->setLabel(t('label.test', [], 'payment'))
                ->setHelp(t('help.code_test_mode', [], 'payment'))
                ->renderAsSwitch(false)
                ->hideOnForm(),
            DateTimeField::new('creation')
                ->setLabel(t('label.creation', [], 'payment'))
                ->hideOnForm(),
        ];
    }

    // The shop's own currency, which is what the minimum of this screen is read in
    private function currency(): string
    {
        $currency = strtoupper(trim((string) $this->configService->get('shop-currency')));

        return '' === $currency ? 'EUR' : $currency;
    }
}
