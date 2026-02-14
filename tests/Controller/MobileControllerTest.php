<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\MobileController;
use App\Service\SmsServiceInterface;
use PHPUnit\Framework\TestCase;

final class MobileControllerTest extends TestCase
{
    public function testActionPopulateRandomDataDelegatesToService(): void
    {
        $mock = $this->createMock(SmsServiceInterface::class);
        $expected = ['status1' => 1000000, 'status0' => 50000, 'elapsed' => 1.5];
        $mock->expects($this->once())
            ->method('populateRandomData')
            ->with(null)
            ->willReturn($expected);

        $result = new MobileController($mock)->actionPopulateRandomData();

        $this->assertSame($expected, $result);
    }

    public function testActionPopulateRandomDataForwardsCallback(): void
    {
        $callback = static function (): void {};
        $mock = $this->createMock(SmsServiceInterface::class);
        $mock->expects($this->once())
            ->method('populateRandomData')
            ->with($this->identicalTo($callback))
            ->willReturn(['status1' => 0, 'status0' => 0, 'elapsed' => 0.0]);

        new MobileController($mock)->actionPopulateRandomData($callback);
    }

    public function testActionGetMessagesToSendDelegatesToService(): void
    {
        $expected = ['rows' => [], 'validTimezones' => ['Australia/Melbourne']];
        $mock = $this->createMock(SmsServiceInterface::class);
        $mock->expects($this->once())
            ->method('getMessagesToSend')
            ->willReturn($expected);

        $result = new MobileController($mock)->actionGetMessagesToSend();

        $this->assertSame($expected, $result);
    }
}
