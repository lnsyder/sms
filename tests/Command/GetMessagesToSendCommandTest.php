<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\GetMessagesToSendCommand;
use App\Service\SmsServiceInterface;
use Exception;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class GetMessagesToSendCommandTest extends TestCase
{
    public function testExecuteDisplaysMessagesTable(): void
    {
        $stub = $this->createStub(SmsServiceInterface::class);
        $stub->method('getMessagesToSend')
            ->willReturn([
                'rows' => [
                    [
                        'id' => 42,
                        'phone' => '0400000001',
                        'message' => 'Hello World Test SMS',
                        'priority' => 3,
                        'provider' => 'inhousesms',
                        'time_zone' => 'Australia/Melbourne',
                        'send_after' => '2024-01-01 10:00:00',
                        'created_at' => '2024-01-01 09:00:00',
                    ],
                ],
                'validTimezones' => ['Australia/Melbourne'],
            ]);

        $tester = new CommandTester(new GetMessagesToSendCommand($stub));
        $tester->execute([]);

        $output = $tester->getDisplay();
        $this->assertStringContainsString('0400000001', $output);
        $this->assertStringContainsString('42', $output);
        $this->assertStringContainsString('Australia/Melbourne', $output);
        $this->assertStringContainsString('1 messages marked as sent', $output);
        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    }

    public function testExecuteWarnsWhenNoValidTimezones(): void
    {
        $stub = $this->createStub(SmsServiceInterface::class);
        $stub->method('getMessagesToSend')
            ->willReturn(['rows' => [], 'validTimezones' => []]);

        $tester = new CommandTester(new GetMessagesToSendCommand($stub));
        $tester->execute([]);

        $this->assertStringContainsString('No timezones', $tester->getDisplay());
        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    }

    public function testExecuteWarnsWhenNoMessagesFound(): void
    {
        $stub = $this->createStub(SmsServiceInterface::class);
        $stub->method('getMessagesToSend')
            ->willReturn(['rows' => [], 'validTimezones' => ['Australia/Melbourne']]);

        $tester = new CommandTester(new GetMessagesToSendCommand($stub));
        $tester->execute([]);

        $this->assertStringContainsString('No messages found', $tester->getDisplay());
        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    }

    public function testExecuteHandlesServiceException(): void
    {
        $stub = $this->createStub(SmsServiceInterface::class);
        $stub->method('getMessagesToSend')
            ->willThrowException(new Exception('Connection failed'));

        $tester = new CommandTester(new GetMessagesToSendCommand($stub));
        $tester->execute([]);

        $this->assertStringContainsString('Connection failed', $tester->getDisplay());
        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
    }

    public function testExecuteWithExplainDoesNotSendMessages(): void
    {
        $mock = $this->createMock(SmsServiceInterface::class);
        $mock->expects($this->once())
            ->method('explainPendingQuery')
            ->willReturn([
                'validTimezones' => ['Australia/Melbourne'],
                'explain' => [['type' => 'range', 'key' => 'IDX_logs_sms_send', 'rows' => '5']],
            ]);
        $mock->expects($this->never())
            ->method('getMessagesToSend');

        $tester = new CommandTester(new GetMessagesToSendCommand($mock));
        $tester->execute(['--explain' => true]);

        $output = $tester->getDisplay();
        $this->assertStringContainsString('EXPLAIN', $output);
        $this->assertStringContainsString('IDX_logs_sms_send', $output);
        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    }

    public function testExecuteWithExplainAndNoValidTimezonesExitsEarly(): void
    {
        $mock = $this->createMock(SmsServiceInterface::class);
        $mock->method('explainPendingQuery')
            ->willReturn(['validTimezones' => [], 'explain' => []]);
        $mock->expects($this->never())
            ->method('getMessagesToSend');

        $tester = new CommandTester(new GetMessagesToSendCommand($mock));
        $tester->execute(['--explain' => true]);

        $this->assertStringContainsString('No timezones', $tester->getDisplay());
        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    }

    public function testExecuteWithExplainHandlesException(): void
    {
        $stub = $this->createStub(SmsServiceInterface::class);
        $stub->method('explainPendingQuery')
            ->willThrowException(new Exception('Connection failed'));

        $tester = new CommandTester(new GetMessagesToSendCommand($stub));
        $tester->execute(['--explain' => true]);

        $this->assertStringContainsString('Connection failed', $tester->getDisplay());
        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
    }

    public function testExecuteTruncatesLongMessages(): void
    {
        $stub = $this->createStub(SmsServiceInterface::class);
        $stub->method('getMessagesToSend')
            ->willReturn([
                'rows' => [
                    [
                        'id' => 1,
                        'phone' => '0400000001',
                        'message' => \str_repeat('A', 200),
                        'priority' => 1,
                        'provider' => 'inhousesms',
                        'time_zone' => 'Australia/Melbourne',
                        'send_after' => '2024-01-01 10:00:00',
                        'created_at' => '2024-01-01 09:00:00',
                    ],
                ],
                'validTimezones' => ['Australia/Melbourne'],
            ]);

        $tester = new CommandTester(new GetMessagesToSendCommand($stub));
        $tester->execute([]);

        $this->assertStringContainsString(\str_repeat('A', 50).'...', $tester->getDisplay());
    }

    public function testExecuteDoesNotTruncateShortMessages(): void
    {
        $stub = $this->createStub(SmsServiceInterface::class);
        $stub->method('getMessagesToSend')
            ->willReturn([
                'rows' => [
                    [
                        'id' => 1,
                        'phone' => '0400000001',
                        'message' => 'Short SMS',
                        'priority' => 1,
                        'provider' => 'inhousesms',
                        'time_zone' => 'Australia/Melbourne',
                        'send_after' => '2024-01-01 10:00:00',
                        'created_at' => '2024-01-01 09:00:00',
                    ],
                ],
                'validTimezones' => ['Australia/Melbourne'],
            ]);

        $tester = new CommandTester(new GetMessagesToSendCommand($stub));
        $tester->execute([]);

        $output = $tester->getDisplay();
        $this->assertStringContainsString('Short SMS', $output);
        $this->assertStringNotContainsString('Short SMS...', $output);
    }
}
