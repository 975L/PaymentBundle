<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Mcp;

use c975L\ConfigBundle\Mcp\McpGuard;
use c975L\ConfigBundle\Mcp\McpTool;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PaymentBundle\Entity\Discount;
use c975L\PaymentBundle\Entity\GiftCard;
use c975L\PaymentBundle\Entity\ShippingRate;
use c975L\PaymentBundle\Entity\ShippingZone;
use c975L\PaymentBundle\Entity\StorePurchase;
use c975L\PaymentBundle\Entity\Subscription;
use c975L\PaymentBundle\Registry\SubscriptionOfferRegistry;
use c975L\PaymentBundle\Service\GiftCardService;
use c975L\PaymentBundle\Service\PaymentTestModeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Mcp\Server\Exception\ToolCallException;

// The money screens an administrator keeps, as on the back office: discount codes written, gift cards issued and switched off, shipping zones and their rates, the purchases made in the app read
class PaymentAdminTools
{
    // Rows a list gives at most
    private const int LIMIT = 50;

    // The fields of a discount code an agent writes
    private const array DISCOUNT_FIELDS = ['code', 'kind', 'value', 'currency', 'validFrom', 'validUntil', 'minimumTotal', 'maxUses', 'active'];

    public function __construct(
        private readonly PaymentMcpAccess $access,
        private readonly McpGuard $guard,
        private readonly GiftCardService $giftCardService,
        private readonly PaymentTestModeInterface $testMode,
        private readonly EntityManagerInterface $entityManager,
        private readonly ConfigServiceInterface $configService,
        private readonly SubscriptionOfferRegistry $offerRegistry,
    ) {
    }

    /** @return iterable<McpTool> */
    public function getMcpTools(): iterable
    {
        yield new McpTool('payment_discount_save', 'Save a discount code', 'Adds a discount code, born in the mode the shop charges in and given at least its code and value, or changes only the fields given of one: code, kind (percentage or amount), value (a percentage or cents), currency, validFrom, validUntil (YYYY-MM-DD, its last day included), minimumTotal in cents, maxUses (0 for no limit), active.', $this->saveDiscount(...), true);
        yield new McpTool('payment_discount_delete', 'Delete a discount code', 'Deletes a discount code no order has used; a used one is switched off instead.', $this->deleteDiscount(...), true, true);
        yield new McpTool('payment_gift_cards', 'Gift cards', 'The gift cards, the latest first, each code shown by its last four characters only, with its amount, balance, currency, end day and whether it is active.', $this->giftCards(...));
        yield new McpTool('payment_gift_card_issue', 'Issue a gift card', 'Issues a gift card outside any order, as the screen\'s button does, in the shop\'s currency and for the shop\'s default validity unless given; its code is given once, here, for the administrator to hand over.', $this->issueGiftCard(...), true);
        yield new McpTool('payment_gift_card_edit', 'Write a gift card', 'Switches a gift card on or off, or changes its last day, YYYY-MM-DD (included) or empty for none.', $this->editGiftCard(...), true);
        yield new McpTool('payment_shipping_zones', 'Shipping zones', 'The shipping zones, their countries, whether they are active and their rates by maximum weight in grams, prices in cents.', $this->zones(...));
        yield new McpTool('payment_shipping_zone_save', 'Save a shipping zone', 'Adds a shipping zone, given at least its name, or changes only what is given of one: name, countries (ISO codes, empty for the rest of the world), active, and rates, each a price in cents and a maxWeight in grams (none for any weight), which replace the others.', $this->saveZone(...), true);
        yield new McpTool('payment_shipping_zone_delete', 'Delete a shipping zone', 'Deletes a shipping zone and its rates.', $this->deleteZone(...), true, true);
        yield new McpTool('payment_store_purchases', 'App purchases', 'The purchases made in the mobile app, the latest first: store, product, buyer key, environment, whether delivered and refunded.', $this->storePurchases(...));
        // Only on a site selling subscriptions, the others' agents told nothing of them
        if (!$this->offerRegistry->isEmpty()) {
            yield new McpTool('payment_subscriptions', 'Subscriptions', 'The members\' subscriptions, the latest first, without who holds them: offer, monthly or yearly, amount in cents, status, start when the member kept their right of withdrawal (nothing charged nor opened before it), end of the period paid, whether the renewal is stopped and whether it is a test one. Each period paid is an order of its own, read with the orders\' tools.', $this->subscriptions(...));
        }
    }

