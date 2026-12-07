<?php

namespace App\Livewire\Masters;

use App\Livewire\Concerns\HasDataTable;
use App\Livewire\Concerns\ManagesMasterRecords;
use App\Models\Uom;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

/** Master Management > Units of Measure (Admin only). Items pick from this list; there is no free-text UOM. */
#[Layout('layouts.app', ['crumbs' => [['Master Management'], ['Units of Measure']]])]
#[Title('Units of Measure')]
class Uoms extends Component
{
    use HasDataTable;
    use Interactions;
    use ManagesMasterRecords;

    public string $name = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Uom::class);
    }

    protected function modelClass(): string
    {
        return Uom::class;
    }

    protected function noun(): string
    {
        return 'Unit of measure';
    }

    protected function baseQuery(): Builder
    {
        return Uom::query();
    }

    protected function tableQuery(): Builder
    {
        return $this->baseQuery()
            ->withCount('items')
            ->when($this->filter('status'), fn (Builder $q, $v) => $q->where('is_active', $v === 'active'));
    }

    protected function searchable(): array
    {
        return ['name'];
    }

    protected function sortable(): array
    {
        return ['name' => 'name', 'status' => 'is_active', 'items' => 'items_count'];
    }

    protected function defaultSort(): array
    {
        return ['name', 'asc'];
    }

    protected function fillForm(?Model $record): void
    {
        $this->name = $record?->name ?? '';
    }

    public function save(): void
    {
        $record = $this->editing();

        $data = $this->validate([
            'name' => ['required', 'string', 'max:30', Rule::unique('uoms', 'name')->ignore($record?->getKey())],
        ], attributes: ['name' => 'unit of measure']);

        $name = preg_replace('/\s+/', ' ', trim($data['name']));

        if ($record) {
            $record->update(['name' => $name]);
        } else {
            Uom::create(['name' => $name, 'is_active' => true]);
        }

        $this->formOpen = false;
        $this->toast()->success($record ? 'Unit updated' : 'Unit added', $name)->send();
    }

    public function render(): View
    {
        $chips = collect([
            $this->filter('status') ? ['label' => 'Status: '.ucfirst((string) $this->filter('status')), 'clear' => 'status'] : null,
        ])->filter()->values()->all();

        return view('livewire.masters.uoms', ['rows' => $this->rows(), 'chips' => $chips]);
    }
}
