<?php

namespace App\Filament\Widgets\Analytics;

use App\Services\Analytics\AnalyticsFilters;
use App\Services\Analytics\ConsumptionAnalytics;
use Filament\Support\Enums\Alignment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;

/** Supporting detail rows (Department / Machine / Item) behind the charts; same filters, search, sort, pagination. */
class ConsumptionDetailTable extends TableWidget
{
    use InteractsWithPageFilters;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $svc = new ConsumptionAnalytics(Auth::user());
        $admin = Auth::user()->isAdmin();

        $columns = [
            TextColumn::make('department')->label('Department')->sortable()->searchable(),
            TextColumn::make('machine')->label('Machine')->sortable()->searchable(),
            TextColumn::make('item')->label('Item')->sortable()->searchable()->wrap(),
            TextColumn::make('category')->label('Category')->sortable()->toggleable(),
            TextColumn::make('uom')->label('UOM')->sortable(),
            TextColumn::make('outward_qty')->label('Issued')->numeric(2)->alignment(Alignment::End)->sortable(),
            TextColumn::make('return_qty')->label('Returned (accepted)')->numeric(2)->alignment(Alignment::End)->sortable(),
            TextColumn::make('net_qty')->label('Net qty')->numeric(2)->alignment(Alignment::End)->sortable()->weight('semibold'),
        ];
        if ($admin) {
            array_push($columns,
                TextColumn::make('outward_value')->label('Issued value')->money('INR')->alignment(Alignment::End)->sortable(),
                TextColumn::make('return_value')->label('Returned value')->money('INR')->alignment(Alignment::End)->sortable(),
                TextColumn::make('net_value')->label('Net value')->money('INR')->alignment(Alignment::End)->sortable()->weight('semibold'),
            );
        }

        return $table
            ->heading('Supporting detail')
            ->description('Every row behind the charts above, with the same filters.')
            ->records(function (?string $search, ?string $sortColumn, ?string $sortDirection, int|string $page, int|string $recordsPerPage) use ($svc): LengthAwarePaginator {
                $f = AnalyticsFilters::fromArray($this->pageFilters);
                $p = $svc->detailQuery($f, $search, $sortColumn, $sortDirection ?? 'asc')->paginate((int) $recordsPerPage, ['*'], 'page', (int) $page);
                $p->setCollection($p->getCollection()->map(function ($r) {
                    $row = (array) $r;
                    $row['__key'] = md5(json_encode($row));

                    return $row;
                }));

                return $p;
            })
            ->columns($columns)
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->striped()
            ->emptyStateHeading('No consumption in this selection')
            ->emptyStateDescription('Widen the period or clear a filter.');
    }
}
