<?php

namespace App\Filament\Pages;

use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\Machine;
use App\Models\Supplier;
use App\Reports\Report;
use App\Reports\ReportRegistry;
use App\Reports\StockLedgerReport;
use App\Reports\StockVerificationReport;
use App\Reports\SupplierReturnsReport;
use App\Services\ConsumptionReport;
use App\Services\ReportExporter;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Support\Enums\Alignment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Generic viewer for any report in the registry: filters with visible chips, search, sorting and
 * pagination. Columns and rows come from the report definition, so Operators never receive money columns.
 */
class ReportViewer extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'reports/{report}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.report-viewer';

    public string $report = '';

    public static function getRoutePath(Panel $panel): string
    {
        return '/reports/{report}';
    }

    public function mount(string $report): void
    {
        $definition = ReportRegistry::find($report);

        abort_if($definition === null, 404);
        abort_unless($definition->availableTo(Auth::user()), 403);

        $this->report = $report;
    }

    public function getReport(): Report
    {
        return ReportRegistry::find($this->report) ?? abort(404);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->getReport()->title();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->getReport()->description();
    }

    public function getBreadcrumbs(): array
    {
        return [ReportsHub::getUrl() => 'Reports', $this->getReport()->title()];
    }

    /** @return array<int, Action|ActionGroup> */
    protected function getHeaderActions(): array
    {
        $make = fn (string $name, string $label, string $format, bool $filtered, string $icon) => Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color('gray')
            ->action(fn () => $this->download($format, $filtered));

        return [
            ActionGroup::make([
                $make('xlsxFiltered', 'Excel — filtered view', 'xlsx', true, 'heroicon-o-table-cells'),
                $make('pdfFiltered', 'PDF — filtered view', 'pdf', true, 'heroicon-o-document-text'),
                $make('xlsxAll', 'Excel — export all', 'xlsx', false, 'heroicon-o-arrow-down-tray'),
                $make('pdfAll', 'PDF — export all', 'pdf', false, 'heroicon-o-arrow-down-tray'),
            ])->label('Export')->icon('heroicon-o-arrow-down-tray')->button()->color('primary'),
        ];
    }

    public function download(string $format, bool $filtered): StreamedResponse
    {
        $report = $this->getReport();
        $filters = $filtered ? $this->normaliseFilters($this->tableFilters ?? []) : [];
        $search = $filtered ? ($this->tableSearch ?: null) : null;

        $file = ReportExporter::export($report, Auth::user(), $format, $filters, $search, $filtered ? 'filtered' : 'all');

        return response()->streamDownload(function () use ($file) {
            echo $file['content'];
        }, $file['filename'], ['Content-Type' => $file['mime']]);
    }

    public function table(Table $table): Table
    {
        $report = $this->getReport();
        $user = Auth::user();

        $columns = [];
        foreach ($report->columns($user) as $key => $def) {
            $column = TextColumn::make($key)->label($def['label'])->sortable($def['sortable'])->searchable($def['searchable'])->wrap();

            $column = match ($def['type']) {
                'date' => $column->date('d M Y'),
                'datetime' => $column->dateTime('d M Y H:i'),
                'qty' => $column->numeric(2)->alignment(Alignment::End),
                'money' => $column->money('INR', decimalPlaces: 2)->alignment(Alignment::End),
                default => $column,
            };

            if ($key === 'status' && method_exists($report, 'statusOptions')) {
                $options = $report::statusOptions();
                $column->badge()->formatStateUsing(fn ($state): string => $options[$state] ?? (string) $state);
            }

            $columns[] = $column;
        }

        return $table
            ->records(fn (array $filters, ?string $search, ?string $sortColumn, ?string $sortDirection, int|string $page, int|string $recordsPerPage): LengthAwarePaginator => $report->paginate(
                $user,
                $this->normaliseFilters($filters),
                $search,
                $sortColumn,
                $sortDirection ?? 'asc',
                (int) $page,
                (int) $recordsPerPage,
            ))
            ->columns($columns)
            ->filters($this->buildFilters($report))
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(['default' => 1, 'sm' => 2, 'lg' => 4])
            ->deferFilters(false)
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->striped()
            ->emptyStateHeading('No rows for these filters')
            ->emptyStateDescription('Widen the period or clear a filter.');
    }

    /** @return array<int, Filter|SelectFilter> */
    private function buildFilters(Report $report): array
    {
        $filters = [];

        foreach ($report->filterKeys() as $key) {
            $filters[] = match ($key) {
                'period' => Filter::make('period')->label('Period')
                    ->schema([DatePicker::make('from')->label('From'), DatePicker::make('to')->label('To')])->columns(2)
                    ->indicateUsing(function (array $data): array {
                        $out = [];
                        if (! empty($data['from'])) {
                            $out[] = 'From '.Carbon::parse($data['from'])->format('d M Y');
                        }
                        if (! empty($data['to'])) {
                            $out[] = 'To '.Carbon::parse($data['to'])->format('d M Y');
                        }

                        return $out;
                    }),
                'category_id' => SelectFilter::make('category_id')->label('Category')->searchable()
                    ->options(fn () => Category::query()->orderBy('name')->pluck('name', 'id')->all()),
                'item_id' => SelectFilter::make('item_id')->label('Item')->searchable()
                    ->options(fn () => Item::query()->orderBy('name')->get()->mapWithKeys(fn (Item $i) => [$i->id => "{$i->code} – {$i->name}"])->all()),
                'department_id' => SelectFilter::make('department_id')->label('Department')->searchable()
                    ->options(fn () => Department::query()->orderBy('name')->pluck('name', 'id')->all()),
                'machine_id' => SelectFilter::make('machine_id')->label('Machine')->searchable()
                    ->options(fn () => ['none' => ConsumptionReport::NOT_SPECIFIED] + Machine::query()->orderBy('name')->pluck('name', 'id')->all()),
                'supplier_id' => SelectFilter::make('supplier_id')->label('Supplier')->searchable()
                    ->options(fn () => Supplier::query()->orderBy('name')->pluck('name', 'id')->all()),
                'status' => SelectFilter::make('status')->label('Status')->options($this->statusOptions($report)),
                'movement_type' => SelectFilter::make('movement_type')->label('Movement type')->options(StockLedgerReport::typeOptions()),
                'low_stock' => Filter::make('low_stock')->label('Low stock only')->toggle(),
            };
        }

        return $filters;
    }

    /** @return array<string, string> */
    private function statusOptions(Report $report): array
    {
        return match (true) {
            $report instanceof SupplierReturnsReport => SupplierReturnsReport::statusOptions(),
            $report instanceof StockVerificationReport => StockVerificationReport::statusOptions(),
            default => [],
        };
    }

    /**
     * Table filter state -> the flat filter array reports understand.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function normaliseFilters(array $state): array
    {
        $flat = [
            'from' => $state['period']['from'] ?? null,
            'to' => $state['period']['to'] ?? null,
            'low_stock' => (bool) ($state['low_stock']['isActive'] ?? false),
        ];

        foreach (['category_id', 'item_id', 'department_id', 'machine_id', 'supplier_id', 'status', 'movement_type'] as $key) {
            $flat[$key] = $state[$key]['value'] ?? null;
        }

        return $flat;
    }
}
