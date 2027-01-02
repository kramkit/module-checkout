<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use DateTimeImmutable;
use DateTimeZone;
use KramKit\Checkout\Model\DeliveryBlackouts;
use KramKit\Checkout\Model\DeliveryCalendar;
use KramKit\Checkout\Model\OrderFields;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DeliveryBlackoutsTest extends TestCase
{
    public function testLegacyDatesAndOverlappingClosuresAreAdditive(): void
    {
        $raw = "2028-02-27, * | 2028-02-29 .. 2028-03-02\r\n"
            . "express.xy-1 | 2028-02-28..2028-03-01\nexpress.xy-1|2028-02-28..2028-03-03\n"
            . "express.xy-1|2028-03-02\ninstore_pickup|2028-03-04";
        self::assertSame([
            '2028-02-27' => '2028-02-27',
            '2028-02-28' => '2028-03-03',
        ], DeliveryBlackouts::intervals($raw, 'express.xy-1'));
        self::assertSame([
            '2028-02-27' => '2028-02-27',
            '2028-02-29' => '2028-03-02',
            '2028-03-04' => '2028-03-04',
        ], DeliveryBlackouts::intervals($raw, 'instore_pickup'));
    }

    #[DataProvider('invalidEntries')]
    public function testRejectsInvalidDatesScopesAndReversedRanges(string $entry): void
    {
        self::assertNull(DeliveryBlackouts::parse($entry));
    }

    public static function invalidEntries(): array
    {
        return [
            ['2027-02-29'], ['0000-01-01'], ['2027-1-01'], ['2027-04-31'], ['2027-12-31..2027-01-01'],
            ['2027-01-01..'], ['..2027-01-01'], ['2027-01-01..2027-01-02..2027-01-03'],
            ['|2027-01-01'], ['flat*|2027-01-01'], ['a|b|2027-01-01'], ['x y|2027-01-01'],
            ['2027-12-31..2028-02-30'], ['0'],
        ];
    }

    public function testCalendarUsesBothBoundariesAcrossDstAndNeverExpandsLongClosures(): void
    {
        $calendar = new DeliveryCalendar(
            $this->createStub(ScopeConfigInterface::class),
            $this->createStub(TimezoneInterface::class)
        );
        $now = new DateTimeImmutable('2027-03-26 14:59', new DateTimeZone('Europe/Paris'));
        $rules = "*|0|1234567|15:00\nexpress|1|1234567|15:00";
        $raw = "express|2027-03-27..2027-03-29,2027-03-31,instore_pickup|2027-03-26..9999-12-31";
        $dates = $calendar->calculate($rules, $raw, 'express', $now);
        self::assertSame(['2027-03-30', '2027-04-01', '2027-04-02', '2027-04-03', '2027-04-04',
            '2027-04-05', '2027-04-06'], array_map(fn ($date) => $date->format('Y-m-d'), $dates));
        self::assertSame('2027-03-26', $calendar->calculate($rules, $raw, 'other', $now)[0]->format('Y-m-d'));
        self::assertSame([], $calendar->calculate($rules, $raw, 'instore_pickup', $now));
    }

    public function testClosureCannotSilentlyDropAnAlreadyReviewedRequest(): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $calendar = new DeliveryCalendar($config, $this->createStub(TimezoneInterface::class));
        $fields = new OrderFields($config, $calendar);
        $old = ['requested_date' => ['options' => ['2027-01-01' => 'Jan 1, 2027'], 'required' => false]];
        $this->expectException(LocalizedException::class);
        $fields->answers([], $fields->signature($old), ['requested_date' => '2027-01-01']);
    }
}
