<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Mcp;

use c975L\ConfigBundle\Mcp\McpGuard;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Entity\Discount;
use c975L\PaymentBundle\Entity\GiftCard;
use c975L\PaymentBundle\Entity\Payment;
use c975L\PaymentBundle\Entity\ShippingZone;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Enum\BasketStatus;
use c975L\PaymentBundle\Enum\SubscriptionInterval;
use c975L\PaymentBundle\Mcp\PaymentAdminTools;
use c975L\PaymentBundle\Mcp\PaymentMcpAccess;
use c975L\PaymentBundle\Mcp\PaymentOrderActions;
use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;
use c975L\PaymentBundle\Repository\BasketRepository;
use c975L\PaymentBundle\Service\BasketServiceInterface;
use c975L\PaymentBundle\Service\GiftCardService;
use c975L\PaymentBundle\Service\PaymentTestModeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Mcp\Server\Exception\ToolCallException;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

// The administrator's money tools: codes born in the shop's mode and kept unique, gift cards masked once issued, zones and their rates, parcels marked as sent through the basket service
class PaymentAdminToolsTest extends TestCase
{
    /** @var list<object> */
    private array $persisted = [];

    /** @var list<object> */
    private array $removed = [];

    // A code born in the rehearsal mode the shop charges in, in upper case, a code another discount holds or an unknown field refused
    public function testSaveDiscount(): void
    {
        $tools = $this->tools(testMode: true, taken: new Discount());

        $this->assertStringContainsString('another discount', $this->refusal(static fn (): array => $tools->saveDiscount(null, ['code' => 'item-1'])));
        $this->assertStringContainsString('among code', $this->refusal(static fn (): array => $tools->saveDiscount(null, ['colour' => 'red'])));

        $saved = $this->tools(testMode: true)->saveDiscount(null, ['code' => ' item-1 ', 'kind' => 'amount', 'value' => '500', 'validUntil' => '2026-12-31']);
        $this->assertSame('ITEM-1', $saved['code']);
        $this->assertSame(500, $saved['value']);
        $this->assertTrue($saved['testMode']);
        $this->assertSame('2026-12-31', $saved['validUntil']);
        $this->assertInstanceOf(Discount::class, $this->persisted[0]);
        $this->assertSame('23:59:59', $this->persisted[0]->getValidUntil()?->format('H:i:s'));
    }

    // A number typed with decimals, a switch neither true nor false, or a code its constraints refuse, refused before the flush
    public function testSaveDiscountRefusals(): void
    {
        $tools = $this->tools();

        $this->assertStringContainsString('value is a whole number', $this->refusal(static fn (): array => $tools->saveDiscount(null, ['code' => 'item-1', 'value' => '1.9'])));
        $this->assertStringContainsString('true or false', $this->refusal(static fn (): array => $tools->saveDiscount(null, ['code' => 'item-1', 'active' => 'maybe'])));
        $this->assertFalse($tools->saveDiscount(null, ['code' => 'item-1', 'value' => 10, 'active' => 'false'])['active']);
        $this->assertStringContainsString('item-1 refused', $this->refusal(fn (): array => $this->tools(invalid: true)->saveDiscount(null, ['code' => 'item-1'])));
    }

    // A used code is switched off rather than deleted
    public function testDeleteDiscount(): void
    {
        $used = new Discount()->setUsedCount(3);
        $this->assertFalse($this->tools(rows: [Discount::class => $used])->deleteDiscount(1)['deleted']);
        $this->assertFalse($used->isActive());
        $this->assertSame([], $this->removed);

        $this->assertTrue($this->tools(rows: [Discount::class => new Discount()])->deleteDiscount(1)['deleted']);
    }

    // A gift card's code given once when issued, masked in the list, a card worth nothing refused
    public function testGiftCards(): void
    {
        $card = new GiftCard()->setCode('ABCD-EFGH-1234')->setInitialAmount(2000)->setBalance(2000);
        $giftCardService = $this->createStub(GiftCardService::class);
        $giftCardService->method('issue')->willReturn($card);
        $tools = $this->tools(giftCardService: $giftCardService);

        $this->assertSame('ABCD-EFGH-1234', $tools->issueGiftCard(2000)['code']);
        $this->assertStringContainsString('more than nothing', $this->refusal(static fn (): array => $tools->issueGiftCard(0)));
        $this->assertSame('…1234', $this->tools(rows: [GiftCard::class => $card])->editGiftCard(1, false, '2026-12-31')['code']);
        $this->assertFalse($card->isActive());
        $this->assertSame('2026-12-31 23:59:59', $card->getValidUntil()?->format('Y-m-d H:i:s'));
    }

