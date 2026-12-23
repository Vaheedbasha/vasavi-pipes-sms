<?php

namespace App\Livewire\Concerns;

use App\Reports\Report;
use App\Services\Exports\TableExporter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Adds "Export Filtered / Export All" (Excel and PDF) to a list screen that uses HasDataTable.
 * The file holds one row per voucher line (or ledger movement) and follows the screen's filters and search.
 */
trait ExportsRegister
{
    abstract protected function exportReport(): Report;

    /** Model whose viewAny policy guards the export (the same one that guards the list). */
    abstract protected function exportModel(): string;

    /** The screen's filters mapped to the Report's filter keys. @return array<string, mixed> */
    abstract protected function exportFilters(): array;

    /** The screen's filters in words, for the file header and the audit log. @return list<string> */
    protected function exportDescription(): array
    {
        return [];
    }

    public function exportExcel(string $scope = 'filtered'): StreamedResponse
    {
        return $this->downloadRegister('xlsx', $scope);
    }

    public function exportPdf(string $scope = 'filtered'): StreamedResponse
    {
        return $this->downloadRegister('pdf', $scope);
    }

    private function downloadRegister(string $format, string $scope): StreamedResponse
    {
        Gate::authorize('viewAny', $this->exportModel());
        Gate::authorize('export', $this->exportModel());

        $scope = $scope === 'all' ? 'all' : 'filtered';
        $filtered = $scope === 'filtered';
        $parts = $filtered ? $this->exportDescription() : [];
        $search = $filtered ? trim($this->search) : '';
        if ($search !== '') {
            $parts[] = 'Search: "'.$search.'"';
        }

        $file = TableExporter::export(
            $this->exportReport(), Auth::user(), $format,
            $filtered ? $this->exportFilters() : [], $filtered ? $search : null, $scope,
            $parts === [] ? 'none (all records)' : implode('; ', $parts),
        );

        return response()->streamDownload(function () use ($file) {
            readfile($file['path']);
            @unlink($file['path']);
        }, $file['filename'], ['Content-Type' => $file['mime']]);
    }
}
