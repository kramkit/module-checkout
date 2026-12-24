<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use DateTimeImmutable;
use KramKit\Checkout\Model\DeliveryCalendar;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use PHPUnit\Framework\TestCase;

class DeliveryCalendarTest extends TestCase
{
    private function calendar(): DeliveryCalendar
    {
        return new DeliveryCalendar(
            $this->createStub(ScopeConfigInterface::class),
            $this->createStub(TimezoneInterface::class)
        );
    }

    public function testCutoffBlackoutAndExactRule(): void
    {
        $now = new DateTimeImmutable('2026-12-18 15:30:00', new \DateTimeZone('Europe/Paris'));
        $dates = $this->calendar()->calculate(
            "*|0|1234567|23:59\nflatrate_flatrate|0|12345|15:30",
            "2026-12-21, 2026-12-22\n2026-12-24",
            'flatrate_flatrate',
            $now
        );
        self::assertCount(7, $dates);
        self::assertSame('2026-12-23', $dates[0]->format('Y-m-d'));
        self::assertSame('2026-12-25', $dates[1]->format('Y-m-d'));
        self::assertSame('2026-12-18 15:30', $now->format('Y-m-d H:i'));
    }

    public function testWildcardAndBeforeCutoff(): void
    {
        $dates = $this->calendar()->calculate(
            '*|1|1234567|15:30',
            '',
            'pickup_store',
            new DateTimeImmutable('2026-12-18 15:29:00')
        );
        self::assertSame('2026-12-19', $dates[0]->format('Y-m-d'));
    }

    public function testInvalidRulesAndMissingMethodReturnNoDates(): void
    {
        $calendar = $this->calendar();
        $now = new DateTimeImmutable('2026-12-18');
        self::assertSame([], $calendar->calculate("*|31|12345|12:00\n*|1|8|25:00", '', 'test', $now));
        self::assertSame([], $calendar->calculate('*|0|1234567|12:00', '', '', $now));
    }

    public function testScanIsBoundedWhenEveryDateIsBlackedOut(): void
    {
        $start = new DateTimeImmutable('2026-01-01 10:00:00');
        $blackouts = [];
        for ($i = 0; $i < 366; $i++) {
            $blackouts[] = $start->modify('+' . $i . ' days')->format('Y-m-d');
        }
        self::assertSame([], $this->calendar()->calculate('*|0|1234567|23:59', implode(',', $blackouts), 'x', $start));
    }
}