    // A discount code added or the one named changed in the fields given only
    /**
     * @param ?int                 $discount id of the code changed, none to add one
     * @param array<string, mixed> $fields   among code, kind, value, currency, validFrom, validUntil, minimumTotal, maxUses and active
     *
     * @return array<string, mixed>
     */
    public function saveDiscount(?int $discount = null, array $fields = []): array
    {
        $this->access->guard();
        $unknown = array_diff(array_keys($fields), self::DISCOUNT_FIELDS);
        if ([] !== $unknown) {
            throw new ToolCallException(sprintf('The fields are among %s.', implode(', ', self::DISCOUNT_FIELDS)));
        }
        $row = null === $discount ? new Discount()->setTestMode($this->testMode->isEnabled()) : $this->found(Discount::class, $discount);
        $this->fillDiscountTexts($row, $fields);
        $this->fillDiscountNumbers($row, $fields);
        $this->guard->valid($row);
        if (null === $row->getId()) {
            $this->entityManager->persist($row);
        }
        $this->entityManager->flush();

        return self::discount($row);
    }

    // A discount code deleted when no order used it, switched off otherwise
    /**
     * @param int $discount id of the code
     *
     * @return array{id: int, deleted: bool}
     */
    public function deleteDiscount(int $discount): array
    {
        $this->access->guard();
        $row = $this->found(Discount::class, $discount);
        if ($row->getUsedCount() > 0) {
            $row->setActive(false);
            $this->entityManager->flush();

            return ['id' => $discount, 'deleted' => false];
        }
        $this->entityManager->remove($row);
        $this->entityManager->flush();

        return ['id' => $discount, 'deleted' => true];
    }

    // The gift cards, their codes masked
    /** @return list<array<string, mixed>> */
    public function giftCards(): array
    {
        $this->access->guard();

        return array_map(self::giftCard(...), $this->entityManager->getRepository(GiftCard::class)->findBy([], ['creation' => 'DESC'], self::LIMIT));
    }

    // A gift card issued outside any order, its code given once
    /**
     * @param int     $amount     its amount in cents
     * @param ?string $currency   its currency, the shop's when none
     * @param ?string $validUntil its last day, YYYY-MM-DD, none for the shop's default validity
     *
     * @return array<string, mixed>
     */
    public function issueGiftCard(int $amount, ?string $currency = null, ?string $validUntil = null): array
    {
        $this->access->guard();
        if ($amount <= 0) {
            throw new ToolCallException('A gift card is worth more than nothing.');
        }
        $card = $this->giftCardService->issue($amount, strtoupper(trim((string) $currency)) ?: strtoupper(trim((string) $this->configService->get('shop-currency'))), null, $this->access->day($validUntil));
        $this->guard->valid($card);
        $this->entityManager->flush();

        return [...self::giftCard($card), 'code' => $card->getCode()];
    }

    // A gift card switched on or off, or given another last day
    /**
     * @param int     $giftCard   id of the card
     * @param ?bool   $active     whether it can be spent
     * @param ?string $validUntil its last day, YYYY-MM-DD, empty for none
     *
     * @return array<string, mixed>
     */
    public function editGiftCard(int $giftCard, ?bool $active = null, ?string $validUntil = null): array
    {
        $this->access->guard();
        $card = $this->found(GiftCard::class, $giftCard);
        if (null !== $active) {
            $card->setActive($active);
        }
        if (null !== $validUntil) {
            $card->setValidUntil($this->access->lastDay($validUntil));
        }
        $this->guard->valid($card);
        $this->entityManager->flush();

        return self::giftCard($card);
    }

    // The shipping zones with their rates
    /** @return list<array<string, mixed>> */
    public function zones(): array
    {
        $this->access->guard();

        return array_map(self::zone(...), $this->entityManager->getRepository(ShippingZone::class)->findBy([], ['name' => 'ASC']));
    }

