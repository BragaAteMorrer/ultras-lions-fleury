<?php

namespace App\Repository;

use App\Entity\PaymentCheckout;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PaymentCheckout>
 */
class PaymentCheckoutRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PaymentCheckout::class);
    }

    public function countPending(): int
    {
        return (int) $this->createQueryBuilder('checkout')
            ->select('COUNT(checkout.id)')
            ->andWhere('checkout.status = :status')
            ->setParameter('status', 'pending')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countPaidBetween(\DateTimeInterface $from, \DateTimeInterface $to): int
    {
        return (int) $this->createQueryBuilder('checkout')
            ->select('COUNT(checkout.id)')
            ->andWhere('checkout.status = :status')
            ->andWhere('checkout.paidAt BETWEEN :from AND :to')
            ->setParameter('status', 'paid')
            ->setParameter('from', $from, Types::DATETIME_IMMUTABLE)
            ->setParameter('to', $to, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function sumPaidBetween(\DateTimeInterface $from, \DateTimeInterface $to): float
    {
        return (float) $this->createQueryBuilder('checkout')
            ->select('COALESCE(SUM(checkout.amount), 0)')
            ->andWhere('checkout.status = :status')
            ->andWhere('checkout.paidAt BETWEEN :from AND :to')
            ->setParameter('status', 'paid')
            ->setParameter('from', $from, Types::DATETIME_IMMUTABLE)
            ->setParameter('to', $to, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult();
    }
    /**
     * Checkout-level totals, not a bank balance. Each mixed checkout is counted once.
     * Review refunds use their recorded resolution, not an assumed bank transaction.
     * @return array{onlinePaid: float, onlineReview: float, onlineRefunded: float, onlineFulfilled: float, cashPaid: float, cashPending: float}
     */
    public function financialSummary(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $summary = array_fill_keys(['onlinePaid', 'onlineReview', 'onlineRefunded', 'onlineFulfilled', 'cashPaid', 'cashPending'], 0.0);
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            "SELECT status, type, review_resolution, SUM(amount) AS total
             FROM payment_checkout
             WHERE currency = 'EUR' AND paid_at BETWEEN :from AND :to
               AND (sumup_checkout_id IS NOT NULL OR type = 'cash')
               AND status IN ('paid', 'paid_stock_review')
             GROUP BY status, type, review_resolution",
            ['from' => $from, 'to' => $to],
            ['from' => Types::DATETIME_IMMUTABLE, 'to' => Types::DATETIME_IMMUTABLE]
        );
        foreach ($rows as $row) {
            $key = match (true) {
                $row['type'] === 'cash' && $row['status'] === 'paid' => 'cashPaid',
                $row['type'] === 'cash' => null,
                $row['status'] === 'paid' => 'onlinePaid',
                $row['review_resolution'] === 'refunded' => 'onlineRefunded',
                $row['review_resolution'] === 'fulfilled' => 'onlineFulfilled',
                default => 'onlineReview',
            };
            if ($key !== null) {
                $summary[$key] += (float) $row['total'];
            }
        }
        $summary['cashPending'] = (float) $this->getEntityManager()->getConnection()->fetchOne(
            "SELECT COALESCE(SUM(amount), 0) FROM payment_checkout
             WHERE currency = 'EUR' AND type = 'cash' AND status = 'pending'
               AND created_at BETWEEN :from AND :to",
            ['from' => $from, 'to' => $to],
            ['from' => Types::DATETIME_IMMUTABLE, 'to' => Types::DATETIME_IMMUTABLE]
        );

        return array_map(static fn (float $amount): float => round($amount, 2), $summary);
    }
}
