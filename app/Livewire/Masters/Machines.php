<?php

namespace App\Livewire\Masters;

use App\Livewire\Concerns\HasDataTable;
use App\Livewire\Concerns\ManagesMasterRecords;
use App\Models\Department;
use App\Models\Machine;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

/** Master Management > Machines (Admin only). One machine may serve several departments; Outward lines check the pairing. */
#[Layout('layouts.app', ['crumbs' => [['Master Management'], ['Machines']]])]
#[Title('Machines')]
class Machines extends Component
{
    use HasDataTable;
    use Interactions;
    use ManagesMasterRecords;

    public string $name = '';

    /** @var list<int|string> */
    public array $departmentIds = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', Machine::class);
    }

    protected function modelClass(): string
    {
        return Machine::class;
    }

    protected function noun(): string
    {
        return 'Machine';
    }

    protected function baseQuery(): Builder
    {
        return Machine::query();
    }

    protected function tableQuery(): Builder
    {
        return $this->baseQuery()
            ->with('departments:id,name')
            ->when($this->filter('status'), fn (Builder $q, $v) => $q->where('is_active', $v === 'active'))
            ->when($this->filter('department'), fn (Builder $q, $v) => $q->whereHas('departments', fn (Builder $d) => $d->whereKey($v)));
    }

    protected function searchable(): array
    {
        return ['code', 'name', 'departments.name'];
    }

    protected function sortable(): array
    {
        return ['code' => 'code', 'name' => 'name', 'status' => 'is_active'];
    }

    protected function defaultSort(): array
    {
        return ['code', 'asc'];
    }

    protected function fillForm(?Model $record): void
    {
        $this->name = $record?->name ?? '';
        $this->departmentIds = $record ? $record->departments()->pluck('departments.id')->map(fn ($id) => (string) $id)->all() : [];
    }

    public function save(): void
    {
        $record = $this->editing();

        $data = $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('machines', 'name')->ignore($record?->getKey())],
            'departmentIds' => ['required', 'array', 'min:1'],
            'departmentIds.*' => ['integer', 'exists:departments,id'],
        ], [
            'departmentIds.required' => 'Choose at least one department.',
            'departmentIds.min' => 'Choose at least one department.',
        ], ['name' => 'machine name']);

        $name = preg_replace('/\s+/', ' ', trim($data['name']));

        try {
            DB::transaction(function () use ($record, $name, $data, &$machine) {
                $machine = $record ?? new Machine;
                $machine->fill(['name' => $name])->save();
                $machine->syncDepartments($data['departmentIds']);
            });
        } catch (InvalidArgumentException $e) {
            $this->addError('departmentIds', $e->getMessage());

            return;
        }

        $this->formOpen = false;
        $this->toast()->success($record ? 'Machine updated' : 'Machine added', $name)->send();
    }

    public function render(): View
    {
        $departments = Department::query()->orderBy('name')->get(['id', 'name', 'is_active']);

        $chips = collect([
            $this->filter('status') ? ['label' => 'Status: '.ucfirst((string) $this->filter('status')), 'clear' => 'status'] : null,
            $this->filter('department') ? ['label' => 'Department: '.($departments->firstWhere('id', (int) $this->filter('department'))?->name ?? '?'), 'clear' => 'department'] : null,
        ])->filter()->values()->all();

        return view('livewire.masters.machines', [
            'rows' => $this->rows(),
            'chips' => $chips,
            'departments' => $departments,
            'editing' => $this->editingId,
        ]);
    }
}
