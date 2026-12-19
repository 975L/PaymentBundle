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
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Enum\BasketStatus;
use c975L\PaymentBundle\Exception\PaymentUnavailableException;
use c975L\PaymentBundle\Repository\BasketRepository;
use c975L\PaymentBundle\Service\BasketServiceInterface;
use Mcp\Server\Exception\ToolCallException;

// What an administrator does to the orders from their screen, through the same BasketService: a parcel marked as sent (the customer emailed), an order charged and not delivered delivered again, a payment link written for something the catalogue does not sell
class PaymentOrderActions
{
    public function __construct(
        private readonly PaymentMcpAccess $access,
        private readonly BasketRepository $basketRepository,
        private readonly BasketServiceInterface $basketService,
    ) {
    }

    /** @return iterable<McpTool> */
    public function getMcpTools(): iterable
    {
        yield new McpTool('payment_order_ship', 'Mark as sent', 'Marks the parcel of a paid order as sent, its products or its crowdfunding counterparts, and emails the customer, once: a parcel already sent is refused; the order is shipped once every parcel has left.', $this->ship(...), true);
        yield new McpTool('payment_order_redeliver', 'Deliver again', 'Delivers again an order charged and not delivered, once its cause is settled, as the screen\'s button does.', $this->redeliver(...), true);
        yield new McpTool('payment_link_create', 'Payment link', 'Writes an order for something the catalogue does not sell and gives the address to send whoever settles it, an amount in cents.', $this->link(...), true);
    }

    // The parcel of a paid order marked as sent, the customer emailed
    /**
     * @param string $number the order's number
     * @param string $type   product for its products, crowdfunding for its counterparts
     *
     * @return array{number: ?string, status: string, itemsShipped: ?string, counterpartsShipped: ?string}
     */
    public function ship(string $number, string $type): array
    {
        $this->access->guard();
        if (!\in_array($type, ['product', 'crowdfunding'], true)) {
            throw new ToolCallException('The type is product or crowdfunding.');
        }
        if (!$this->awaits($this->order($number), $type)) {
            throw new ToolCallException('This order is not paid, or carries no such parcel still to send.');
        }
        $basket = $this->basketService->itemsShipped(trim($number), $type);

        return ['number' => $basket->getNumber(), 'status' => $basket->getStatus()->value, 'itemsShipped' => $basket->getItemsShipped()?->format('Y-m-d H:i'), 'counterpartsShipped' => $basket->getCounterpartsShipped()?->format('Y-m-d H:i')];
    }

    // An order charged and not delivered delivered again, a provider throwing again said rather than raised
    /**
     * @param string $number the order's number
     *
     * @return array{number: ?string, delivered: bool}
     */
    public function redeliver(string $number): array
    {
        $this->access->guard();
        $basket = $this->order($number);
        if (!$basket->isChargedUndelivered()) {
            throw new ToolCallException('This order is not charged and waiting for its delivery.');
        }
        try {
            $this->basketService->paid($basket);
            $delivered = $basket->getStatus()->isSettled();
        } catch (\Throwable) {
            $delivered = false;
        }

        return ['number' => $basket->getNumber(), 'delivered' => $delivered];
    }

    // An order written for something the catalogue does not sell, and the address its payer settles it at
    /**
     * @param string  $label       what is paid for, as the payer reads it
     * @param int     $amount      the amount in cents
     * @param string  $email       the payer's email address
     * @param ?string $description more words for the payer
     *
     * @return array{url: string}
     */
    public function link(string $label, int $amount, string $email, ?string $description = null): array
    {
        $this->access->guard();
        if ('' === trim($label) || false === filter_var(trim($email), \FILTER_VALIDATE_EMAIL)) {
            throw new ToolCallException('A payment link takes a label and a valid email address.');
        }
        try {
            return ['url' => $this->basketService->createPaymentLink(trim($label), $amount, trim($email), null === $description ? null : trim($description))];
        } catch (\InvalidArgumentException | PaymentUnavailableException $exception) {
            throw new ToolCallException($exception->getMessage());
        }
    }

    // Whether a paid order still has that parcel to send: a call repeated after a timeout neither stamps it again nor emails the customer twice
    private function awaits(Basket $basket, string $type): bool
    {
        $flag = 'product' === $type ? Basket::CONTENT_FLAG_PHYSICAL : Basket::CONTENT_FLAG_CF_SHIPPING;
        $shipped = 'product' === $type ? $basket->getItemsShipped() : $basket->getCounterpartsShipped();

        return BasketStatus::Paid === $basket->getStatus() && 0 !== ($basket->getContentFlags() & $flag) && null === $shipped;
    }

    // An order by its number
    private function order(string $number): Basket
    {
        $basket = $this->basketRepository->findOneBy(['number' => trim($number)]);
        if (!$basket instanceof Basket || !$basket->isOrder()) {
            throw new ToolCallException(sprintf('No order %s.', $number));
        }

        return $basket;
    }
}