    // A shipping zone added or the one named changed in what is given only, the rates given replacing the others
    /**
     * @param ?int                        $zone      id of the zone changed, none to add one
     * @param ?string                     $name      its name
     * @param ?list<string>               $countries ISO codes of its countries, empty for the rest of the world
     * @param ?bool                       $active    whether it is offered
     * @param ?list<array<string, mixed>> $rates     each a maxWeight in grams (none for any weight) and a price in cents
     *
     * @return array<string, mixed>
     */
    public function saveZone(?int $zone = null, ?string $name = null, ?array $countries = null, ?bool $active = null, ?array $rates = null): array
    {
        $this->access->guard();
        $row = null === $zone ? new ShippingZone() : $this->found(ShippingZone::class, $zone);
        if (null !== $name) {
            $row->setName(trim($name));
        }
        if (null !== $countries) {
            $row->setCountries(array_map(static fn (string $country): string => strtoupper(trim($country)), $countries));
        }
        if (null !== $active) {
            $row->setActive($active);
        }
        if (null !== $rates) {
            $this->replaceRates($row, $rates);
        }
        $this->guard->valid($row);
        if (null === $row->getId()) {
            $this->entityManager->persist($row);
        }
        $this->entityManager->flush();

        return self::zone($row);
    }

    // A shipping zone deleted with its rates
    /**
     * @param int $zone id of the zone
     *
     * @return array{id: int}
     */
    public function deleteZone(int $zone): array
    {
        $this->access->guard();
        $this->entityManager->remove($this->found(ShippingZone::class, $zone));
        $this->entityManager->flush();

        return ['id' => $zone];
    }

    // The purchases made in the app, the latest first
    /** @return list<array<string, mixed>> */
    public function storePurchases(): array
    {
        $this->access->guard();

        return array_map(static fn (StorePurchase $purchase): array => [
            'id' => $purchase->getId(),
            'store' => $purchase->getStore(),
            'product' => $purchase->getProductId(),
            'holder' => $purchase->getHolder(),
            'environment' => $purchase->getEnvironment(),
            'created' => $purchase->getCreation()->format('Y-m-d H:i'),
            'delivered' => $purchase->isDelivered(),
            'refunded' => $purchase->getRefunded()?->format('Y-m-d H:i'),
        ], $this->entityManager->getRepository(StorePurchase::class)->findBy([], ['creation' => 'DESC'], self::LIMIT));
    }

    // The members' subscriptions, the latest first, without who holds them
    /** @return list<array<string, mixed>> */
    public function subscriptions(): array
    {
        $this->access->guard();

        return array_map(static fn (Subscription $subscription): array => [
            'id' => $subscription->getId(),
            'offer' => $subscription->getOffer(),
            'reference' => $subscription->getReference(),
            'referenceLabel' => $subscription->getReferenceLabel(),
            'interval' => $subscription->getInterval()->value,
            'amount' => $subscription->getAmount(),
            'currency' => $subscription->getCurrency(),
            'status' => $subscription->getStatus()->value,
            'startsAt' => $subscription->getStartsAt()?->format('Y-m-d H:i'),
            'periodEnd' => $subscription->getPeriodEnd()?->format('Y-m-d H:i'),
            'renewalStopped' => $subscription->isCancelAtPeriodEnd(),
            'test' => $subscription->isTestMode(),
            'gateway' => $subscription->getGateway(),
            'created' => $subscription->getCreation()->format('Y-m-d H:i'),
        ], $this->entityManager->getRepository(Subscription::class)->findBy([], ['creation' => 'DESC'], self::LIMIT));
    }

    // A row by its id
    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function found(string $class, int $id): object
    {
        return $this->entityManager->find($class, $id) ?? throw new ToolCallException(sprintf('No %s %d.', strtolower(new \ReflectionClass($class)->getShortName()), $id));
    }

