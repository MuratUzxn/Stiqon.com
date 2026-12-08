<?php

namespace Stiqon\Shop\Cockpit;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Turns sums per hour into sums per calendar day of the shop.
 *
 * The database keeps the time of an order in UTC. Summed up there hour by
 * hour, each hour lands on the day it belongs to in the shop's time zone –
 * exactly so for every zone a whole number of hours away from UTC, Germany's
 * included, in summer as in winter.
 */
final class Days
{
    /**
     * Where the first of the last $count days begins: midnight in the shop's
     * time zone, given in UTC as the database keeps its times.
     */
    public static function start(DateTimeZone $zone, DateTimeImmutable $now, int $count): DateTimeImmutable
    {
        return self::today($zone, $now)->modify('-'.max(0, $count - 1).' days')->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * The last $count days, the oldest first and today last, each with the
     * orders and the revenue of the hours that fall on it. Days without either
     * are there with zeros; hours outside the days are left out.
     *
     * @param  iterable<mixed>  $hours  rows with "hour" ("Y-m-d H", UTC), "orders" and "revenue"
     * @return list<array{day: string, orders: int, revenue: float}>
     */
    public static function of(iterable $hours, DateTimeZone $zone, DateTimeImmutable $now, int $count): array
    {
        $today = self::today($zone, $now);
        $days = [];

        for ($back = $count - 1; $back >= 0; $back--) {
            $days[$today->modify("-{$back} days")->format('Y-m-d')] = ['orders' => 0, 'revenue' => 0.0];
        }

        $utc = new DateTimeZone('UTC');

        foreach ($hours as $hour) {
            if (! is_array($hour) || ! is_string($hour['hour'] ?? null)) {
                continue;
            }

            $start = DateTimeImmutable::createFromFormat('!Y-m-d H', $hour['hour'], $utc);
            $day = $start === false ? null : $start->setTimezone($zone)->format('Y-m-d');

            if ($day === null || ! isset($days[$day])) {
                continue;
            }

            $days[$day]['orders'] += (int) ($hour['orders'] ?? 0);
            $days[$day]['revenue'] += (float) ($hour['revenue'] ?? 0);
        }

        $list = [];

        foreach ($days as $day => $sums) {
            $list[] = ['day' => $day, 'orders' => $sums['orders'], 'revenue' => round($sums['revenue'], 2)];
        }

        return $list;
    }

    private static function today(DateTimeZone $zone, DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->setTimezone($zone)->setTime(0, 0);
    }
}
