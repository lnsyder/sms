<?php

declare(strict_types=1);

namespace App\Repository;

interface LogsSmsRepositoryInterface
{
    public function truncate(): void;

    /** @phpstan-param list<array{phone: string, message: string, priority: int, provider: string, status: int, send_after: string|null, time_zone: string}> $rows */
    public function insertBatch(array $rows): void;

    /**
     * @phpstan-param list<non-empty-string> $validTimezones
     *
     * @phpstan-return list<array<string, mixed>>
     */
    public function fetchAndMarkPendingMessages(array $validTimezones, int $limit = 5): array;

    /**
     * @phpstan-param list<non-empty-string> $validTimezones
     *
     * @phpstan-return list<array<string, mixed>>
     */
    public function explainPendingMessages(array $validTimezones, int $limit = 5): array;
}
