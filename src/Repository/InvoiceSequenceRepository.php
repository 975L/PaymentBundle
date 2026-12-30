<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Repository;

use c975L\PaymentBundle\Entity\InvoiceSequence;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<InvoiceSequence>
 */
class InvoiceSequenceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, InvoiceSequence::class);
    }

    // Draws the year's next number by locked database increment, never duplicated, bypassing the unit of work
    public function next(int $year, string $kind = InvoiceSequence::KIND_INVOICE): int
    {
        $manager = $this->getEntityManager();

        return $manager->wrapInTransaction(function () use ($manager, $year, $kind): int {
            if (0 === $this->bump($year, $kind)) {
                $this->open($year, $kind);
            }

            return (int) $manager
                ->createQuery('SELECT s.lastNumber FROM ' . InvoiceSequence::class . ' s WHERE s.year = :year AND s.kind = :kind')
                ->setParameter('year', $year)
                ->setParameter('kind', $kind)
                ->getSingleScalarResult();
        });
    }

    // How many rows the increment touched: 1 for a year already open, 0 for the first invoice of a new one
    private function bump(int $year, string $kind): int
    {
        return (int) $this->getEntityManager()
            ->createQuery('UPDATE ' . InvoiceSequence::class . ' s SET s.lastNumber = s.lastNumber + 1 WHERE s.year = :year AND s.kind = :kind')
            ->setParameter('year', $year)
            ->setParameter('kind', $kind)
            ->execute();
    }

    // Opens a year's first invoice via the connection, the unique index settling races so the loser reads the winner's
    private function open(int $year, string $kind): void
    {
        try {
            $this->getEntityManager()->getConnection()->insert('payment_invoice_sequence', [
                'kind' => $kind,
                'sequence_year' => $year,
                'last_number' => 1,
            ]);
        } catch (UniqueConstraintViolationException) {
            if (0 === $this->bump($year, $kind)) {
                throw new \RuntimeException(sprintf('The %s sequence of %d could neither be opened nor read.', $kind, $year));
            }
        }
    }
}
