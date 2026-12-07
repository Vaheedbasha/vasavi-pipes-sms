<?php

namespace App\Livewire\Masters;

use App\Livewire\Concerns\HasDataTable;
use App\Livewire\Concerns\ManagesMasterRecords;
use App\Models\Department;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

/** Master Management > Departments (Admin only). Department is mandatory on every Outward voucher. */
#[Layout('layouts.app', ['crumbs' => [['Master Management'], ['Departments']]])]
#[Title('Departments')]
class Departments extends Component
{
    use HasDataTable;
    use Interactions;
    use ManagesMasterRecords;

    public string $name = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Department::class);
    }

    protected function modelClass(): string
    {
        return Department::class;
    }

    protected function noun(): string
    {
        return 'Department';
    }

    protected function baseQuery(): Builder
    {
        return Department::query();
    }

    protected function tableQuery(): Builder
    {
        return $this->baseQuery()
            ->withCount('machines')
            ->when($this->filter('status'), fn (Builder $q, $v) => $q->where('is_active', $v === 'active'));
    }

    protected function searchable(): array
    {
        return ['code', 'name'];
    }

    protected function sortable(): array
    {
        return ['code' => 'code', 'name' => 'name', 'machines' => 'machines_count', 'status' => 'is_active'];
    }

    protected function defaultSort(): array
    {
        return ['code', 'asc'];
    }

    protected function fillForm(?Model $record): void
    {
        $this->name = $record?->name ?? '';
    }

    public function save(): void
    {
        $record = $this->editing();

        $data = $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('departments', 'name')->ignore($record?->getKey())],
        ], attributes: ['name' => 'department name']);

        $name = preg_replace('/\s+/', ' ', trim($data['name']));

        if ($record) {
            $record->update(['name' => $name]);
        } else {
            Department::create(['name' => $name]);
        }

        $this->formOpen = false;
        $this->toast()->success($record ? 'Department updated' : 'Department added', $name)->send();
    }

    public function render(): View
    {
        $chips = collect([
            $this->filter('status') ? ['label' => 'Status: '.ucfirst((string) $this->filter('status')), 'clear' => 'status'] : null,
        ])->filter()->values()->all();

        return view('livewire.masters.departments', ['rows' => $this->rows(), 'chips' => $chips]);
    }
}
