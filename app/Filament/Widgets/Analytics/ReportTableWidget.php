<?php

namespace App\Filament\Widgets\Analytics;

use App\Reports\Report;
use App\Reports\ReportRegistry;
use App\Services\Analytics\AnalyticsFilters;
use Filament\Support\Enums\Alignment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;

/** Supporting table for an analytics page, backed by a registered Report so rules and role limits live in one place. */
abstract class ReportTableWidget extends TableWidget
{
    use InteractsWithPageFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    abstract protected function reportKey(): string;

    abstract protected function tableHeading(): string;

    /** @return array<string, mixed> filters in the shape the Report understands */
    protected function reportFilters(AnalyticsFilters $f): array
    {
        [$from, $to] = $f->dateRange();

        return ['from' => $from, 'to' => $to, 'category_id' => $f->categoryId, 'item_id' => $f->itemId, 'supplier_id' => $f->supplierId, 'department_id' => $f->departmentId, 'machine_id' => $f->machine];
    }

    private function report(): Report
    {
        return ReportRegistry::find($this->reportKey()) ?? abort(404);
    }

    public function table(Table $table): Table
    {
        $report = $this->report();
        $user = Auth::user();

        $columns = [];
        foreach ($report->columns($user) as $key => $def) {
            $c = TextColumn::make($key)->label($def['label'])->sortable($def['sortable'])->searchable($def['searchable'])->wrap();
            $columns[] = match ($def['type']) {
                'date' => $c->date('d M Y'),
                'datetime' => $c->dateTime('d M Y H:i'),
                'qty' => $c->numeric(2)->alignment(Alignment::End),
                'money' => $c->money('INR', decimalPlaces: 2)->alignment(Alignment::End),
                default => $c,
            };
        }

        return $table
            ->heading($this->tableHeading())
            ->records(fn (?string $search, ?string $sortColumn, ?string $sortDirection, int|string $page, int|string $recordsPerPage): LengthAwarePaginator => $report->paginate(
                $user, $this->reportFilters(AnalyticsFilters::fromArray($this->pageFilters)), $search, $sortColumn, $sortDirection ?? 'asc', (int) $page, (int) $recordsPerPage,
            ))
            ->columns($columns)
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->striped()
            ->emptyStateHeading('No records for this selection');
    }
}
