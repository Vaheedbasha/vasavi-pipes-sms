<?php

namespace App\Livewire\Masters;

use App\Enums\ApprovalStatus;
use App\Livewire\Concerns\HasDataTable;
use App\Livewire\Concerns\ManagesMasterRecords;
use App\Models\Supplier;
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

/** Master Management > Suppliers. Operators propose, an Admin approves (docs/04 §3). */
#[Layout('layouts.app', ['crumbs' => [['Master Management'], ['Suppliers']]])]
#[Title('Suppliers')]
class Suppliers extends Component
{
    use HasDataTable;
    use Interactions;
    use ManagesMasterRecords;

    public string $name = '';

    public string $contact_person = '';

    public string $phone = '';

    public string $email = '';

    public string $address = '';

    public string $gstin = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Supplier::class);
    }

    protected function modelClass(): string
    {
        return Supplier::class;
    }

    protected function noun(): string
    {
        return 'Supplier';
    }

    protected function baseQuery(): Builder
    {
        return Supplier::query()->visibleTo(Auth::user());
    }

    protected function tableQuery(): Builder
    {
        return $this->baseQuery()->when($this->filter('status'), fn (Builder $q, $v) => $q->where('status', $v));
    }

    protected function searchable(): array
    {
        return ['code', 'name', 'contact_person', 'phone', 'gstin'];
    }

    protected function sortable(): array
    {
        return ['code' => 'code', 'name' => 'name', 'contact' => 'contact_person', 'status' => 'status'];
    }

    protected function defaultSort(): array
    {
        return ['code', 'asc'];
    }

    protected function fillForm(?Model $record): void
    {
        foreach (['name', 'contact_person', 'phone', 'email', 'address', 'gstin'] as $field) {
            $this->{$field} = (string) ($record?->{$field} ?? '');
        }
    }

    public function save(): void
    {
        $record = $this->editing();
        $this->gstin = strtoupper(trim($this->gstin));

        $data = $this->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('suppliers', 'name')->ignore($record?->getKey())],
            'contact_person' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9][0-9 \-]{5,18}[0-9]$/'],
            'email' => ['nullable', 'email:rfc', 'max:150'],
            'address' => ['required', 'string', 'max:500'],
            'gstin' => ['nullable', 'string', 'max:15', 'regex:'.Supplier::GSTIN_PATTERN, Rule::unique('suppliers', 'gstin')->ignore($record?->getKey())],
        ], [
            'phone.regex' => 'Enter a valid phone number.',
            'gstin.regex' => 'Enter a valid 15-character GSTIN.',
        ], ['name' => 'supplier name', 'contact_person' => 'contact person', 'gstin' => 'GSTIN']);

        $payload = collect($data)->map(fn ($v) => is_string($v) ? trim($v) : $v)->all();

        if ($record) {
            $record->update($payload);
        } else {
            $record = Supplier::create($payload);
        }

        $this->formOpen = false;
        $this->toast()->success('Supplier saved', Auth::user()->isAdmin() ? "{$record->name} is approved and ready to use." : "{$record->name} is saved as a draft. Submit it for approval when ready.")->send();
    }

    public function render(): View
    {
        $chips = collect([
            $this->filter('status') ? ['label' => 'Status: '.(ApprovalStatus::tryFrom((string) $this->filter('status'))?->label() ?? $this->filter('status')), 'clear' => 'status'] : null,
        ])->filter()->values()->all();

        return view('livewire.masters.suppliers', ['rows' => $this->rows(), 'chips' => $chips, 'statuses' => ApprovalStatus::cases()]);
    }
}
