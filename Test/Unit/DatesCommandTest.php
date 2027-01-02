<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use DateTime;
use DateTimeZone;
use KramKit\Checkout\Console\Command\Dates;
use KramKit\Checkout\Model\DeliveryCalendar;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class DatesCommandTest extends TestCase
{
    private function command(): CommandTester
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(3);
        $store->method('getCode')->willReturn('test');
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('scopeDate')->willReturnCallback(static function ($id, $date, $time) {
            self::assertSame(3, $id);
            self::assertTrue($time);
            return $date ?? new DateTime('2027-03-26 15:00', new DateTimeZone('Europe/Paris'));
        });
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnMap([
            ['kramkit_checkout/general/delivery_calendar', 'store', 3, 'ground|0|1234567|15:00'],
            ['kramkit_checkout/general/delivery_blackouts', 'store', 3, 'ground|2027-03-27..2027-03-29'],
        ]);
        return new CommandTester(new Dates($stores, $timezone, new DeliveryCalendar($config, $timezone)));
    }

    public function testPreviewAppliesStoreTimeCutoffAndMethodClosures(): void
    {
        $command = $this->command();
        $args = ['--store' => 'test', '--method' => 'ground'];
        self::assertSame(0, $command->execute($args));
        self::assertStringContainsString("15:00 Europe/Paris\n2027-03-30 Tue", $command->getDisplay(true));
        self::assertSame(0, $command->execute($args + ['--at' => '2027-03-26 14:59']));
        self::assertStringContainsString("2027-03-26 Fri\n2027-03-30 Tue", $command->getDisplay(true));
        self::assertSame(1, $command->execute(['--store' => 'test', '--method' => 'express']));
        self::assertStringContainsString('No preferred dates', $command->getDisplay());
    }

    public function testRejectsAmbiguousMethodAndNonexistentLocalTime(): void
    {
        $command = $this->command();
        self::assertSame(2, $command->execute(['--store' => 'test', '--method' => '*']));
        foreach (['2027-02-29 10:00', '2027-03-28 02:30', '2027-03-28 24:00', 'tomorrow'] as $at) {
            self::assertSame(2, $command->execute(['--store' => 'test', '--method' => 'ground', '--at' => $at]));
        }
    }
}
