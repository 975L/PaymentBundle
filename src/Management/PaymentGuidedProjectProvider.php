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
use c975L\ConfigBundle\Management\AbstractGuidedProjectProvider;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Controller\Management\AuthorStatementController;
use c975L\PaymentBundle\Controller\Management\BasketCrudController;
use c975L\PaymentBundle\Controller\Management\DiscountCrudController;
use c975L\PaymentBundle\Controller\Management\GiftCardCrudController;
use c975L\PaymentBundle\Controller\Management\PaymentCrudController;
use c975L\PaymentBundle\Controller\Management\ShippingZoneCrudController;
use c975L\PaymentBundle\Controller\Management\SubscriptionCrudController;
use c975L\PaymentBundle\Enum\BasketStatus;
use c975L\PaymentBundle\Registry\AuthorStatementProviderRegistry;
use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;
use c975L\PaymentBundle\Security\AuthorStatementVoter;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Form\Type\ComparisonType;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

// This bundle's guided projects, running the 7000 block GuidedProjectProviderInterface reserves them - the same docblock stating every other bundle's, so a range is read there rather than recopied here. Only the opening step of each carries an url: from there the parcours walks the screen the user has been sent to, highlighting the button or the field they are meant to use next - one they click themselves, which brings the panel back on that very step (see ConfigBundle's assets/js/guided-project.js)
class PaymentGuidedProjectProvider extends AbstractGuidedProjectProvider
{
    protected const string TRANSLATION_DOMAIN = 'payment';

    // The configuration group the shop's settings are declared in (see configs.json), not a translation domain
    private const string SHOP_GROUP = 'shop';

    // A visible row of this bundle's checks on ConfigBundle's health check screen, the table's own filter hiding rows rather than removing them
    private const string INTEGRITY_ROW = 'tr[data-kind="' . BasketIntegrityHealthCheckProvider::KIND . '"]:not([hidden])';

    public function __construct(
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly ConfigServiceInterface $configService,
        private readonly SubscriptionOfferRegistry $offerRegistry,
        private readonly AuthorStatementProviderRegistry $authorStatementRegistry,
    ) {
    }

    public function getGuidedProjects(): array
    {
        return [
            $this->gatewaySetupProject(),
            $this->inAppSetupProject(),
            $this->shopIdentityProject(),
            $this->orderEmailsProject(),
            $this->testModeProject(),
            $this->transactionReviewProject(),
            $this->refundCheckProject(),
            $this->chargedUndeliveredProject(),
            ...$this->subscriptionReviewProject(),
            ...$this->authorStatementProject(),
            $this->paymentLinkProject(),
            $this->giftCardIssueProject(),
            $this->discountCodeProject(),
            $this->shippingGridProject(),
            $this->shippingProject(),
            $this->archivedInvoiceProject(),
            $this->basketIntegrityProject(),
            $this->exportProject(),
        ];
    }

    // The very first gesture of a shop: nothing is charged until a provider's keys are stored, and they live among the sensitive entries of ConfigBundle's own screen rather than on any screen of this bundle
    private function gatewaySetupProject(): array
    {
        // Ahead of the test mode, which rehearses against keys this parcours is the one storing
        return self::project('payment_gateway_setup', 7005, $this->roleNeeded(), [
            // The keys are sensitive entries, which ConfigCrudController lists apart from the rest of their group and only once asked to (see its showSensitive toggle)
            ['key' => 'open', 'url' => $this->configUrl('payment', true)],
            ['key' => 'key', 'highlight' => '.action-edit'],
            ['key' => 'value', 'highlight' => '[data-guided-config-value]'],
            ['key' => 'webhook'],
            // The parcours opened on the sensitive entries, so the setting it names is one toggle away - an attribute ConfigBundle poses on that button for this very step
            ['key' => 'default', 'highlight' => '[data-config-sensitive-toggle]'],
            // The health check screen is another one entirely, so the parcours names it rather than walking to it - see GatewayHealthCheckProvider
            ['key' => 'check'],
        ]);
    }

