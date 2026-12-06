<?php

namespace App\Filament\Pages;

use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\Machine;
use App\Services\ConsumptionReport;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/** Admin-only Cost Centre analysis: Department (primary) and Machine (secondary) consumption. */
class CostCentreConsumption extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|\UnitEnum|null $navigationGroup = 'Cost Centre Management';

    protected static ?string $navigationLabel = 'Consumption';

    protected static ?string $title = 'Cost Centre Consumption';

    protected static ?string $slug = 'cost-centre/consumption';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.pages.cost-centre-consumption';

    /** @var array<string, mixed> */
    public ?array $filters = [];

    public static function canAccess(): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->filtersForm->fill([
            'from' => ConsumptionReport::financialYearStart()->toDateString(),
            'to' => now()->toDateString(),
            'group_by' => 'department_machine',
        ]);
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('group_by')->label('View by')->native(false)->selectablePlaceholder(false)->live()->options([
                    'department_machine' => 'Department → Machine',
                    'department' => 'Department',
                    'machine' => 'Machine',
                    'item' => 'Item',
                    'category' => 'Category',
                    'month' => 'Month',
                ]),
                DatePicker::make('from')->label('From')->live(),
                DatePicker::make('to')->label('To')->live(),
                Select::make('department_id')->label('Department')->live()->searchable()->placeholder('All departments')
                    ->options(fn () => Department::query()->orderBy('name')->pluck('name', 'id')),
                Select::make('machine_id')->label('Machine')->live()->searchable()->placeholder('All machines')
                    ->options(fn () => ['none' => ConsumptionReport::NOT_SPECIFIED] + Machine::query()->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('category_id')->label('Category')->live()->searchable()->placeholder('All categories')
                    ->options(fn () => Category::query()->orderBy('name')->pluck('name', 'id')),
                Select::make('item_id')->label('Item')->live()->searchable()->placeholder('All items')
                    ->options(fn () => Item::query()->orderBy('name')->get()->mapWithKeys(fn (Item $i) => [$i->id => "{$i->code} – {$i->name}"])),
            ])
            ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
            ->statePath('filters');
    }

    /** @return Collection<int, array<string, mixed>> */
    public function getRows(): Collection
    {
        $filters = $this->filters ?? [];

        return ConsumptionReport::run(Auth::user(), [
            'from' => $filters['from'] ?? null,
            'to' => $filters['to'] ?? null,
            'department_id' => $filters['department_id'] ?? null,
            'machine_id' => $filters['machine_id'] ?? null,
            'category_id' => $filters['category_id'] ?? null,
            'item_id' => $filters['item_id'] ?? null,
        ], $filters['group_by'] ?? 'department_machine');
    }
}
