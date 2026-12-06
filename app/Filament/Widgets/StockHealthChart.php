<?php

namespace App\Filament\Widgets;

use App\Services\DashboardData;
use Filament\Widgets\ChartWidget;

/** Item stock health: healthy vs low vs out of stock. Counts only. */
class StockHealthChart extends ChartWidget
{
    protected static ?int $sort = 5;

    protected static bool $isLazy = false;

    protected ?string $heading = 'Stock health';

    protected ?string $description = 'Items by stock level against minimum';

    protected ?string $maxHeight = '260px';

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 1];

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $total = DashboardData::itemCount();
        $low = DashboardData::lowStockCount();
        $out = DashboardData::lowStockQuery()
            ->whereRaw('COALESCE((SELECT quantity FROM item_balances WHERE item_balances.item_id = items.id), 0) <= 0')->count();

        return [
            'datasets' => [['data' => [max(0, $total - $low), max(0, $low - $out), $out], 'backgroundColor' => ['#15803D', '#B45309', '#B42318']]],
            'labels' => ['Healthy', 'Low', 'Out of stock'],
        ];
    }
}
