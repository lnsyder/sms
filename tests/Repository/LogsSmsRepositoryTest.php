<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Repository\LogsSmsRepository;
use Doctrine\DBAL\Connection;
use Exception;
use Override;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class LogsSmsRepositoryTest extends TestCase
{
    private Connection&MockObject $connection;
    private LogsSmsRepository $repository;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = $this->createMock(Connection::class);
        $this->repository = new LogsSmsRepository($this->connection);
    }

    public function testTruncateExecutesTruncateStatement(): void
    {
        $this->connection->expects($this->once())
            ->method('executeStatement')
            ->with('TRUNCATE TABLE logs_sms');

        $this->repository->truncate();
    }

    public function testInsertBatchWithEmptyArrayDoesNotExecute(): void
    {
        $this->connection->expects($this->never())
            ->method('executeStatement');

        $this->repository->insertBatch([]);
    }

    public function testInsertBatchBuildsCorrectSql(): void
    {
        $this->connection->method('quote')
            ->willReturnCallback(static fn (string $value): string => "'{$value}'");

        $this->connection->expects($this->once())
            ->method('executeStatement')
            ->with($this->callback(function (string $sql): bool {
                $this->assertStringStartsWith(
                    'INSERT INTO logs_sms (phone, message, priority, provider, status, send_after, time_zone) VALUES ',
                    $sql,
                );
                $this->assertStringContainsString("'0412345678'", $sql);
                $this->assertStringContainsString("'Test message'", $sql);
                $this->assertStringContainsString("'inhousesms'", $sql);
                $this->assertStringContainsString("'Australia/Melbourne'", $sql);
                $this->assertStringContainsString("'2024-01-01 10:00:00'", $sql);

                return true;
            }));

        $this->repository->insertBatch([
            [
                'phone' => '0412345678',
                'message' => 'Test message',
                'priority' => 1,
                'provider' => 'inhousesms',
                'status' => 0,
                'send_after' => '2024-01-01 10:00:00',
                'time_zone' => 'Australia/Melbourne',
            ],
        ]);
    }

    public function testInsertBatchWithMultipleRows(): void
    {
        $this->connection->method('quote')
            ->willReturnCallback(static fn (string $value): string => "'{$value}'");

        $this->connection->expects($this->once())
            ->method('executeStatement')
            ->with($this->callback(function (string $sql): bool {
                $this->assertSame(2, \substr_count($sql, "('04"));

                return true;
            }));

        $this->repository->insertBatch([
            [
                'phone' => '0412345678',
                'message' => 'Message one',
                'priority' => 1,
                'provider' => 'inhousesms',
                'status' => 0,
                'send_after' => '2024-01-01 10:00:00',
                'time_zone' => 'Australia/Melbourne',
            ],
            [
                'phone' => '0498765432',
                'message' => 'Message two',
                'priority' => 2,
                'provider' => 'inhousesms',
                'status' => 0,
                'send_after' => '2024-01-01 11:00:00',
                'time_zone' => 'Australia/Sydney',
            ],
        ]);
    }

    public function testInsertBatchUsesNullForNullSendAfter(): void
    {
        $this->connection->method('quote')
            ->willReturnCallback(static fn (string $value): string => "'{$value}'");

        $this->connection->expects($this->once())
            ->method('executeStatement')
            ->with($this->stringContains(',NULL,'));

        $this->repository->insertBatch([
            [
                'phone' => '0412345678',
                'message' => 'Test',
                'priority' => 1,
                'provider' => 'inhousesms',
                'status' => 1,
                'send_after' => null,
                'time_zone' => 'Australia/Melbourne',
            ],
        ]);
    }

    public function testFetchAndMarkReturnsEmptyForNoTimezones(): void
    {
        $this->connection->expects($this->never())->method('beginTransaction');

        $result = $this->repository->fetchAndMarkPendingMessages([]);

        $this->assertSame([], $result);
    }

    public function testFetchAndMarkSelectsAndUpdatesInTransaction(): void
    {
        $rows = [
            ['id' => 1, 'phone' => '0400000001'],
            ['id' => 2, 'phone' => '0400000002'],
        ];

        $this->connection->expects($this->once())->method('beginTransaction');
        $this->connection->expects($this->once())
            ->method('fetchAllAssociative')
            ->with(
                $this->stringContains('FOR UPDATE SKIP LOCKED'),
                ['Australia/Melbourne'],
            )
            ->willReturn($rows);

        $this->connection->expects($this->once())
            ->method('executeStatement')
            ->with(
                $this->stringContains('UPDATE logs_sms SET status = 1, sent = 1, sent_at = NOW()'),
                [1, 2],
            );
        $this->connection->expects($this->once())->method('commit');

        $result = $this->repository->fetchAndMarkPendingMessages(['Australia/Melbourne']);

        $this->assertSame($rows, $result);
    }

    public function testFetchAndMarkSkipsUpdateWhenNoRows(): void
    {
        $this->connection->expects($this->once())->method('beginTransaction');
        $this->connection->method('fetchAllAssociative')->willReturn([]);
        $this->connection->expects($this->never())->method('executeStatement');
        $this->connection->expects($this->once())->method('commit');

        $result = $this->repository->fetchAndMarkPendingMessages(['Australia/Melbourne']);

        $this->assertSame([], $result);
    }

    public function testFetchAndMarkRollsBackOnException(): void
    {
        $this->connection->expects($this->once())->method('beginTransaction');
        $this->connection->method('fetchAllAssociative')
            ->willThrowException(new Exception('DB error'));
        $this->connection->expects($this->once())->method('rollBack');
        $this->connection->expects($this->never())->method('commit');

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('DB error');

        $this->repository->fetchAndMarkPendingMessages(['Australia/Melbourne']);
    }

    public function testFetchAndMarkBuildsCorrectQueryClauses(): void
    {
        $this->connection->expects($this->once())->method('beginTransaction');
        $this->connection->expects($this->once())
            ->method('fetchAllAssociative')
            ->with(
                $this->callback(function (string $sql): bool {
                    $this->assertStringContainsString('status = 0', $sql);
                    $this->assertStringContainsString("provider = 'inhousesms'", $sql);
                    $this->assertStringContainsString('send_after <= NOW()', $sql);
                    $this->assertStringContainsString('time_zone IN (?, ?)', $sql);
                    $this->assertStringContainsString('ORDER BY id ASC', $sql);
                    $this->assertStringContainsString('LIMIT 5', $sql);
                    $this->assertStringContainsString('FOR UPDATE SKIP LOCKED', $sql);

                    return true;
                }),
                ['Australia/Melbourne', 'Australia/Sydney'],
            )
            ->willReturn([]);
        $this->connection->expects($this->once())->method('commit');

        $this->repository->fetchAndMarkPendingMessages(['Australia/Melbourne', 'Australia/Sydney']);
    }

    public function testFetchAndMarkUsesIndexHint(): void
    {
        $this->connection->expects($this->once())->method('beginTransaction');
        $this->connection->expects($this->once())
            ->method('fetchAllAssociative')
            ->with(
                $this->stringContains('USE INDEX (IDX_logs_sms_optimized)'),
                $this->anything(),
            )
            ->willReturn([]);
        $this->connection->expects($this->once())->method('commit');

        $this->repository->fetchAndMarkPendingMessages(['Australia/Melbourne']);
    }

    public function testFetchAndMarkRespectsCustomLimit(): void
    {
        $this->connection->expects($this->once())->method('beginTransaction');
        $this->connection->expects($this->once())
            ->method('fetchAllAssociative')
            ->with($this->stringContains('LIMIT 10'), $this->anything())
            ->willReturn([]);
        $this->connection->expects($this->once())->method('commit');

        $this->repository->fetchAndMarkPendingMessages(['Australia/Melbourne'], 10);
    }

    public function testExplainReturnsEmptyForNoTimezones(): void
    {
        $this->connection->expects($this->never())->method('fetchAllAssociative');

        $result = $this->repository->explainPendingMessages([]);

        $this->assertSame([], $result);
    }

    public function testExplainReturnsExplainPrefixedQuery(): void
    {
        $explainRow = ['type' => 'range', 'key' => 'IDX_logs_sms_send'];

        $this->connection->expects($this->once())
            ->method('fetchAllAssociative')
            ->with(
                $this->callback(function (string $sql): bool {
                    $trimmed = \ltrim($sql);
                    $this->assertStringStartsWith('EXPLAIN', $trimmed);
                    $this->assertStringContainsString('status = 0', $sql);
                    $this->assertStringNotContainsString('FOR UPDATE', $sql);

                    return true;
                }),
                ['Australia/Melbourne'],
            )
            ->willReturn([$explainRow]);

        $result = $this->repository->explainPendingMessages(['Australia/Melbourne']);

        $this->assertSame([$explainRow], $result);
    }
}
