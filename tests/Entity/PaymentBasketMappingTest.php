<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Tests\Entity;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\PaymentBundle\Entity\Basket;
use c975L\PaymentBundle\Entity\Payment;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\ResolveTargetEntityListener;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;

// The link between a payment and its basket: a lazy collection on the payment, so a hydrated payment costs no query for it, and still one basket at most, held by the unique column
class PaymentBasketMappingTest extends TestCase
{
    // The payment's side is a collection, which Doctrine leaves unread until asked for, where an inverse one-to-one is fetched for every payment
    public function testTheBasketIsReadOnlyWhenAskedFor(): void
    {
        $mapping = $this->entityManager()->getClassMetadata(Payment::class)->getAssociationMapping('baskets');

        $this->assertSame(ClassMetadata::ONE_TO_MANY, $mapping->type());
        $this->assertSame(ClassMetadata::FETCH_LAZY, $mapping->fetch);
    }

    // The column keeps its unique index: a payment still pays for one basket only, and the schema is the same as before
    public function testThePaymentColumnStaysUnique(): void
    {
        $entityManager = $this->entityManager();
        $metadata = $entityManager->getClassMetadata(Basket::class);
        $table = new SchemaTool($entityManager)->getSchemaFromMetadata([$metadata])->getTable($metadata->getTableName());

        $unique = array_filter($table->getIndexes(), static fn (Index $index): bool => IndexType::UNIQUE === $index->getType()
            && ['payment_id'] === array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $index->getIndexedColumns()));

        $this->assertCount(1, $unique);
    }

    // Both ends are laid together, and clearing the basket frees it
    public function testBothEndsFollowEachOther(): void
    {
        $basket = new Basket();
        $payment = new Payment()->setBasket($basket);

        $this->assertSame($basket, $payment->getBasket());
        $this->assertSame($payment, $basket->getPayment());

        $payment->setBasket(null);
        $this->assertNull($payment->getBasket());
        $this->assertNull($basket->getPayment());
    }

    // The bundle's mapping read on its own, the site's user standing in through any mapped entity
    private function entityManager(): EntityManager
    {
        $config = ORMSetup::createAttributeMetadataConfig([__DIR__ . '/../../src/Entity'], true);
        $config->enableNativeLazyObjects(true);
        $config->setUseSchemaEditorApi(true);
        // The columns named as the sites name them, the constraints of the bundle naming them that way
        $config->setNamingStrategy(new UnderscoreNamingStrategy(\CASE_LOWER));
        $eventManager = new EventManager();
        $resolver = new ResolveTargetEntityListener();
        $resolver->addResolveTargetEntity(UserInterface::class, Payment::class, []);
        $eventManager->addEventSubscriber($resolver);

        return new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config, $eventManager);
    }
}
