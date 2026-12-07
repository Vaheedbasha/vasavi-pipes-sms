<?php

namespace App\Livewire\Masters;

use App\Enums\ApprovalStatus;
use App\Livewire\Concerns\HasDataTable;
use App\Livewire\Concerns\ManagesMasterRecords;
use App\Models\Category;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

/** Master Management > Categories. Operators propose, an Admin approves (docs/04 §3). */
#[Layout('layouts.app', ['crumbs' => [['Master Management'], ['Categories']]])]
#[Title('Categories')]
class Categories extends Component
{
    use HasDataTable;
    use Interactions;
    use ManagesMasterRecords;

    public string $name = '';

    public string $description = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Category::class);
    }

    protected function modelClass(): string
    {
        return Category::class;
    }

    protected function noun(): string
    {
        return 'Category';
    }

    protected function baseQuery(): Builder
    {
        return Category::query()->visibleTo(Auth::user());
    }

    protected function tableQuery(): Builder
    {
        return $this->baseQuery()
            ->with('creator:id,name')
            ->withCount('items')
            ->when($this->filter('status'), fn (Builder $q, $v) => $q->where('status', $v));
    }

    protected function searchable(): array
    {
        return ['code', 'name'];
    }

    protected function sortable(): array
    {
        return ['code' => 'code', 'name' => 'name', 'items' => 'items_count', 'status' => 'status'];
    }

    protected function defaultSort(): array
    {
        return ['code', 'asc'];
    }

    protected function fillForm(?Model $record): void
    {
        $this->name = $record?->name ?? '';
        $this->description = $record?->description ?? '';
    }

    public function save(): void
    {
        $record = $this->editing();

        $data = $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($record?->getKey())],
            'description' => ['nullable', 'string', 'max:255'],
        ], attributes: ['name' => 'category name']);

        $payload = ['name' => preg_replace('/\s+/', ' ', trim($data['name'])), 'description' => filled($data['description']) ? trim($data['description']) : null];

        if ($record) {
            $record->update($payload);
        } else {
            $record = Category::create($payload);
        }

        $this->formOpen = false;
        $this->toast()->success('Category saved', Auth::user()->isAdmin() ? "{$record->name} is approved and ready to use." : "{$record->name} is saved as a draft. Submit it for approval when ready.")->send();
    }

    public function render(): View
    {
        $chips = collect([
            $this->filter('status') ? ['label' => 'Status: '.(ApprovalStatus::tryFrom((string) $this->filter('status'))?->label() ?? $this->filter('status')), 'clear' => 'status'] : null,
        ])->filter()->values()->all();

        return view('livewire.masters.categories', ['rows' => $this->rows(), 'chips' => $chips, 'statuses' => ApprovalStatus::cases()]);
    }
}
