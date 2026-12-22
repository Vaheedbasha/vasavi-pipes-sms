<?php

namespace App\Services\Analytics;

use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\Machine;
use App\Models\Supplier;
use App\Models\Uom;
use App\Support\FinancialYear;

/**
 * Plain-words description of the current filters ("Period: FY 2026-27 · Item: ITM-0007 – Ball Bearing 6205"), used under
 * page titles, in chart subtitles and at the top of every exported file, so a chart or download always says what it is for.
 * Names only — never money — so it is safe for every role.
 */
final class AnalyticsContext
{
    /**
     * @param  array<string, mixed>  $filters  page filter state
     * @return array<int, array{label: string, value: string}>
     */
    public static function parts(array $filters): array
    {
        $f = AnalyticsFilters::fromArray($filters);
        [$from, $to] = $f->dateRange();

        if ($f->from || $f->to) {
            $period = ($from ?? 'start').' to '.($to ?? 'today');
        } elseif ($f->fy) {
            $period = FinancialYear::label($f->fy);
        } else {
            $period = 'All time';
        }

        // When financial years are being compared, that comparison is the period: a single "Period" would contradict it.
        $parts = $f->compare !== [] ? [] : [['label' => 'Period', 'value' => $period]];
        $add = function (string $label, ?string $value) use (&$parts): void {
            if ($value) {
                $parts[] = ['label' => $label, 'value' => $value];
            }
        };

        $item = $f->itemId ? Item::query()->find($f->itemId) : null;
        $add('Department', $f->departmentId ? Department::query()->find($f->departmentId)?->name : null);
        $add('Machine', $f->machine === 'none' ? ConsumptionAnalytics::NOT_SPECIFIED : ($f->machine ? Machine::query()->find((int) $f->machine)?->name : null));
        $add('Category', $f->categoryId ? Category::query()->find($f->categoryId)?->name : null);
        $add('Item', $item ? "{$item->code} – {$item->name}" : null);
        $add('Supplier', $f->supplierId ? Supplier::query()->find($f->supplierId)?->name : null);
        $add('UOM', $f->uomId ? Uom::query()->find($f->uomId)?->name : null);
        if ($f->compare !== []) {
            $years = $f->compare;
            sort($years);
            $add('Compared', implode(', ', array_map(fn ($y) => FinancialYear::label($y), $years)));
        }

        return $parts;
    }

    /** @param  array<string, mixed>  $filters */
    public static function line(array $filters): string
    {
        $parts = self::parts($filters);
        $text = implode(' · ', array_map(fn ($p) => "{$p['label']}: {$p['value']}", $parts));

        return array_diff(array_column($parts, 'label'), ['Period', 'Compared']) === [] ? $text.' · all departments, machines, categories and items' : $text;
    }

    /** Short filename fragment, e.g. "itm-0007_fy-2026-27". @param  array<string, mixed>  $filters */
    public static function slug(array $filters): string
    {
        $bits = [];
        foreach (self::parts($filters) as $p) {
            $value = $p['label'] === 'Item' ? explode(' – ', $p['value'])[0] : $p['value'];
            $bits[] = str($value)->slug()->toString();
        }

        return implode('_', array_filter($bits));
    }
}
