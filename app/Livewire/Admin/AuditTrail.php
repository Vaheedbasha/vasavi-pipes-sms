<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\HasDataTable;
use App\Models\AuditLog;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Administration > Audit Trail (Admin only): who did what and when. Read-only; entries are append-only. */
#[Layout('layouts.app', ['crumbs' => [['Administration & Control'], ['Audit Trail']]])]
#[Title('Audit Trail')]
class AuditTrail extends Component
{
    use HasDataTable;

    public ?int $detailId = null;

    public bool $detailOpen = false;

    public function mount(): void
    {
        Gate::authorize('viewAny', AuditLog::class);
    }

    protected function tableQuery(): Builder
    {
        return AuditLog::query()
            ->when($this->filter('action'), fn (Builder $q, $v) => $q->where('action', $v))
            ->when($this->filter('actor'), fn (Builder $q, $v) => $q->where('actor_id', $v))
            ->when($this->filter('from'), fn (Builder $q, $v) => $q->where('created_at', '>=', $v.' 00:00:00'))
            ->when($this->filter('to'), fn (Builder $q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'));
    }

    protected function searchable(): array
    {
        return ['action', 'actor_label', 'subject_type'];
    }

    protected function sortable(): array
    {
        return ['when' => 'id', 'user' => 'actor_label', 'action' => 'action'];
    }

    public function showDetail(int $id): void
    {
        Gate::authorize('viewAny', AuditLog::class);
        $this->detailId = AuditLog::findOrFail($id)->id;
        $this->detailOpen = true;
    }

    /** Colour family of an action, always shown with its text. */
    public static function tone(string $action): string
    {
        return match (true) {
            str_contains($action, 'reversed'), str_contains($action, 'rejected'), str_contains($action, 'deleted'), str_contains($action, 'disabled') => 'red',
            str_contains($action, 'posted'), str_contains($action, 'approved'), str_contains($action, 'restored') => 'green',
            str_contains($action, 'exported'), str_contains($action, 'backup') => 'primary',
            default => 'gray',
        };
    }

    public static function subjectLabel(AuditLog $log): string
    {
        return $log->subject_type ? class_basename($log->subject_type).' #'.$log->subject_id : '—';
    }

    public function render(): View
    {
        $actors = AuditLog::query()->whereNotNull('actor_label')->distinct()->orderBy('actor_label')->pluck('actor_label', 'actor_id');
        $chips = collect([
            $this->filter('action') ? ['label' => 'Action: '.$this->filter('action'), 'clear' => 'action'] : null,
            $this->filter('actor') ? ['label' => 'User: '.($actors[$this->filter('actor')] ?? $this->filter('actor')), 'clear' => 'actor'] : null,
            $this->filter('from') ? ['label' => 'From '.$this->filter('from'), 'clear' => 'from'] : null,
            $this->filter('to') ? ['label' => 'To '.$this->filter('to'), 'clear' => 'to'] : null,
        ])->filter()->values()->all();

        return view('livewire.admin.audit-trail', [
            'rows' => $this->rows(),
            'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
            'actors' => $actors,
            'chips' => $chips,
            'detail' => $this->detailOpen && $this->detailId ? AuditLog::find($this->detailId) : null,
        ]);
    }
}
