<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Repository;

use c975L\PaymentBundle\Entity\Discount;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Discount>
 */
class DiscountRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Discount::class);
    }

    // The code as the customer typed it, whatever case they used - the column holds it normalised (see Discount::setCode())
    public function findOneByCode(string $code): ?Discount
    {
        return $this->findOneBy(['code' => mb_strtoupper(trim($code))]);
    }

    // Counts a quota use atomically, also checking switch and dates, so two concurrent orders cannot both fit
    public function claimUse(Discount $discount): bool
    {
        return 1 === (int) $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE payment_discount SET used_count = used_count + 1'
                . ' WHERE id = :id AND active = 1'
                . ' AND (valid_from IS NULL OR valid_from <= :now)'
                . ' AND (valid_until IS NULL OR valid_until >= :now)'
                . ' AND (max_uses = 0 OR used_count < max_uses)',
            ['id' => $discount->getId(), 'now' => date('Y-m-d H:i:s')]
        );
    }

    // Gives one use back, the reverse of claimUse(), to an order that stopped being one before it was paid
    public function releaseUse(Discount $discount): void
    {
        $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE payment_discount SET used_count = used_count - 1 WHERE id = :id AND used_count > 0',
            ['id' => $discount->getId()]
        );

        // Re-read since the statement bypassed the unit of work, skipping a closed manager whose refresh would hide the cause
        if ($this->getEntityManager()->isOpen()) {
            $this->getEntityManager()->refresh($discount);
        }
    }
}
