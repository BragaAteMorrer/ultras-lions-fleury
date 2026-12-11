<?php

namespace App\Service;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Evidence register for manual reconciliation. This is not a double-entry ledger
 * or a bank statement. Do not combine source amounts into a bank balance.
 */
final class FinanceReconciliationRegister
{
    public const MAX_ROWS = 10000;

    public function __construct(private readonly EntityManagerInterface $em) {}

    /** @return array{rows: list<array>, truncated: bool} */
    public function read(\DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        $params = ['from' => $from, 'until' => $until];
        $types = ['from' => Types::DATETIME_IMMUTABLE, 'until' => Types::DATETIME_IMMUTABLE];
        $sql = "
            SELECT 'checkout' AS source, id AS local_id, COALESCE(paid_at, created_at) AS event_date,
                   type AS category, status, amount, currency, checkout_reference AS reference,
                   sumup_checkout_id AS provider_reference, review_resolution AS resolution
            FROM payment_checkout
            WHERE COALESCE(paid_at, created_at) >= :from AND COALESCE(paid_at, created_at) < :until
            UNION ALL
            SELECT 'merch_pos_line', id, created_at, payment_method,
                   CASE WHEN confirmed_at IS NOT NULL AND executed = 1 THEN 'recorded' ELSE 'unconfirmed' END,
                   total_price, 'EUR', sumup_reference, NULL, NULL
            FROM merch_order
            WHERE payment_method IN ('sumup_pos', 'sumup_import')
              AND created_at >= :from AND created_at < :until
            UNION ALL
            SELECT 'cartage_cash', id, COALESCE(validated_at, created_at), 'cash', status,
                   amount, 'EUR', checkout_reference, NULL, NULL
            FROM cartage_registration
            WHERE payment_method = 'cash'
              AND COALESCE(validated_at, created_at) >= :from AND COALESCE(validated_at, created_at) < :until
            ORDER BY event_date DESC, source ASC, local_id DESC
            LIMIT ".(self::MAX_ROWS + 1);
        $rows = $this->em->getConnection()->fetchAllAssociative($sql, $params, $types);
        $truncated = count($rows) > self::MAX_ROWS;
        $rows = array_slice($rows, 0, self::MAX_ROWS);
        foreach ($rows as &$row) {
            $row['amount'] = number_format((float) $row['amount'], 2, '.', '');
            $row['attention'] = match (true) {
                $row['source'] === 'merch_pos_line' && trim((string) $row['reference']) === '' => 'missing_reference',
                $row['source'] === 'checkout' && $row['status'] === 'paid_stock_review' => 'manual_review',
                $row['source'] === 'checkout' && $row['status'] === 'paid' && !in_array($row['category'], ['cash', 'free'], true) && !$row['provider_reference'] && (float) $row['amount'] > 0 => 'missing_provider_reference',
                default => '',
            };
        }
        unset($row);
        return ['rows' => $rows, 'truncated' => $truncated];
    }

    /** Prevent spreadsheet formula evaluation in provider-controlled text fields. */
    public static function csvCell(mixed $value): string
    {
        $text = (string) ($value ?? '');
        return preg_match('/^[\s\x00-\x1f]*[=+\-@]|\A[\t\r\n]/u', $text) === 1 ? "'".$text : $text;
    }

    public function writeCsv($stream, array $rows): void
    {
        $columns = ['source', 'local_id', 'event_date', 'category', 'status', 'amount', 'currency', 'reference', 'provider_reference', 'resolution', 'attention'];
        fputcsv($stream, $columns, ';', '"', '');
        foreach ($rows as $row) {
            $cells = array_map(static fn (string $key): string => $key === 'amount' ? number_format((float) $row[$key], 2, '.', '') : self::csvCell($row[$key] ?? null), $columns);
            fputcsv($stream, $cells, ';', '"', '');
        }
    }
}
