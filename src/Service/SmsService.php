<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\LogsSmsRepositoryInterface;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Override;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class SmsService implements SmsServiceInterface
{
    private const int BATCH_SIZE = 2000;
    private const int STATUS_1_COUNT = 1000000;
    private const int STATUS_0_COUNT = 50000;
    private const int SEND_WINDOW_START = 9;
    private const int SEND_WINDOW_END = 23;

    /** @phpstan-param list<non-empty-string> $timezones */
    public function __construct(
        private LogsSmsRepositoryInterface $repository,
        #[Autowire('%app.sms.timezones%')]
        private array $timezones,
    ) {
        if ([] === $timezones) {
            throw new InvalidArgumentException('At least one timezone must be configured.');
        }
    }

    /** @phpstan-return array{status1: int, status0: int, elapsed: float} */
    #[Override]
    public function populateRandomData(?callable $onProgress = null): array
    {
        $startTime = \microtime(true);

        $this->repository->truncate();

        $this->insertRows(self::STATUS_1_COUNT, 1, $onProgress);
        $this->insertRows(self::STATUS_0_COUNT, 0, $onProgress);

        $elapsed = \round(\microtime(true) - $startTime, 2);

        return [
            'status1' => self::STATUS_1_COUNT,
            'status0' => self::STATUS_0_COUNT,
            'elapsed' => $elapsed,
        ];
    }

    /** @phpstan-return array{rows: list<array<string, mixed>>, validTimezones: list<non-empty-string>} */
    #[Override]
    public function getMessagesToSend(): array
    {
        $validTimezones = $this->getValidTimezones();

        return [
            'rows' => $this->repository->fetchAndMarkPendingMessages($validTimezones),
            'validTimezones' => $validTimezones,
        ];
    }

    /** @phpstan-return array{validTimezones: list<non-empty-string>, explain: list<array<string, mixed>>} */
    #[Override]
    public function explainPendingQuery(): array
    {
        $validTimezones = $this->getValidTimezones();

        return [
            'validTimezones' => $validTimezones,
            'explain' => $this->repository->explainPendingMessages($validTimezones),
        ];
    }

    /** @phpstan-return list<non-empty-string> */
    private function getValidTimezones(): array
    {
        $validTimezones = [];

        foreach ($this->timezones as $tz) {
            $hour = (int) (new DateTimeImmutable('now', new DateTimeZone($tz)))->format('G');

            if ($hour >= self::SEND_WINDOW_START && $hour <= self::SEND_WINDOW_END) { // @phpstan-ignore smallerOrEqual.alwaysTrue
                $validTimezones[] = $tz;
            }
        }

        return $validTimezones;
    }

    private function insertRows(int $totalRows, int $status, ?callable $onProgress): void
    {
        $nowTs = (new DateTimeImmutable('now', new DateTimeZone('Australia/Melbourne')))->getTimestamp();
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789 .,!?';
        $charsLen = \strlen($chars);
        $repeatedChars = \str_repeat($chars, 5);

        for ($i = 0; $i < $totalRows; $i += self::BATCH_SIZE) {
            $batchCount = \min(self::BATCH_SIZE, $totalRows - $i);
            $rows = [];

            for ($j = 0; $j < $batchCount; ++$j) {
                $sendAfter = null;
                if (0 === $status) {
                    $sendAfter = \date('Y-m-d H:i:s', $nowTs + \random_int(-7200, 172800));
                }

                $rows[] = [
                    'phone' => \sprintf('04%08d', \random_int(0, 99999999)),
                    'message' => \substr($repeatedChars, \random_int(0, $charsLen - 1), \random_int(100, 255)),
                    'priority' => \random_int(0, 5),
                    'provider' => 'inhousesms',
                    'status' => $status,
                    'send_after' => $sendAfter,
                    'time_zone' => $this->timezones[\array_rand($this->timezones)],
                ];
            }

            $this->repository->insertBatch($rows);
            unset($rows);

            if (null !== $onProgress) {
                $onProgress($i + $batchCount, $totalRows, $status);
            }
        }
    }
}
