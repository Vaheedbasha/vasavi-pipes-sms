<?php

namespace App\Reports;

use App\Models\User;
use Illuminate\Support\Collection;

/** The detail tables behind the Stock and Inward analysis pages (the charts and exports come from App\Reports\Analytics). */
class ReportRegistry
{
    /** @return Collection<string, Report> keyed by report key */
    public static function all(): Collection
    {
        return collect([
            new CurrentStockReport,
            new InwardReport,
        ])->keyBy(fn (Report $r) => $r->key());
    }

    /** @return Collection<string, Report> */
    public static function availableTo(User $user): Collection
    {
        return self::all()->filter(fn (Report $r) => $r->availableTo($user));
    }

    public static function find(string $key): ?Report
    {
        return self::all()->get($key);
    }
}