    // The code, kind, currency and days of a discount given, the code kept unique
    /** @param array<string, mixed> $fields */
    private function fillDiscountTexts(Discount $row, array $fields): void
    {
        if (\array_key_exists('code', $fields)) {
            $code = strtoupper(trim(self::text($fields['code'])));
            $other = $this->entityManager->getRepository(Discount::class)->findOneBy(['code' => $code]);
            if ('' === $code || (null !== $other && $other !== $row)) {
                throw new ToolCallException('The code is empty or another discount holds it.');
            }
            $row->setCode($code);
        }
        if (\array_key_exists('kind', $fields)) {
            $row->setKind(\in_array($fields['kind'], Discount::KINDS, true) ? (string) $fields['kind'] : throw new ToolCallException('The kind is percentage or amount.'));
        }
        if (\array_key_exists('currency', $fields)) {
            $row->setCurrency(strtoupper(trim(self::text($fields['currency']))) ?: null);
        }
        if (\array_key_exists('validFrom', $fields)) {
            $row->setValidFrom($this->access->day(self::text($fields['validFrom'])));
        }
        if (\array_key_exists('validUntil', $fields)) {
            $row->setValidUntil($this->access->lastDay(self::text($fields['validUntil'])));
        }
    }

    // The numbers and the switch of a discount given
    /** @param array<string, mixed> $fields */
    private function fillDiscountNumbers(Discount $row, array $fields): void
    {
        foreach (['value' => $row->setValue(...), 'minimumTotal' => $row->setMinimumTotal(...), 'maxUses' => $row->setMaxUses(...)] as $key => $set) {
            if (\array_key_exists($key, $fields)) {
                $set(self::whole($fields[$key], $key));
            }
        }
        if (\array_key_exists('active', $fields)) {
            $row->setActive(filter_var($fields['active'], \FILTER_VALIDATE_BOOL, \FILTER_NULL_ON_FAILURE) ?? throw new ToolCallException('The active field is true or false.'));
        }
    }

    // The rates of a zone replaced by those given, each read as the agent sent it
    /** @param list<mixed> $rates */
    private function replaceRates(ShippingZone $zone, array $rates): void
    {
        foreach ($zone->getRates()->toArray() as $rate) {
            $zone->removeRate($rate);
        }
        foreach ($rates as $rate) {
            if (!\is_array($rate) || !\array_key_exists('price', $rate)) {
                throw new ToolCallException('Each rate holds a price in cents, and a maxWeight in grams unless it takes any weight.');
            }
            $maxWeight = $rate['maxWeight'] ?? null;
            $zone->addRate(new ShippingRate()->setMaxWeight(null === $maxWeight ? null : self::whole($maxWeight, 'maxWeight'))->setPrice(self::whole($rate['price'], 'price')));
        }
    }

    // A whole number an agent typed, refused rather than rounded
    private static function whole(mixed $value, string $key): int
    {
        return filter_var($value, \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE) ?? throw new ToolCallException(sprintf('The %s is a whole number.', $key));
    }

    // A value an agent typed, as text
    private static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    // A discount as the tools give it
    /** @return array<string, mixed> */
    private static function discount(Discount $discount): array
    {
        return ['id' => $discount->getId(), 'code' => $discount->getCode(), 'kind' => $discount->getKind(), 'value' => $discount->getValue(), 'currency' => $discount->getCurrency(), 'validFrom' => $discount->getValidFrom()?->format('Y-m-d'), 'validUntil' => $discount->getValidUntil()?->format('Y-m-d'), 'minimumTotal' => $discount->getMinimumTotal(), 'maxUses' => $discount->getMaxUses(), 'used' => $discount->getUsedCount(), 'active' => $discount->isActive(), 'testMode' => $discount->isTestMode()];
    }

    // A gift card as the tools give it, its code masked: whoever holds it spends it
    /** @return array<string, mixed> */
    private static function giftCard(GiftCard $card): array
    {
        return ['id' => $card->getId(), 'code' => '…' . substr((string) $card->getCode(), -4), 'amount' => $card->getInitialAmount(), 'balance' => $card->getBalance(), 'currency' => $card->getCurrency(), 'validUntil' => $card->getValidUntil()?->format('Y-m-d'), 'order' => $card->getIssuedByBasket(), 'active' => $card->isActive(), 'testMode' => $card->isTestMode()];
    }

    // A zone as the tools give it
    /** @return array<string, mixed> */
    private static function zone(ShippingZone $zone): array
    {
        return ['id' => $zone->getId(), 'name' => $zone->getName(), 'countries' => $zone->getCountries(), 'active' => $zone->isActive(), 'rates' => array_values(array_map(static fn (ShippingRate $rate): array => ['maxWeight' => $rate->getMaxWeight(), 'price' => $rate->getPrice()], $zone->getRates()->toArray()))];
    }
}