    // A gift card issued in the shop's currency when none is given, one its constraints refuse never flushed
    public function testIssueGiftCard(): void
    {
        $giftCardService = $this->createMock(GiftCardService::class);
        $giftCardService->expects($this->exactly(2))->method('issue')->with(500, 'EUR')->willReturn(new GiftCard()->setCode('item-1'));

        $this->tools(giftCardService: $giftCardService)->issueGiftCard(500);
        $this->assertStringContainsString('item-1 refused', $this->refusal(fn (): array => $this->tools(giftCardService: $giftCardService, invalid: true)->issueGiftCard(500)));
    }

    // A zone's rates replaced by those given, its countries in upper case
    public function testSaveZone(): void
    {
        $zone = $this->tools()->saveZone(null, 'item-1', ['fr', 'be'], true, [['maxWeight' => 1000, 'price' => 700], ['price' => 1500]]);

        $this->assertSame(['FR', 'BE'], $zone['countries']);
        $this->assertSame([['maxWeight' => 1000, 'price' => 700], ['maxWeight' => null, 'price' => 1500]], $zone['rates']);
        $this->assertInstanceOf(ShippingZone::class, $this->persisted[0]);
    }

    // A rate without its price, or with a weight in decimals, refused rather than posted free
    public function testSaveZoneRefusals(): void
    {
        $tools = $this->tools();

        $this->assertStringContainsString('holds a price', $this->refusal(static fn (): array => $tools->saveZone(null, 'item-1', [], true, [['maxWeight' => 1000]])));
        $this->assertStringContainsString('maxWeight is a whole number', $this->refusal(static fn (): array => $tools->saveZone(null, 'item-1', [], true, [['maxWeight' => 1.5, 'price' => 700]])));
    }

    // A zone deleted with its rates, an unknown one refused
    public function testDeleteZone(): void
    {
        $this->assertSame(['id' => 1], $this->tools(rows: [ShippingZone::class => new ShippingZone()])->deleteZone(1));
        $this->assertInstanceOf(ShippingZone::class, $this->removed[0]);
        $this->assertStringContainsString('No shippingzone 2', $this->refusal(fn (): array => $this->tools()->deleteZone(2)));
    }

    // A paid parcel marked as sent through the basket service once, an unknown type or order, an unpaid order or a parcel already sent refused
    public function testShip(): void
    {
        $paid = new Basket()->setNumber('item-1')->setStatus(BasketStatus::Paid)->setContentFlags(Basket::CONTENT_FLAG_PHYSICAL);
        $sent = new Basket()->setNumber('item-3')->setStatus(BasketStatus::Paid)->setContentFlags(Basket::CONTENT_FLAG_PHYSICAL)->setItemsShipped(new \DateTimeImmutable());
        $basketService = $this->createMock(BasketServiceInterface::class);
        $basketService->expects($this->once())->method('itemsShipped')->with('item-1', 'product')->willReturn($paid);
        $actions = new PaymentOrderActions($this->access(), $this->baskets(['item-1' => $paid, 'item-3' => $sent]), $basketService);

        $actions->ship(' item-1 ', 'product');
        $this->assertStringContainsString('product or crowdfunding', $this->refusal(static fn (): array => $actions->ship('item-1', 'gift')));
        $this->assertStringContainsString('No order item-2', $this->refusal(static fn (): array => $actions->ship('item-2', 'product')));
        $this->assertStringContainsString('no such parcel', $this->refusal(static fn (): array => $actions->ship('item-1', 'crowdfunding')));
        $this->assertStringContainsString('no such parcel', $this->refusal(static fn (): array => $actions->ship('item-3', 'product')));
    }

