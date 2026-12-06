<?php

namespace App\Filament\Widgets;

use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

/** Posted Inward vs Outward voucher counts for the last 6 months. Counts only, so safe for every role. */
class MovementTrendChart extends ChartWidget
{
    protected static ?int $sort = 4;

    protected static bool $isLazy = false;

    protected ?string $heading = 'Inward vs Outward activity';

    protected ?string $description = 'Posted vouchers per month (last 6 months)';

    protected ?string $maxHeight = '260px';

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 1];

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $months = collect(range(5, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i));
        $from = $months->first()->toDateString();

        $count = fn (string $table) => DB::table($table)->where('status', 'posted')->where('transaction_date', '>=', $from)
            ->selectRaw("DATE_FORMAT(transaction_date, '%Y-%m') AS m, COUNT(*) AS c")->groupBy('m')->pluck('c', 'm');

        $in = $count('inward_transactions');
        $out = $count('outward_vouchers');

        return [
            'datasets' => [
                ['label' => 'Inward', 'data' => $months->map(fn ($m) => (int) ($in[$m->format('Y-m')] ?? 0))->all(), 'borderColor' => '#15803D', 'backgroundColor' => 'rgba(21,128,61,.15)', 'fill' => true, 'tension' => 0.35],
                ['label' => 'Outward', 'data' => $months->map(fn ($m) => (int) ($out[$m->format('Y-m')] ?? 0))->all(), 'borderColor' => '#2457C5', 'backgroundColor' => 'rgba(36,87,197,.15)', 'fill' => true, 'tension' => 0.35],
            ],
            'labels' => $months->map(fn ($m) => $m->format('M Y'))->all(),
        ];
    }
}
