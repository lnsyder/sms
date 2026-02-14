<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;
use Exception;
use Override;

final readonly class LogsSmsRepository implements LogsSmsRepositoryInterface
{
    public function __construct(private Connection $connection)
    {
    }

    #[Override]
    public function truncate(): void
    {
        $this->connection->executeStatement('TRUNCATE TABLE logs_sms');
    }

    /** @phpstan-param list<array{phone: string, message: string, priority: int, provider: string, status: int, send_after: string|null, time_zone: string}> $rows */
    #[Override]
    public function insertBatch(array $rows): void
    {
        if ([] === $rows) {
            return;
        }

        $sql = 'INSERT INTO logs_sms (phone, message, priority, provider, status, send_after, time_zone) VALUES ';
        $rowParts = [];

        foreach ($rows as $row) {
            $escapedPhone = $this->quoteValue($row['phone']);
            $escapedMsg = $this->quoteValue($row['message']);
            $escapedTz = $this->quoteValue($row['time_zone']);
            $escapedProvider = $this->quoteValue($row['provider']);
            $sendAfter = null !== $row['send_after'] ? $this->quoteValue($row['send_after']) : 'NULL';

            $priority = $row['priority'];
            $status = $row['status'];

            $rowParts[] = "({$escapedPhone},{$escapedMsg},{$priority},{$escapedProvider},{$status},{$sendAfter},{$escapedTz})";
        }

        $this->connection->executeStatement($sql.\implode(',', $rowParts));
    }

    /**
     * @phpstan-param list<non-empty-string> $validTimezones
     *
     * @phpstan-return list<array<string, mixed>>
     */
    #[Override]
    public function fetchAndMarkPendingMessages(array $validTimezones, int $limit = 5): array
    {
        if ([] === $validTimezones) {
            return [];
        }

        $this->connection->beginTransaction();

        try {
            [$sql, $params] = $this->buildPendingMessagesQuery($validTimezones, $limit);

            $rows = $this->connection->fetchAllAssociative($sql.' FOR UPDATE SKIP LOCKED', $params);

            if ([] !== $rows) {
                $ids = \array_column($rows, 'id');
                $placeholders = \implode(', ', \array_fill(0, \count($ids), '?'));
                $this->connection->executeStatement(
                    "UPDATE logs_sms SET status = 1, sent = 1, sent_at = NOW() WHERE id IN ({$placeholders})",
                    $ids,
                );
            }

            $this->connection->commit();

            return $rows;
        } catch (Exception $e) {
            $this->connection->rollBack();
            throw $e;
        }
    }

    /**
     * @phpstan-param list<non-empty-string> $validTimezones
     *
     * @phpstan-return list<array<string, mixed>>
     */
    #[Override]
    public function explainPendingMessages(array $validTimezones, int $limit = 5): array
    {
        if ([] === $validTimezones) {
            return [];
        }

        [$sql, $params] = $this->buildPendingMessagesQuery($validTimezones, $limit);

        return $this->connection->fetchAllAssociative('EXPLAIN '.$sql, $params);
    }

    /**
     * @phpstan-param list<non-empty-string> $validTimezones
     *
     * @phpstan-return array{string, list<string>}
     */
    private function buildPendingMessagesQuery(array $validTimezones, int $limit): array
    {
        $placeholders = \implode(', ', \array_fill(0, \count($validTimezones), '?'));

        $sql = "SELECT id, phone, message, priority, provider, status, send_after, time_zone, created_at
                FROM logs_sms USE INDEX (IDX_logs_sms_optimized)
                WHERE status = 0
                  AND provider = 'inhousesms'
                  AND send_after <= NOW()
                  AND time_zone IN ({$placeholders})
                ORDER BY id ASC
                LIMIT {$limit}";

        return [$sql, $validTimezones];
    }

    private function quoteValue(string $value): string
    {
        $quoted = $this->connection->quote($value);
        \assert(\is_string($quoted));

        return $quoted;
    }
}