    // An order charged and not delivered delivered again, a provider throwing again said, an order not waiting refused
    public function testRedeliver(): void
    {
        $charged = new Basket()->setNumber('item-1')->setStatus(BasketStatus::Validated)->setPayment(new Payment()->setFinished(true));
        $paid = new Basket()->setNumber('item-2')->setStatus(BasketStatus::Paid);
        $basketService = $this->createStub(BasketServiceInterface::class);
        $basketService->method('paid')->willReturnCallback(static function (Basket $basket): void {
            $basket->setStatus(BasketStatus::Paid);
        });
        $actions = new PaymentOrderActions($this->access(), $this->baskets(['item-1' => $charged, 'item-2' => $paid]), $basketService);

        $this->assertSame(['number' => 'item-1', 'delivered' => true], $actions->redeliver('item-1'));
        $this->assertStringContainsString('not charged', $this->refusal(static fn (): array => $actions->redeliver('item-2')));

        $throwing = $this->createStub(BasketServiceInterface::class);
        $throwing->method('paid')->willThrowException(new \RuntimeException('item-3'));
        $charged->setStatus(BasketStatus::Validated);
        $this->assertFalse(new PaymentOrderActions($this->access(), $this->baskets(['item-1' => $charged]), $throwing)->redeliver('item-1')['delivered']);
    }

    // A payment link refused without a label or a valid email address
    public function testLink(): void
    {
        $actions = new PaymentOrderActions($this->access(), $this->baskets([]), $this->createStub(BasketServiceInterface::class));

        $this->assertStringContainsString('valid email', $this->refusal(static fn (): array => $actions->link('item-3', 500, 'nobody')));
        $this->assertStringContainsString('valid email', $this->refusal(static fn (): array => $actions->link(' ', 500, 'item@example.com')));
    }

    // A subscription not started yet is read with its start
    public function testASubscriptionTellsItsStart(): void
    {
        $subscription = new Subscription('stripe', 'sub_1', 'cus_1', 'item-1', SubscriptionInterval::Month, 900, 'EUR')->setStartsAt(new \DateTimeImmutable('2027-01-15'));

        $this->assertSame('2027-01-15 00:00', $this->tools(subscriptions: [$subscription])->subscriptions()[0]['startsAt']);
    }

    // The orders given, found by their number
    /** @param array<string, Basket> $baskets */
    private function baskets(array $baskets): BasketRepository
    {
        $repository = $this->createStub(BasketRepository::class);
        $repository->method('findOneBy')->willReturnCallback(static fn (array $criteria): ?Basket => $baskets[$criteria['number']] ?? null);

        return $repository;
    }

    // The tools over the rows given, a code already holding the one typed, or constraints refusing every row, when asked
    /**
     * @param array<class-string, object> $rows
     * @param list<Subscription>          $subscriptions
     */
    private function tools(bool $testMode = false, ?Discount $taken = null, array $rows = [], ?GiftCardService $giftCardService = null, bool $invalid = false, array $subscriptions = []): PaymentAdminTools
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturn($taken);
        $repository->method('findBy')->willReturn($subscriptions);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);
        $entityManager->method('find')->willReturnCallback(static fn (string $class): ?object => $rows[$class] ?? null);
        $entityManager->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
        });
        $entityManager->method('remove')->willReturnCallback(function (object $entity): void {
            $this->removed[] = $entity;
        });
        $mode = $this->createStub(PaymentTestModeInterface::class);
        $mode->method('isEnabled')->willReturn($testMode);
        $validator = $this->createStub(ValidatorInterface::class);
        $validator->method('validate')->willReturn(new ConstraintViolationList($invalid ? [new ConstraintViolation('item-1 refused', null, [], null, 'code', null)] : []));
        $config = $this->createStub(ConfigServiceInterface::class);
        $config->method('get')->willReturn('eur');

        return new PaymentAdminTools($this->access(), new McpGuard($this->createStub(Security::class), $config, $validator), $giftCardService ?? $this->createStub(GiftCardService::class), $mode, $entityManager, $config, new SubscriptionOfferRegistry([]));
    }

    // The access of an administrator
    private function access(): PaymentMcpAccess
    {
        $config = $this->createStub(ConfigServiceInterface::class);
        $config->method('get')->willReturn('ROLE_ADMIN');
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturn(true);

        return new PaymentMcpAccess($config, $security);
    }

    // The message of the refusal a call ends on, the test failed when it ends on none
    private function refusal(callable $call): string
    {
        try {
            $call();
        } catch (ToolCallException $exception) {
            return $exception->getMessage();
        }

        $this->fail('The call was not refused.');
    }
}
