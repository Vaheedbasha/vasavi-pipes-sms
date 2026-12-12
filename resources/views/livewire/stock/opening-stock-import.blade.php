<div>
    <x-sms.page-header title="Import opening stock" :back="route('sms.stock.opening')" back-label="Opening Stock" description="Fill one row per item (Item Code, Quantity, Total Value). Valid rows become a draft; stock changes only when you post the draft.">
        <x-slot:actions>
            <x-button text="Download template" icon="arrow-down-tray" color="secondary" outline wire:click="downloadTemplate" />
        </x-slot:actions>
    </x-sms.page-header>

    <x-sms.panel title="1. Upload" class="mb-5">
        <form wire:submit="validateFile" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="import-file" class="mb-1 block text-sm font-medium text-ink">CSV or Excel file *</label>
                    <input id="import-file" type="file" wire:model="file" accept=".csv,.xlsx"
                           class="block w-full rounded-md border border-line bg-canvas text-sm text-ink file:mr-3 file:border-0 file:bg-surface-2 file:px-3 file:py-2 file:text-sm file:font-medium">
                    <div wire:loading wire:target="file" class="mt-1 text-xs text-muted">Uploading…</div>
                    @error('file') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
                    <p class="mt-1 text-xs text-muted">.csv or .xlsx, up to 2 MB, at most 1,000 rows.</p>
                </div>
                <x-input wire:model="transaction_date" type="date" label="Date *" hint="May be backdated." />
                <div class="sm:col-span-2"><x-textarea wire:model="notes" label="Notes" rows="2" /></div>
            </div>
            <x-button text="Validate file" type="submit" icon="check" loading="validateFile" />
        </form>
    </x-sms.panel>

    @if ($preview !== null)
        @php($valid = $preview['valid'])
        @php($errors = $preview['errors'])

        <x-sms.panel title="2. Preview" :description="count($valid).' valid row(s), '.count($errors).' rejected. Only valid rows will be imported.'" flush>
            @if (count($errors))
                <div class="sms-scroll overflow-x-auto border-b border-line">
                    <h3 class="px-4 pt-3 text-sm font-semibold text-danger">Rejected rows</h3>
                    <table class="mt-2 w-full min-w-[32rem] text-sm">
                        <thead class="text-xs uppercase tracking-wide text-muted"><tr>
                            <th class="px-3 py-2 text-left font-medium">Row</th><th class="px-3 py-2 text-left font-medium">Item code</th>
                            <th class="px-3 py-2 text-right font-medium">Quantity</th><th class="px-3 py-2 text-right font-medium">Total value</th><th class="px-3 py-2 text-left font-medium">Reason</th>
                        </tr></thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($errors as $error)
                                <tr>
                                    <td class="px-3 py-2">{{ $error['row'] }}</td>
                                    <td class="px-3 py-2">{{ $error['item_code'] ?: '—' }}</td>
                                    <td class="px-3 py-2 text-right">{{ $error['quantity'] ?: '—' }}</td>
                                    <td class="px-3 py-2 text-right">{{ $error['total_value'] ?: '—' }}</td>
                                    <td class="px-3 py-2 text-danger">{{ implode(' ', $error['messages']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if (count($valid))
                <div class="sms-scroll overflow-x-auto">
                    <h3 class="px-4 pt-3 text-sm font-semibold text-success">Rows to import</h3>
                    <table class="mt-2 w-full min-w-[32rem] text-sm">
                        <thead class="text-xs uppercase tracking-wide text-muted"><tr>
                            <th class="px-3 py-2 text-left font-medium">Row</th><th class="px-3 py-2 text-left font-medium">Item</th>
                            <th class="px-3 py-2 text-right font-medium">Quantity</th><th class="px-3 py-2 text-left font-medium">Unit</th><th class="px-3 py-2 text-right font-medium">Total value</th>
                        </tr></thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($valid as $row)
                                <tr>
                                    <td class="px-3 py-2">{{ $row['row'] }}</td>
                                    <td class="px-3 py-2">{{ $row['item_code'] }} – {{ $row['item_name'] }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums">{{ $row['quantity'] }}</td>
                                    <td class="px-3 py-2">{{ $row['uom'] }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums">{{ $row['total_value'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-line p-4">
                    <x-button :text="'Create draft from '.count($valid).' valid row(s)'" color="green" icon="check" wire:click="createDraft" loading="createDraft" />
                </div>
            @else
                <p class="p-4 text-sm text-muted">No valid rows to import. Fix the file and upload it again.</p>
            @endif
        </x-sms.panel>
    @endif
</div>
