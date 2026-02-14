<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Repository\LogsSmsRepositoryInterface;
use App\Service\SmsService;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SmsServiceTest extends TestCase
{
    private const array KNOWN_TIMEZONES = [
        'Australia/Melbourne',
        'Australia/Sydney',
        'Australia/Brisbane',
        'Australia/Adelaide',
        'Australia/Perth',
        'Australia/Tasmania',
        'Pacific/Auckland',
        'Asia/Kuala_Lumpur',
        'Europe/Istanbul',
    ];

    public function testConstructorThrowsOnEmptyTimezones(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('At least one timezone must be configured.');

        new SmsService($this->createStub(LogsSmsRepositoryInterface::class), []);
    }

    public function testPopulateRandomDataTruncatesBeforeInsert(): void
    {
        $fake = new class implements LogsSmsRepositoryInterface {
            public array $callOrder = [];

            public function truncate(): void
            {
                $this->callOrder[] = 'truncate';
            }

            public function insertBatch(array $rows): void
            {
                if ([] === $this->callOrder || 'insert' !== \end($this->callOrder)) {
                    $this->callOrder[] = 'insert';
                }
            }

            public function fetchAndMarkPendingMessages(array $validTimezones, int $limit = 5): array
            {
                return [];
            }

            public function explainPendingMessages(array $validTimezones, int $limit = 5): array
            {
                return [];
            }
        };

        $service = new SmsService($fake, self::KNOWN_TIMEZONES);
        $service->populateRandomData();

        $this->assertSame('truncate', $fake->callOrder[0]);
        $this->assertSame('insert', $fake->callOrder[1]);
    }

    public function testPopulateRandomDataReturnsExpectedStructure(): void
    {
        $service = new SmsService($this->createLightweightFake(), self::KNOWN_TIMEZONES);

        $result = $service->populateRandomData();

        $this->assertSame(1000000, $result['status1']);
        $this->assertSame(50000, $result['status0']);
        $this->assertIsFloat($result['elapsed']);
        $this->assertGreaterThan(0.0, $result['elapsed']);
    }

    public function testPopulateRandomDataCallbackReceivesCorrectArguments(): void
    {
        $service = new SmsService($this->createLightweightFake(), self::KNOWN_TIMEZONES);

        $firstCall = null;
        $lastCall = null;
        $callCount = 0;
        $statusChangedAt = null;

        $callback = static function (
            int $current,
            int $total,
            int $status,
        ) use (
            &$firstCall,
            &$lastCall,
            &$callCount,
            &$statusChangedAt
        ): void {
            if (null === $firstCall) {
                $firstCall = ['current' => $current, 'total' => $total, 'status' => $status];
            }
            if (null === $statusChangedAt && 0 === $status) {
                $statusChangedAt = $callCount;
            }
            $lastCall = ['current' => $current, 'total' => $total, 'status' => $status];
            ++$callCount;
        };

        $service->populateRandomData($callback);

        $this->assertSame(525, $callCount);
        $this->assertSame(['current' => 2000, 'total' => 1000000, 'status' => 1], $firstCall);
        $this->assertSame(500, $statusChangedAt);
        $this->assertSame(['current' => 50000, 'total' => 50000, 'status' => 0], $lastCall);
    }

    public function testPopulateRandomDataGeneratesValidRowData(): void
    {
        $fake = new class implements LogsSmsRepositoryInterface {
            public ?array $firstStatus1Row = null;
            public ?array $firstStatus0Row = null;

            public function truncate(): void
            {
            }

            public function insertBatch(array $rows): void
            {
                if (null === $this->firstStatus1Row && 1 === $rows[0]['status']) {
                    $this->firstStatus1Row = $rows[0];
                }
                if (null === $this->firstStatus0Row && 0 === $rows[0]['status']) {
                    $this->firstStatus0Row = $rows[0];
                }
            }

            public function fetchAndMarkPendingMessages(array $validTimezones, int $limit = 5): array
            {
                return [];
            }

            public function explainPendingMessages(array $validTimezones, int $limit = 5): array
            {
                return [];
            }
        };

        $service = new SmsService($fake, self::KNOWN_TIMEZONES);
        $service->populateRandomData();

        $this->assertNotNull($fake->firstStatus1Row);
        $this->assertMatchesRegularExpression('/^04\d{8}$/', $fake->firstStatus1Row['phone']);
        $this->assertSame('inhousesms', $fake->firstStatus1Row['provider']);
        $this->assertSame(1, $fake->firstStatus1Row['status']);
        $this->assertNull($fake->firstStatus1Row['send_after']);
        $this->assertContains($fake->firstStatus1Row['time_zone'], self::KNOWN_TIMEZONES);
        $this->assertGreaterThanOrEqual(0, $fake->firstStatus1Row['priority']);
        $this->assertLessThanOrEqual(5, $fake->firstStatus1Row['priority']);
        $this->assertGreaterThanOrEqual(100, \strlen($fake->firstStatus1Row['message']));
        $this->assertLessThanOrEqual(255, \strlen($fake->firstStatus1Row['message']));

        $this->assertNotNull($fake->firstStatus0Row);
        $this->assertSame(0, $fake->firstStatus0Row['status']);
        $this->assertNotNull($fake->firstStatus0Row['send_after']);
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
            $fake->firstStatus0Row['send_after'],
        );
    }

    public function testGetMessagesToSendReturnsExpectedStructure(): void
    {
        $stub = $this->createStub(LogsSmsRepositoryInterface::class);
        $stub->method('fetchAndMarkPendingMessages')
            ->willReturn([['id' => 1, 'phone' => '0400000001']]);

        $result = new SmsService($stub, self::KNOWN_TIMEZONES)->getMessagesToSend();

        $this->assertArrayHasKey('rows', $result);
        $this->assertArrayHasKey('validTimezones', $result);
        $this->assertSame([['id' => 1, 'phone' => '0400000001']], $result['rows']);
    }

    public function testGetMessagesToSendPassesOnlyKnownTimezones(): void
    {
        $mock = $this->createMock(LogsSmsRepositoryInterface::class);
        $mock->expects($this->once())
            ->method('fetchAndMarkPendingMessages')
            ->with($this->callback(function (array $timezones): bool {
                foreach ($timezones as $tz) {
                    $this->assertContains($tz, self::KNOWN_TIMEZONES);
                }

                return true;
            }))
            ->willReturn([]);

        new SmsService($mock, self::KNOWN_TIMEZONES)->getMessagesToSend();
    }

    public function testGetMessagesToSendValidTimezonesAreInSendingWindow(): void
    {
        $stub = $this->createStub(LogsSmsRepositoryInterface::class);
        $stub->method('fetchAndMarkPendingMessages')->willReturn([]);

        $result = new SmsService($stub, self::KNOWN_TIMEZONES)->getMessagesToSend();

        foreach ($result['validTimezones'] as $tz) {
            $hour = (int) (new DateTimeImmutable('now', new DateTimeZone($tz)))->format('G');
            $this->assertGreaterThanOrEqual(9, $hour, "{$tz} hour {$hour} is below 9");
            $this->assertLessThanOrEqual(23, $hour, "{$tz} hour {$hour} is above 23");
        }
    }

    public function testExplainPendingQueryReturnsExpectedStructure(): void
    {
        $mock = $this->createMock(LogsSmsRepositoryInterface::class);
        $mock->expects($this->once())
            ->method('explainPendingMessages')
            ->willReturn([['type' => 'range', 'key' => 'IDX_logs_sms_send']]);

        $result = new SmsService($mock, self::KNOWN_TIMEZONES)->explainPendingQuery();

        $this->assertArrayHasKey('validTimezones', $result);
        $this->assertArrayHasKey('explain', $result);
        $this->assertSame([['type' => 'range', 'key' => 'IDX_logs_sms_send']], $result['explain']);
    }

    public function testExplainPendingQueryPassesSameTimezonesAsResult(): void
    {
        $capturedTimezones = null;
        $stub = $this->createStub(LogsSmsRepositoryInterface::class);
        $stub->method('explainPendingMessages')
            ->willReturnCallback(static function (array $timezones) use (&$capturedTimezones): array {
                $capturedTimezones = $timezones;

                return [];
            });

        $result = new SmsService($stub, self::KNOWN_TIMEZONES)->explainPendingQuery();

        $this->assertSame($capturedTimezones, $result['validTimezones']);
    }

    private function createLightweightFake(): LogsSmsRepositoryInterface
    {
        return new class implements LogsSmsRepositoryInterface {
            public function truncate(): void
            {
            }

            public function insertBatch(array $rows): void
            {
            }

            public function fetchAndMarkPendingMessages(array $validTimezones, int $limit = 5): array
            {
                return [];
            }

            public function explainPendingMessages(array $validTimezones, int $limit = 5): array
            {
                return [];
            }
        };
    }
}
