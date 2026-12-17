<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Mcp;

use c975L\ConfigBundle\Mcp\McpTool;
use c975L\ConfigBundle\Mcp\McpToolProviderInterface;
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Entity\Discount;
use c975L\PaymentBundle\Entity\Payment;
use c975L\PaymentBundle\Repository\DiscountRepository;
use c975L\PaymentBundle\Repository\PaymentRepository;
use Mcp\Server\Exception\ToolCallException;

// The payments and discount codes on the site's MCP endpoint, for an account administering them on the back office: read only, no refund, capture or code ever written, no customer identity nor address given - the orders' tools joined from PaymentOrderTools, the author statement's from AuthorStatementTools under its own bar
class PaymentMcpProvider implements McpToolProviderInterface
{
    // Rows a list gives at most
    public const int LIMIT = 50;

    public function __construct(
        private readonly PaymentRepository $paymentRepository,
        private readonly DiscountRepository $discountRepository,
        private readonly PaymentMcpAccess $access,
        private readonly PaymentOrderTools $orderTools,
        private readonly PaymentAdminTools $adminTools,
        private readonly PaymentOrderActions $orderActions,
        private readonly AuthorStatementTools $authorStatementTools,
    ) {
    }

    // Key of the payments for the agent tokens
    public function getMcpKey(): string
    {
        return 'payment';
    }

    // How the payments' tools go together
    public function getMcpInstructions(): string
    {
        return 'Payments and orders are read, amounts in cents of their currency; every tool is an administrator\'s but the author statement, read by the staff and, their own lines only, by an author. An order is read by its number, which a payment names. On a site selling subscriptions, they are read too, each period paid being an order. An agent marks a parcel as sent (the customer emailed), delivers again an order charged and not delivered, writes a payment link, writes discount codes, issues and switches off gift cards (their codes masked once issued) and keeps the shipping zones. Refunds and captures are made at the payment provider, invoices and labels printed from the back office.';
    }

    // The tools of the payments, those writing an administrator's like the reading ones
    public function getMcpTools(): iterable
    {
        yield new McpTool('payment_list', 'Payments', 'The latest payments, gone through or not, with amount, provider, date and the status of the order they pay.', $this->list(...));
        yield new McpTool('payment_get', 'Payment', 'A payment with its provider transaction and its order: totals, discount, refund, invoice, country.', $this->get(...));
        yield new McpTool('payment_discount_list', 'Discount codes', 'The discount codes whose code holds the search words, every code without them, with their value, validity and uses.', $this->discounts(...));
        yield from $this->orderTools->getMcpTools();
        yield from $this->orderActions->getMcpTools();
        yield from $this->adminTools->getMcpTools();
        yield from $this->authorStatementTools->getMcpTools();
    }

    // The latest payments, only those gone through or not when asked
    /**
     * @param ?bool $finished true for the payments gone through, false for those that did not, none for both
     *
     * @return list<array{id: ?int, amount: ?int, currency: ?string, finished: bool, gateway: ?string, method: ?string, created: ?string, order: ?string, status: ?string, test: bool}>
     */
    public function list(?bool $finished = null): array
    {
        $this->access->guard();
        $builder = $this->paymentRepository->createQueryBuilder('p')
            ->leftJoin('p.baskets', 'b')
            ->addSelect('b')
            ->orderBy('p.creation', \SortDirection::Descending)
            ->setMaxResults(self::LIMIT);
        if (null !== $finished) {
            $builder->andWhere('p.isFinished = :finished')->setParameter('finished', $finished);
        }

        return array_map($this->summary(...), $builder->getQuery()->getResult());
    }

