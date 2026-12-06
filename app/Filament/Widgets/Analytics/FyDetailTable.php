<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\ConsumptionAnalytics;
use App\Support\FinancialYear;
use Filament\Support\Enums\Alignment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Auth;

/** Department x financial year grid: net consumption (₹ for Admin, quantity in the chosen UOM otherwise). */
class FyDetailTable extends TableWidget
{
    use InteractsWithPageFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    /** @return array<int, int> */
    private function years(AnalyticsFilters $f): array
    {
        $y = $f->compare !== [] ? $f->compare : [FinancialYear::current(), FinancialYear::current() - 1, FinancialYear::current() - 2];
        sort($y);

        return array_values(array_unique($y));
    }

    public function table(Table $table): Table
    {
        $user = Auth::user();
        $admin = $user->isAdmin();
        $f = AnalyticsFilters::fromArray($this->pageFilters);
        $years = $this->years($f);

        $columns = [TextColumn::make('department')->label('Department')->sortable()->searchable()];
        foreach ($years as $fy) {
            $c = TextColumn::make("fy_{$fy}")->label(FinancialYear::label($fy))->alignment(Alignment::End)->sortable();
            $columns[] = $admin ? $c->money('INR', decimalPlaces: 2) : $c->numeric(2);
        }
        $columns[] = TextColumn::make('change')->label('Latest vs previous')->alignment(Alignment::End)->badge()
            ->formatStateUsing(fn ($state) => $state === null ? '—' : sprintf('%s%.1f%%', $state >= 0 ? '+' : '', $state))
            ->color(fn ($state) => $state === null ? 'gray' : ($state > 0 ? 'warning' : 'success'));

        return $table
            ->heading('Department comparison across financial years')
            ->description($admin ? 'Net consumption value' : 'Net quantity in the selected UOM')
            ->records(function (?string $search, ?string $sortColumn, ?string $sortDirection) use ($user, $f, $years, $admin): array {
                $svc = new ConsumptionAnalytics($user);
                $key = $admin ? 'net_value' : 'net_qty';
                $base = $admin ? $f : $f->withUom($f->uomId ?: array_key_first($svc->uomOptions($f)));

                $grid = [];
                foreach ($years as $fy) {
                    foreach ($svc->grouped('department', $base->withRange(...FinancialYear::range($fy))) as $r) {
                        $grid[$r['label']]["fy_{$fy}"] = (float) $r[$key];
                    }
                }

                $rows = [];
                foreach ($grid as $dept => $vals) {
                    $row = ['__key' => md5($dept), 'department' => $dept];
                    foreach ($years as $fy) {
                        $row["fy_{$fy}"] = $vals["fy_{$fy}"] ?? 0.0;
                    }
                    $n = count($years);
                    $last = $row['fy_'.$years[$n - 1]];
                    $before = $n > 1 ? $row['fy_'.$years[$n - 2]] : 0.0;
                    $row['change'] = $n > 1 && $before > 0 ? round(($last - $before) / $before * 100, 1) : null;
                    $rows[] = $row;
                }

                if ($search) {
                    $rows = array_filter($rows, fn ($r) => stripos($r['department'], $search) !== false);
                }
                $col = $sortColumn ?: 'fy_'.end($years);
                usort($rows, fn ($a, $b) => (($a[$col] ?? 0) <=> ($b[$col] ?? 0)) * (($sortDirection ?? 'desc') === 'asc' ? 1 : -1));

                return $rows;
            })
            ->columns($columns)
            ->paginated(false)
            ->striped()
            ->emptyStateHeading('No consumption in the compared years');
    }
}
