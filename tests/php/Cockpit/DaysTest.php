<?php

namespace Stiqon\Shop\Tests\Cockpit;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Stiqon\Shop\Cockpit\Days;

/**
 * The cockpit draws one bar per day of the shop. The database sums up per
 * hour, in UTC; these hours have to land on the right days.
 */
final class DaysTest extends TestCase
{
    private DateTimeZone $berlin;

    private DateTimeZone $utc;

    protected function setUp(): void
    {
        $this->berlin = new DateTimeZone('Europe/Berlin');
        $this->utc = new DateTimeZone('UTC');
    }

    public function test_every_day_is_there_once_the_oldest_first_and_today_last(): void
    {
        $days = Days::of([], $this->berlin, new DateTimeImmutable('2026-11-28 09:00', $this->utc), 30);

        $this->assertCount(30, $days);
        $this->assertSame('2026-10-30', $days[0]['day']);
        $this->assertSame(['day' => '2026-11-28', 'orders' => 0, 'revenue' => 0.0], $days[29]);
        $this->assertSame(array_values(array_unique(array_column($days, 'day'))), array_column($days, 'day'));
    }

    public function test_an_hour_lands_on_the_day_it_belongs_to_in_germany(): void
    {
        // Midnight in Berlin is 23:00 UTC in winter: that hour already belongs to the next day.
        $days = Days::of([
            ['hour' => '2026-11-27 22', 'orders' => '1', 'revenue' => '10.00000000'],
            ['hour' => '2026-11-27 23', 'orders' => '2', 'revenue' => '5.50000000'],
        ], $this->berlin, new DateTimeImmutable('2026-11-28 09:00', $this->utc), 2);

        $this->assertSame([
            ['day' => '2026-11-27', 'orders' => 1, 'revenue' => 10.0],
            ['day' => '2026-11-28', 'orders' => 2, 'revenue' => 5.5],
        ], $days);
    }

    public function test_in_summer_the_day_begins_two_hours_earlier_in_utc(): void
    {
        $days = Days::of([
            ['hour' => '2026-06-30 21', 'orders' => 1, 'revenue' => 1],
            ['hour' => '2026-06-30 22', 'orders' => 1, 'revenue' => 1],
        ], $this->berlin, new DateTimeImmutable('2026-07-01 12:00', $this->utc), 2);

        $this->assertSame([1, 1], array_column($days, 'orders'));
        $this->assertSame(['2026-06-30', '2026-07-01'], array_column($days, 'day'));
    }

    public function test_the_day_the_clocks_go_back_has_25_hours(): void
    {
        // 25 October 2026 runs from 22:00 UTC on the 24th (summer time) to 23:00 UTC on the 25th (winter time).
        $hours = [['hour' => '2026-10-24 21', 'orders' => 1, 'revenue' => 0]];

        for ($at = new DateTimeImmutable('2026-10-24 22:00', $this->utc); $at <= new DateTimeImmutable('2026-10-25 22:00', $this->utc); $at = $at->modify('+1 hour')) {
            $hours[] = ['hour' => $at->format('Y-m-d H'), 'orders' => 1, 'revenue' => 0];
        }

        $hours[] = ['hour' => '2026-10-25 23', 'orders' => 1, 'revenue' => 0];

        $days = Days::of($hours, $this->berlin, new DateTimeImmutable('2026-10-26 12:00', $this->utc), 3);

        $this->assertSame([
            ['day' => '2026-10-24', 'orders' => 1, 'revenue' => 0.0],
            ['day' => '2026-10-25', 'orders' => 25, 'revenue' => 0.0],
            ['day' => '2026-10-26', 'orders' => 1, 'revenue' => 0.0],
        ], $days);
    }

    public function test_a_refund_lowers_the_revenue_of_its_day_and_adds_no_order(): void
    {
        $days = Days::of([
            ['hour' => '2026-11-28 08', 'orders' => '1', 'revenue' => '30.00000000'],
            ['hour' => '2026-11-28 09', 'orders' => '0', 'revenue' => '-5.00000000'],
        ], $this->berlin, new DateTimeImmutable('2026-11-28 10:00', $this->utc), 1);

        $this->assertSame([['day' => '2026-11-28', 'orders' => 1, 'revenue' => 25.0]], $days);
    }

    public function test_the_revenue_comes_in_cents(): void
    {
        $days = Days::of([
            ['hour' => '2026-11-28 08', 'orders' => 1, 'revenue' => '0.10000000'],
            ['hour' => '2026-11-28 09', 'orders' => 1, 'revenue' => '0.20000000'],
        ], $this->berlin, new DateTimeImmutable('2026-11-28 10:00', $this->utc), 1);

        $this->assertSame(0.3, $days[0]['revenue']);
    }

    public function test_hours_outside_the_days_and_rows_of_another_shape_are_left_out(): void
    {
        $days = Days::of([
            // The day before the first one, in Berlin.
            ['hour' => '2026-11-26 22', 'orders' => 5, 'revenue' => 5],
            // Not yet: a clock that runs ahead.
            ['hour' => '2026-11-28 23', 'orders' => 5, 'revenue' => 5],
            ['hour' => null, 'orders' => 5, 'revenue' => 5],
            ['hour' => 'gestern', 'orders' => 5, 'revenue' => 5],
            ['orders' => 5],
            'kaputt',
        ], $this->berlin, new DateTimeImmutable('2026-11-28 10:00', $this->utc), 1);

        $this->assertSame([['day' => '2026-11-28', 'orders' => 0, 'revenue' => 0.0]], $days);
    }

    public function test_the_first_day_begins_at_midnight_in_the_shop(): void
    {
        $now = new DateTimeImmutable('2026-11-28 09:00', $this->utc);

        // 30 October, 00:00 in Berlin: winter time since the 25th, one hour ahead of UTC.
        $this->assertSame('2026-10-29 23:00:00', Days::start($this->berlin, $now, 30)->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', Days::start($this->berlin, $now, 30)->getTimezone()->getName());
        $this->assertSame('2026-11-28 00:00:00', Days::start($this->utc, $now, 1)->format('Y-m-d H:i:s'));
        // A shop set to an offset instead of a place.
        $this->assertSame('2026-11-27 22:00:00', Days::start(new DateTimeZone('+02:00'), $now, 1)->format('Y-m-d H:i:s'));
    }
}