    // Selling inside the mobile app: Apple and Google take the money, so there is no gateway here, only their keys - among the payment group's sensitive entries, as the gateway's are - the url each store announces a refund to, and the catalogue the console writes for them
    private function inAppSetupProject(): array
    {
        // Next to the gateway's keys, the other way the site gets paid, ahead of the shop's identity
        return self::project('payment_in_app_setup', 7006, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->configUrl('payment', true)],
            ['key' => 'key', 'highlight' => '.action-edit'],
            ['key' => 'value', 'highlight' => '[data-guided-config-value]'],
            // Declared in App Store Connect and in Google Cloud, so the parcours names the urls rather than walking to them
            ['key' => 'notifications'],
            // Not a sensitive entry, so the screen this parcours opened does not list it: named rather than walked to
            ['key' => 'sandbox'],
            // A console command, named for the same reason
            ['key' => 'publish'],
        ]);
    }

    // What the shop calls itself, charges in and prints on its invoices, written before the first order rather than read off an invoice already sent
    private function shopIdentityProject(): array
    {
        // Next to the keys, ahead of the test mode, the rehearsal order being written in this currency and numbered with this prefix
        return self::project('payment_shop_identity', 7007, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->configUrl(self::SHOP_GROUP)],
            ['key' => 'key', 'highlight' => '.action-edit'],
            ['key' => 'value', 'highlight' => '[data-guided-config-value]'],
            ['key' => 'invoice'],
        ]);
    }

    // Who the order emails come from: the sender is required for any of them to leave, and it sits among the non-sensitive entries of the payment group, which the keys' parcours only opens with the sensitive ones showing
    private function orderEmailsProject(): array
    {
        // Next to the shop's identity, ahead of the test mode, whose rehearsal order sends its confirmation from this address
        return self::project('payment_order_emails', 7008, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->configUrl('payment')],
            ['key' => 'key', 'highlight' => '.action-edit'],
            ['key' => 'value', 'highlight' => '[data-guided-config-value]'],
            ['key' => 'done'],
        ]);
    }

    // Rehearsed against the test keys before a real customer ever reaches the checkout
    private function testModeProject(): array
    {
        return self::project('payment_test_mode', 7010, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->urlGenerator->generate('management')],
            ['key' => 'enable', 'highlight' => 'form[action$="/payment/test-mode-toggle"] button'],
            ['key' => 'check'],
            ['key' => 'disable', 'highlight' => 'form[action$="/payment/test-mode-toggle"] button'],
            ['key' => 'done'],
        ]);
    }

    // A payment is read-only from the back office - reconciling it means finding it here, then following it to the provider that actually charged it
    private function transactionReviewProject(): array
    {
        return self::project('payment_transaction_review', 7020, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl(PaymentCrudController::class)],
            ['key' => 'detail', 'highlight' => '.action-detail'],
            ['key' => 'provider'],
            ['key' => 'basket'],
        ]);
    }

    // A subscription is charged and changed at the provider, mirrored here: reading one answers a member - what they took, how far it is paid, whether it renews - each period paid being an order of its own. Offered only on a site selling subscriptions
    /** @return list<array<string, mixed>> */
    private function subscriptionReviewProject(): array
    {
        if ($this->offerRegistry->isEmpty()) {
            return [];
        }

        return [[
            'slug' => 'payment-subscription-review',
            'label' => 'label.guided_project_payment_subscription_review',
            'description' => 'description.guided_project_payment_subscription_review',
            'translation_domain' => 'payment',
            // Beside the payments it is read with, before the payment links
            'order' => 7028,
            'role' => $this->roleNeeded(),
            'steps' => [
                [
                    'label' => 'label.guided_step_payment_subscription_review_open',
                    'description' => 'description.guided_step_payment_subscription_review_open',
                    'narration' => 'narration.guided_step_payment_subscription_review_open',
                    'url' => $this->indexUrl(SubscriptionCrudController::class),
                ],
                [
                    'label' => 'label.guided_step_payment_subscription_review_detail',
                    'description' => 'description.guided_step_payment_subscription_review_detail',
                    'narration' => 'narration.guided_step_payment_subscription_review_detail',
                    'highlight' => '.action-detail',
                ],
                [
                    'label' => 'label.guided_step_payment_subscription_review_orders',
                    'description' => 'description.guided_step_payment_subscription_review_orders',
                    'narration' => 'narration.guided_step_payment_subscription_review_orders',
                ],
            ],
        ]];
    }

    // What each author is owed for a month, read before paying them on their invoice: the staff read every author, an author their own lines. Offered only on a site selling works of authors
    /** @return list<array<string, mixed>> */
    private function authorStatementProject(): array
    {
        if ($this->authorStatementRegistry->isEmpty()) {
            return [];
        }

        return [[
            'slug' => 'payment-author-statement',
            'label' => 'label.guided_project_payment_author_statement',
            'description' => 'description.guided_project_payment_author_statement',
            'translation_domain' => 'payment',
            // Beside the payments and subscriptions it is read from, before the payment links
            'order' => 7029,
            'role' => AuthorStatementVoter::READ,
            'steps' => [
                [
                    'label' => 'label.guided_step_payment_author_statement_open',
                    'description' => 'description.guided_step_payment_author_statement_open',
                    'narration' => 'narration.guided_step_payment_author_statement_open',
                    'url' => $this->urlGenerator->generate(AuthorStatementController::ROUTE),
                ],
                [
                    'label' => 'label.guided_step_payment_author_statement_month',
                    'description' => 'description.guided_step_payment_author_statement_month',
                    'narration' => 'narration.guided_step_payment_author_statement_month',
                ],
                [
                    'label' => 'label.guided_step_payment_author_statement_totals',
                    'description' => 'description.guided_step_payment_author_statement_totals',
                    'narration' => 'narration.guided_step_payment_author_statement_totals',
                ],
            ],
        ]];
    }

    // A refund is made at the provider and read off its webhook: this says what the site did with it, starting from the orders the dashboard's partial refunds alert opens on
    private function refundCheckProject(): array
    {
        // Next to the payments' reconciliation, a refund being the same money read the other way
        return self::project('payment_refund_check', 7025, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl(BasketCrudController::class, ['filters' => ['refundedAmount' => ['comparison' => ComparisonType::GT, 'value' => 0]]])],
            ['key' => 'detail', 'highlight' => '.action-detail'],
            ['key' => 'fields'],
        ]);
    }

    // What the dashboard's alert on orders charged and not delivered sends the shop to do: deliver them again from their own line once the cause is settled, or hand the money back
    private function chargedUndeliveredProject(): array
    {
        // Next to the refunds, a refund being the other way out of such an order
        return self::project('payment_charged_undelivered', 7027, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl(BasketCrudController::class, ['filters' => ['status' => ['comparison' => ComparisonType::EQ, 'value' => BasketStatus::Validated->value]]])],
            ['key' => 'retry', 'highlight' => '.action-retryDelivery'],
            ['key' => 'refund'],
        ]);
    }

    // Being paid for something the catalogue does not sell, which is the one order an admin writes themselves rather than reads
    private function paymentLinkProject(): array
    {
        return self::project('payment_payment_link', 7030, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl(BasketCrudController::class)],
            ['key' => 'start', 'highlight' => '.action-paymentLink'],
            ['key' => 'label', 'highlight' => '#form_label'],
            ['key' => 'amount', 'highlight' => '#form_amount'],
            ['key' => 'email', 'highlight' => '#form_email'],
            ['key' => 'description', 'highlight' => '#form_description'],
            ['key' => 'create', 'highlight' => '#form_create'],
        ]);
    }

    // Minting a card outside any sale, its code shown in the flash it lands back on and kept in the card listing, then switching one off once it is reported lost or stolen
    private function giftCardIssueProject(): array
    {
        return self::project('payment_gift_card_issue', 7040, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl(GiftCardCrudController::class)],
            ['key' => 'start', 'highlight' => '.action-issue'],
            ['key' => 'amount', 'highlight' => '#form_amount'],
            ['key' => 'validity', 'highlight' => '#form_validUntil'],
            ['key' => 'confirm', 'highlight' => '#form_issue'],
            ['key' => 'code'],
            // The card's address shows on its detail page only, the one support is asked for the day a customer loses the message it was sent in
            ['key' => 'link', 'highlight' => '.action-detail'],
            ['key' => 'edit', 'highlight' => '.action-edit'],
            ['key' => 'deactivate', 'highlight' => '#GiftCard_active'],
            ['key' => 'save', 'highlight' => '.action-saveAndReturn'],
        ]);
    }

    // Writing a promotional code, whose two fields decide each other: what "value" holds is read by the kind chosen above it
    private function discountCodeProject(): array
    {
        return self::project('payment_discount_code', 7050, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl(DiscountCrudController::class)],
            ['key' => 'new', 'highlight' => '.action-new'],
            ['key' => 'code', 'highlight' => '#Discount_code'],
            ['key' => 'kind', 'highlight' => '#Discount_kind'],
            ['key' => 'value', 'highlight' => '#Discount_value'],
            ['key' => 'limits', 'highlight' => '#Discount_maxUses'],
            ['key' => 'active', 'highlight' => '#Discount_active'],
            ['key' => 'save', 'highlight' => '.action-saveAndReturn'],
            ['key' => 'live'],
        ]);
    }

    // What the shop charges to post a parcel, written once before the first order rather than discovered on a month of them - and the one screen whose emptiness costs money in silence, an unwritten grid posting everything free
    private function shippingGridProject(): array
    {
        // Just before the parcel round it makes possible: nothing can be posted at a price the grid does not state
        return self::project('payment_shipping_grid', 7055, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl(ShippingZoneCrudController::class)],
            ['key' => 'new', 'highlight' => '.action-new'],
            ['key' => 'name', 'highlight' => '#ShippingZone_name'],
            // A multiple ChoiceField is drawn by TomSelect, which hides the original select: the highlight goes to the widget drawn next to it
            ['key' => 'countries', 'highlight' => '#ShippingZone_countries + .ts-wrapper'],
            ['key' => 'rates', 'highlight' => '[data-shipping-rates]'],
            ['key' => 'active', 'highlight' => '#ShippingZone_active'],
            // The health check screen is another one entirely and only the opening step may carry an url, so the parcours names it rather than walking to it - see ShippingHealthCheckProvider for what it reports
            ['key' => 'check'],
        ]);
    }

    // The parcels of the day, from the orders that owe one to the email telling the customer they are on their way
    private function shippingProject(): array
    {
        return self::project('payment_shipping', 7060, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl(BasketCrudController::class)],
            ['key' => 'filter', 'highlight' => '.action-filterPaid'],
            ['key' => 'labels', 'highlight' => '.action-shippingLabels'],
            ['key' => 'send', 'highlight' => '.action-sendPhysicalItems'],
            ['key' => 'done'],
        ]);
    }

    // An order two years old has left the list without leaving the shop: kept for its ten years, it is asked for again the day a customer needs their invoice back
    private function archivedInvoiceProject(): array
    {
        // After the parcel round: an order is archived once paid or shipped, which is where the life of an order ends on the back office
        return self::project('payment_archived_invoice', 7065, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl(BasketCrudController::class)],
            ['key' => 'filter', 'highlight' => '.action-filterArchived'],
            ['key' => 'search', 'highlight' => '.form-action-search'],
            ['key' => 'invoice', 'highlight' => '.action-invoice'],
        ]);
    }

    // The six weekly checks are run by a scheduler nobody watches - what is missing is the habit of reading what they found, and of following each count to the orders behind it
    private function basketIntegrityProject(): array
    {
        return self::project('payment_basket_integrity', 7070, $this->roleNeeded(), [
            // ConfigBundle's own screen, this bundle only filling six of its rows: the checks are the shop's, the page they land on is the site's
            ['key' => 'open', 'url' => $this->urlGenerator->generate('management_health_check_index')],
            ['key' => 'run', 'highlight' => 'form[action$="/health-check/run"] button'],
            // The table opens on what is left to handle (see ConfigBundle's health-check-table controller), so on a healthy shop every row of this bundle starts hidden
            ['key' => 'status', 'highlight' => '[data-health-check-table-target="status"]'],
            // The rows carry their kind as a data attribute for the table's own filtering (see ConfigBundle's health-check-table controller), which is what lets a parcours point at this bundle's six among everything else the page lists
            ['key' => 'rows', 'highlight' => self::INTEGRITY_ROW],
            // Every row of the page carries these, whatever its kind: scoped to this bundle's visible rows, or the first check of the page would be the one highlighted
            ['key' => 'offenders', 'highlight' => self::INTEGRITY_ROW . ' .health-check-advice-items'],
            ['key' => 'acknowledge', 'highlight' => self::INTEGRITY_ROW . ' [data-health-check-acknowledge]'],
            ['key' => 'done'],
        ]);
    }

    // The orders leaving the site as a flat table, for the accountant or another tool - never as an archive to re-import (see BasketCrudController's export group)
    private function exportProject(): array
    {
        return self::project('payment_export', 7080, $this->roleNeeded(), [
            ['key' => 'open', 'url' => $this->indexUrl(BasketCrudController::class)],
            // EasyAdmin renders a group as a dropdown carrying its name as a data attribute, not as an `action-<name>` class
            ['key' => 'format', 'highlight' => '[data-action-group-name="export"]'],
            ['key' => 'payments'],
        ]);
    }

    // ConfigBundle's screen on one group, with its sensitive entries listed when the parcours is after a key
    private function configUrl(string $group, bool $showSensitive = false): string
    {
        return $this->indexUrl(ConfigCrudController::class, ['group' => $group, ...($showSensitive ? ['showSensitive' => 1] : [])]);
    }

    // The list of a screen, its parameters narrowing it down
    /** @param array<string, mixed> $parameters */
    private function indexUrl(string $controller, array $parameters = []): string
    {
        $generator = $this->adminUrlGenerator
            ->unsetAll()
            ->setController($controller)
            ->setAction(Action::INDEX);

        foreach ($parameters as $name => $value) {
            $generator->set($name, $value);
        }

        return $generator->generateUrl();
    }

    // The role every payment management screen sits behind, the same ConfigBundle entry its controllers read (see PaymentCrudController, BasketCrudController) - a parcours walking screens the user can't open reads as a broken one
    private function roleNeeded(): string
    {
        return (string) $this->configService->get('site-role-admin');
    }
}