    // A payment with its provider transaction and the figures of its order
    /**
     * @param int $payment id of the payment
     *
     * @return array{id: ?int, amount: ?int, currency: ?string, finished: bool, gateway: ?string, method: ?string, created: ?string, order: ?string, status: ?string, test: bool, transaction: ?string, modified: ?string, total: ?int, shipping: ?int, discountCode: ?string, discountAmount: ?int, refundedAmount: ?int, refunded: ?string, invoice: ?string, country: ?string}
     */
    public function get(int $payment): array
    {
        $this->access->guard();
        $found = $this->paymentRepository->find($payment);
        if (!$found instanceof Payment) {
            throw new ToolCallException(sprintf('No payment %d.', $payment));
        }
        $basket = $found->getBasket();

        return [
            ...$this->summary($found),
            'transaction' => $found->getTransactionId(),
            'modified' => $found->getModification()?->format('Y-m-d H:i'),
            'total' => $basket?->getTotal(),
            'shipping' => $basket?->getShipping(),
            'discountCode' => $basket instanceof Basket ? PaymentOrderTools::code($basket) : null,
            'discountAmount' => $basket?->getDiscountAmount(),
            'refundedAmount' => $basket?->getRefundedAmount(),
            'refunded' => $basket?->getRefundedAt()?->format('Y-m-d H:i'),
            'invoice' => $basket?->getInvoiceNumber(),
            'country' => $basket?->getCountry(),
        ];
    }

    // The discount codes holding the words, every one without them, the latest first
    /**
     * @param ?string $search words looked for in the codes
     *
     * @return list<array{id: ?int, code: ?string, kind: string, value: int, currency: ?string, minimumTotal: int, validFrom: ?string, validUntil: ?string, maxUses: int, usedCount: int, active: bool, test: bool}>
     */
    public function discounts(?string $search = null): array
    {
        $this->access->guard();
        $builder = $this->discountRepository->createQueryBuilder('d')
            ->orderBy('d.creation', \SortDirection::Descending)
            ->setMaxResults(self::LIMIT);
        if ('' !== trim((string) $search)) {
            $builder->andWhere('d.code LIKE :words')->setParameter('words', '%' . addcslashes(mb_strtoupper(trim((string) $search)), '%_\\') . '%');
        }

        return array_map($this->discount(...), $builder->getQuery()->getResult());
    }

    // A payment in a list, its order named by its number, never by its customer
    /** @return array{id: ?int, amount: ?int, currency: ?string, finished: bool, gateway: ?string, method: ?string, created: ?string, order: ?string, status: ?string, test: bool} */
    private function summary(Payment $payment): array
    {
        $basket = $payment->getBasket();

        return [
            'id' => $payment->getId(),
            'amount' => $payment->getAmount(),
            'currency' => $payment->getCurrency(),
            'finished' => true === $payment->isFinished(),
            'gateway' => $payment->getGateway(),
            'method' => $payment->getPaymentMethod(),
            'created' => $payment->getCreation()?->format('Y-m-d H:i'),
            'order' => $basket?->getNumber(),
            'status' => $basket?->getStatus()->value,
            'test' => true === $basket?->isTestMode(),
        ];
    }

    // A discount code in a list, a value in percent or in cents after its kind, no maximum of uses for zero
    /** @return array{id: ?int, code: ?string, kind: string, value: int, currency: ?string, minimumTotal: int, validFrom: ?string, validUntil: ?string, maxUses: int, usedCount: int, active: bool, test: bool} */
    private function discount(Discount $discount): array
    {
        return [
            'id' => $discount->getId(),
            'code' => $discount->getCode(),
            'kind' => $discount->getKind(),
            'value' => $discount->getValue(),
            'currency' => $discount->getCurrency(),
            'minimumTotal' => $discount->getMinimumTotal(),
            'validFrom' => $discount->getValidFrom()?->format('Y-m-d H:i'),
            'validUntil' => $discount->getValidUntil()?->format('Y-m-d H:i'),
            'maxUses' => $discount->getMaxUses(),
            'usedCount' => $discount->getUsedCount(),
            'active' => $discount->isActive(),
            'test' => $discount->isTestMode(),
        ];
    }
}
