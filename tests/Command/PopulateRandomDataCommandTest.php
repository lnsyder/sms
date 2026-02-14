<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\PopulateRandomDataCommand;
use App\Service\SmsServiceInterface;
use Exception;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class PopulateRandomDataCommandTest extends TestCase
{
    public function testExecuteDisplaysSuccessWithElapsedTime(): void
    {
        $stub = $this->createStub(SmsServiceInterface::class);
        $stub->method('populateRandomData')
            ->willReturn(['status1' => 1000000, 'status0' => 50000, 'elapsed' => 42.5]);

        $tester = new CommandTester(new PopulateRandomDataCommand($stub));
        $tester->execute([]);

        $output = $tester->getDisplay();
        $this->assertStringContainsString('42.5', $output);
        $this->assertStringContainsString('All data populated', $output);
        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    }

    public function testExecutePassesCallableToService(): void
    {
        $mock = $this->createMock(SmsServiceInterface::class);
        $mock->expects($this->once())
            ->method('populateRandomData')
            ->with($this->callback(static fn (mixed $arg): bool => \is_callable($arg)))
            ->willReturn(['status1' => 1000000, 'status0' => 50000, 'elapsed' => 1.0]);

        $tester = new CommandTester(new PopulateRandomDataCommand($mock));
        $tester->execute([]);
    }

    public function testExecuteShowsProgressForBothStatuses(): void
    {
        $stub = $this->createStub(SmsServiceInterface::class);
        $stub->method('populateRandomData')
            ->willReturnCallback(static function (?callable $onProgress): array {
                if (null !== $onProgress) {
                    $onProgress(2000, 1000000, 1);
                    $onProgress(4000, 1000000, 1);
                    $onProgress(2000, 50000, 0);
                    $onProgress(50000, 50000, 0);
                }

                return ['status1' => 1000000, 'status0' => 50000, 'elapsed' => 1.0];
            });

        $tester = new CommandTester(new PopulateRandomDataCommand($stub));
        $tester->execute([]);

        $output = $tester->getDisplay();
        $this->assertStringContainsString('status=1', $output);
        $this->assertStringContainsString('status=0', $output);
        $this->assertStringContainsString('1,000,000', $output);
        $this->assertStringContainsString('50,000', $output);
    }

    public function testExecuteHandlesServiceException(): void
    {
        $stub = $this->createStub(SmsServiceInterface::class);
        $stub->method('populateRandomData')
            ->willThrowException(new Exception('Connection failed'));

        $tester = new CommandTester(new PopulateRandomDataCommand($stub));
        $tester->execute([]);

        $this->assertStringContainsString('Connection failed', $tester->getDisplay());
        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
    }
}
