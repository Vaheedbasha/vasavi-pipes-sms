<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">1. Upload</x-slot>
        <x-slot name="description">
            Download the template, fill one row per item (Item Code, Quantity, Total Value), then upload it.
            Valid rows become a draft voucher; stock changes only when you post the draft.
        </x-slot>

        <form wire:submit="validateFile" class="space-y-4">
            {{ $this->form }}

            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="validateFile">
                Validate file
            </x-filament::button>
        </form>
    </x-filament::section>

    @if ($preview !== null)
        @php($valid = $preview['valid'])
        @php($errors = $preview['errors'])

        <x-filament::section>
            <x-slot name="heading">2. Preview</x-slot>
            <x-slot name="description">
                {{ count($valid) }} valid row(s), {{ count($errors) }} rejected.
                Only valid rows will be imported.
            </x-slot>

            @if (count($errors))
                <div class="mb-6 overflow-x-auto">
                    <h4 class="mb-2 text-sm font-semibold text-danger-600 dark:text-danger-400">Rejected rows</h4>
                    <table class="w-full text-start text-sm">
                        <thead>
                            <tr class="text-xs uppercase text-gray-500">
                                <th class="px-2 py-1 text-start">Row</th>
                                <th class="px-2 py-1 text-start">Item Code</th>
                                <th class="px-2 py-1 text-end">Quantity</th>
                                <th class="px-2 py-1 text-end">Total Value</th>
                                <th class="px-2 py-1 text-start">Reason</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($errors as $error)
                                <tr class="border-t border-gray-200 dark:border-white/10">
                                    <td class="px-2 py-1">{{ $error['row'] }}</td>
                                    <td class="px-2 py-1">{{ $error['item_code'] ?: '—' }}</td>
                                    <td class="px-2 py-1 text-end">{{ $error['quantity'] ?: '—' }}</td>
                                    <td class="px-2 py-1 text-end">{{ $error['total_value'] ?: '—' }}</td>
                                    <td class="px-2 py-1 text-danger-600 dark:text-danger-400">{{ implode(' ', $error['messages']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if (count($valid))
                <div class="overflow-x-auto">
                    <h4 class="mb-2 text-sm font-semibold text-success-600 dark:text-success-400">Rows to import</h4>
                    <table class="w-full text-start text-sm">
                        <thead>
                            <tr class="text-xs uppercase text-gray-500">
                                <th class="px-2 py-1 text-start">Row</th>
                                <th class="px-2 py-1 text-start">Item</th>
                                <th class="px-2 py-1 text-end">Quantity</th>
                                <th class="px-2 py-1 text-start">UOM</th>
                                <th class="px-2 py-1 text-end">Total Value</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($valid as $row)
                                <tr class="border-t border-gray-200 dark:border-white/10">
                                    <td class="px-2 py-1">{{ $row['row'] }}</td>
                                    <td class="px-2 py-1">{{ $row['item_code'] }} – {{ $row['item_name'] }}</td>
                                    <td class="px-2 py-1 text-end">{{ $row['quantity'] }}</td>
                                    <td class="px-2 py-1">{{ $row['uom'] }}</td>
                                    <td class="px-2 py-1 text-end">{{ $row['total_value'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-4">
                    <x-filament::button color="success" wire:click="createDraft" wire:loading.attr="disabled" wire:target="createDraft">
                        Create draft from {{ count($valid) }} valid row(s)
                    </x-filament::button>
                </div>
            @else
                <p class="text-sm text-gray-500">No valid rows to import. Fix the file and upload it again.</p>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
