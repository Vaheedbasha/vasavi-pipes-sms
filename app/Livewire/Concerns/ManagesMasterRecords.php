<?php

namespace App\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use LogicException;

/**
 * Behaviour shared by the Master Management screens: one add/edit form (modal), activate/deactivate, and for the
 * Operator-submitted masters (Category, Item, Supplier) the submit / approve / reject workflow.
 * Authorisation is always the model policy; the screen only supplies its query, labels and form.
 */
trait ManagesMasterRecords
{
    /** The record pop-up a list row opens: details plus every action the user may take. */
    public bool $viewOpen = false;

    #[Locked]
    public ?int $viewId = null;

    public bool $formOpen = false;

    public ?int $editingId = null;

    public bool $rejectOpen = false;

    public ?int $rejectId = null;

    public string $rejectReason = '';

    /** The model class this screen manages. @return class-string<Model> */
    abstract protected function modelClass(): string;

    /** Singular label for messages, e.g. "Category". */
    abstract protected function noun(): string;

    /** The authorised, scoped base query (without search/filters); also used to look up a row. */
    abstract protected function baseQuery(): Builder;

    /** Fills the form fields from a record (edit) or resets them (create). */
    abstract protected function fillForm(?Model $record): void;

    protected function record(int $id): Model
    {
        return $this->baseQuery()->findOrFail($id);
    }

    public function openView(int $id): void
    {
        Gate::authorize('viewAny', $this->modelClass());
        $this->viewId = $this->record($id)->getKey();
        $this->viewOpen = true;
    }

    #[Computed]
    public function viewing(): ?Model
    {
        return $this->viewId === null ? null : $this->baseQuery()->find($this->viewId);
    }

    public function openCreate(): void
    {
        Gate::authorize('create', $this->modelClass());
        $this->editingId = null;
        $this->fillForm(null);
        $this->resetValidation();
        $this->formOpen = true;
    }

    public function openEdit(int $id): void
    {
        $record = $this->record($id);
        Gate::authorize('update', $record);
        $this->viewOpen = false;
        $this->editingId = $record->getKey();
        $this->fillForm($record);
        $this->resetValidation();
        $this->formOpen = true;
    }

    protected function editing(): ?Model
    {
        if ($this->editingId === null) {
            Gate::authorize('create', $this->modelClass());

            return null;
        }

        $record = $this->record($this->editingId);
        Gate::authorize('update', $record);

        return $record;
    }

    public function askToggle(int $id): void
    {
        $record = $this->record($id);
        Gate::authorize('toggleActive', $record);

        if (! $record->is_active) {
            $this->toggle($id);

            return;
        }

        $this->dialog()
            ->question("Deactivate {$record->name}?", 'It stays on past transactions but can no longer be chosen on new ones. You can activate it again later.')
            ->confirm('Deactivate', 'toggle', $id)
            ->cancel('Cancel')
            ->send();
    }

    public function toggle(int $id): void
    {
        $record = $this->record($id);
        Gate::authorize('toggleActive', $record);

        $record->setActive(! $record->is_active);
        $this->toast()->success($record->is_active ? 'Activated' : 'Deactivated', "{$record->name} is now ".($record->is_active ? 'active' : 'inactive').'.')->send();
    }

    public function askSubmit(int $id): void
    {
        $record = $this->record($id);
        Gate::authorize('submit', $record);

        $this->dialog()
            ->question("Submit {$record->name} for approval?", 'An Admin will review it. You cannot edit it while it is pending.')
            ->confirm('Submit', 'submit', $id)
            ->cancel('Cancel')
            ->send();
    }

    public function submit(int $id): void
    {
        $record = $this->record($id);
        Gate::authorize('submit', $record);

        $record->submit(Auth::user());
        $this->toast()->success("{$this->noun()} submitted", 'An Admin will review it.')->send();
    }

    public function askApprove(int $id): void
    {
        $record = $this->record($id);
        Gate::authorize('approve', $record);

        $this->dialog()
            ->question("Approve {$record->name}?", 'It becomes available for use in transactions.')
            ->confirm('Approve', 'approve', $id)
            ->cancel('Cancel')
            ->send();
    }

    public function approve(int $id): void
    {
        $record = $this->record($id);
        Gate::authorize('approve', $record);

        try {
            $record->approve(Auth::user());
        } catch (LogicException $e) {
            $this->toast()->error('Cannot approve', $e->getMessage())->send();

            return;
        }

        $this->toast()->success("{$this->noun()} approved", "{$record->name} can now be used.")->send();
    }

    public function openReject(int $id): void
    {
        $record = $this->record($id);
        Gate::authorize('reject', $record);

        $this->viewOpen = false;
        $this->rejectId = $record->getKey();
        $this->rejectReason = '';
        $this->resetValidation();
        $this->rejectOpen = true;
    }

    public function saveReject(): void
    {
        $record = $this->record((int) $this->rejectId);
        Gate::authorize('reject', $record);

        $this->validate(['rejectReason' => ['required', 'string', 'max:500']], attributes: ['rejectReason' => 'rejection reason']);

        try {
            $record->reject(Auth::user(), trim($this->rejectReason));
        } catch (InvalidArgumentException|LogicException $e) {
            $this->addError('rejectReason', $e->getMessage());

            return;
        }

        $this->rejectOpen = false;
        $this->toast()->success("{$this->noun()} rejected", 'The submitter can see your reason and resubmit.')->send();
    }
}
