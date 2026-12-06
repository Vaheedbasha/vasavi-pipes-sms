<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\CarbonImmutable;

/** Financial-year arithmetic. Starts on the 1st of `fy_start_month` (default April, docs 02 §5). */
class FinancialYear
{
    public static function startMonth(): int
    {
        $m = Setting::int('fy_start_month', 4);

        return ($m >= 1 && $m <= 12) ? $m : 4;
    }

    /** The calendar year in which the FY containing $on begins. */
    public static function startYearFor(?CarbonImmutable $on = null): int
    {
        $on ??= CarbonImmutable::today();

        return $on->month >= self::startMonth() ? $on->year : $on->year - 1;
    }

    public static function current(): int
    {
        return self::startYearFor();
    }

    /** @return array{0: string, 1: string} inclusive Y-m-d range */
    public static function range(int $startYear): array
    {
        $from = CarbonImmutable::create($startYear, self::startMonth(), 1)->startOfDay();

        return [$from->toDateString(), $from->addYear()->subDay()->toDateString()];
    }

    public static function label(int $startYear): string
    {
        $m = self::startMonth();

        return $m === 1 ? "FY {$startYear}" : sprintf('FY %d-%02d', $startYear, ($startYear + 1) % 100);
    }

    /** @return array<int, string> start year => label, newest first. */
    public static function options(int $count = 6): array
    {
        $options = [];
        for ($y = self::current(); $y > self::current() - $count; $y--) {
            $options[$y] = self::label($y);
        }

        return $options;
    }
}
