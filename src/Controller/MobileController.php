<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\SmsServiceInterface;

final readonly class MobileController
{
    public function __construct(private SmsServiceInterface $smsService)
    {
    }

    /** @phpstan-return array{status1: int, status0: int, elapsed: float} */
    public function actionPopulateRandomData(?callable $onProgress = null): array
    {
        return $this->smsService->populateRandomData($onProgress);
    }

    /** @phpstan-return array{rows: list<array<string, mixed>>, validTimezones: list<non-empty-string>} */
    public function actionGetMessagesToSend(): array
    {
        return $this->smsService->getMessagesToSend();
    }
}
