<?php

declare(strict_types=1);

namespace App\Service;

interface SmsServiceInterface
{
    /** @phpstan-return array{status1: int, status0: int, elapsed: float} */
    public function populateRandomData(?callable $onProgress = null): array;

    /** @phpstan-return array{rows: list<array<string, mixed>>, validTimezones: list<non-empty-string>} */
    public function getMessagesToSend(): array;

    /** @phpstan-return array{validTimezones: list<non-empty-string>, explain: list<array<string, mixed>>} */
    public function explainPendingQuery(): array;
}
