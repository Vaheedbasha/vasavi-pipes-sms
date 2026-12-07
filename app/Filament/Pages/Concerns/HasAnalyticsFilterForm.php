<?php

namespace App\Filament\Pages\Concerns;

use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\Machine;
use App\Models\Supplier;
use App\Models\Uom;
use App\Services\Analytics\AnalyticsContext;
use App\Services\Analytics\AnalyticsFilters;
use App\Services\AnalyticsExporter;
use App\Services\ConsumptionReport;
use App\Support\FinancialYear;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Shared filter bar for analytics pages. Its state feeds every widget on the page (KPIs, charts, table). */
trait HasAnalyticsFilterForm
{
    use HasFiltersForm;

    /** Pre-selected financial years for the compare field. @return array<int, int> */
    protected function defaultCompare(): array
    {
        return [];
    }

    /** Filter keys shown on this page. Pages override to hide irrelevant fields. @return array<int, string> */
    protected function filterFieldKeys(): array
    {
        return ['fy', 'from', 'to', 'department', 'machine', 'category', 'item', 'supplier', 'uom', 'compare'];
    }

    public function filtersForm(Schema $schema): Schema
    {
        $admin = Auth::user()?->isAdmin() ?? false;
        $show = fn (string $key): bool => in_array($key, $this->filterFieldKeys(), true);

        return $schema->components([
            Section::make('Filters')->icon('heroicon-o-funnel')->collapsible()->compact()->columnSpanFull()->schema([
                Select::make('fy')->visible($show('fy'))->label('Financial year')->native(false)->selectablePlaceholder(false)->default(FinancialYear::current())->live()
                    ->options(['all' => 'All time'] + FinancialYear::options()),
                DatePicker::make('from')->visible($show('from'))->label('From date')->live()->helperText('Overrides the financial year'),
                DatePicker::make('to')->visible($show('to'))->label('To date')->live(),
                Select::make('department')->visible($show('department'))->label('Department')->searchable()->live()->placeholder('All departments')
                    ->options(fn () => Department::query()->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('machine')->visible($show('machine'))->label('Machine')->searchable()->live()->placeholder('All machines')
                    ->options(fn () => ['none' => ConsumptionReport::NOT_SPECIFIED] + Machine::query()->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('category')->visible($show('category'))->label('Item category')->searchable()->live()->placeholder('All categories')
                    ->options(fn () => Category::query()->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('item')->visible($show('item'))->label('Item')->searchable()->live()->placeholder('All items')
                    ->options(fn () => Item::query()->orderBy('name')->get()->mapWithKeys(fn (Item $i) => [$i->id => "{$i->code} – {$i->name}"])->all()),
                Select::make('supplier')->visible($show('supplier'))->label('Supplier')->searchable()->live()->placeholder('All suppliers')
                    ->options(fn () => Supplier::query()->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('uom')->visible($show('uom'))->label('UOM for quantity charts')->native(false)->live()->placeholder('Most active UOM')
                    ->options(fn () => Uom::query()->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('compare')->label('Compare financial years')->multiple()->native(false)->live()->visible($admin && $show('compare'))
                    ->default($this->defaultCompare())->options(FinancialYear::options())->helperText('Department value chart shows one bar series per year'),
            ])->columns(['default' => 1, 'md' => 2, 'xl' => 4]),
        ]);
    }

    /** @return array<int, Action|ActionGroup> */
    protected function getHeaderActions(): array
    {
        $direct = fn (string $name, string $label, string $format, string $scope, string $icon) => Action::make($name)->label($label)->icon($icon)->color('gray')
            ->action(fn () => $this->exportAnalytics($format, $scope));

        return [
            ActionGroup::make([
                $direct('xlsxFiltered', 'Excel with charts — filtered view', 'xlsx', 'filtered', 'heroicon-o-table-cells'),
                // The PDF embeds pictures of the live charts, so the browser captures them first (see chart-plugins.blade.php).
                Action::make('pdfFiltered')->label('PDF with charts — filtered view')->icon('heroicon-o-document-text')->color('gray')
                    ->action(fn () => $this->dispatch('analytics-export-pdf', id: $this->getId())),
                $direct('xlsxAll', 'Excel — export all data', 'xlsx', 'all', 'heroicon-o-arrow-down-tray'),
                $direct('pdfAll', 'PDF — export all data (tables)', 'pdf', 'all', 'heroicon-o-arrow-down-tray'),
            ])->label('Export')->icon('heroicon-o-arrow-down-tray')->button()->color('primary'),
        ];
    }

    /** Called from the browser with PNGs of the on-screen charts (heading => data URL). */
    public function exportPdfWithImages(array $images = []): StreamedResponse
    {
        return $this->exportAnalytics('pdf', 'filtered', $images);
    }

    /** @param  array<string, string>  $images */
    public function exportAnalytics(string $format, string $scope, array $images = []): StreamedResponse
    {
        $filters = $scope === 'filtered' ? ($this->filters ?? []) : ['fy' => 'all', 'compare' => $this->defaultCompare()];
        $file = AnalyticsExporter::export(static::class, Auth::user(), $format, $filters, $scope, $images);

        return response()->streamDownload(fn () => print ($file['content']), $file['filename'], ['Content-Type' => $file['mime']]);
    }

    /** Every chart gets its own full-width row so labels never crowd each other. */
    public function getColumns(): int|array
    {
        return 1;
    }

    /** States what the page is currently showing, in plain words. */
    public function getSubheading(): ?string
    {
        return 'Showing: '.AnalyticsContext::line($this->filters ?? []);
    }

    /** Widgets worth showing for the current filters (a chart is dropped when a filter already pins its dimension). @return array<int, mixed> */
    protected function relevantWidgets(): array
    {
        $f = AnalyticsFilters::fromArray($this->filters ?? []);

        return array_values(array_filter($this->getWidgets(), fn ($w) => ! is_string($w) || ! method_exists($w, 'relevantFor') || $w::relevantFor($f)));
    }

    public function getWidgetsContentComponent(): Component
    {
        return Grid::make($this->getColumns())->schema(fn (): array => $this->getWidgetsSchemaComponents($this->relevantWidgets()));
    }

    public function analyticsFilters(): AnalyticsFilters
    {
        return AnalyticsFilters::fromArray($this->filters);
    }
}
