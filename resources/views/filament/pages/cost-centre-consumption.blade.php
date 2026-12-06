@php
    $rows = $this->getRows();
    $totals = \App\Services\ConsumptionReport::totals($rows);
    $group = $this->filters['group_by'] ?? 'department_machine';
    $money = fn ($v) => '₹ ' . number_format((float) $v, 2);
@endphp

<x-filament-panels::page>
    <x-filament::section>
        {{ $this->filtersForm }}
    </x-filament::section>

    <div class="grid gap-4 sm:grid-cols-3">
        <x-filament::section>
            <div class="text-sm text-gray-500 dark:text-gray-400">Issued to departments (Outward)</div>
            <div class="mt-1 text-2xl font-semibold">{{ $money($totals['outward_value']) }}</div>
        </x-filament::section>
        <x-filament::section>
            <div class="text-sm text-gray-500 dark:text-gray-400">Less: accepted Department Returns</div>
            <div class="mt-1 text-2xl font-semibold">{{ $money($totals['return_value']) }}</div>
        </x-filament::section>
        <x-filament::section>
            <div class="text-sm text-gray-500 dark:text-gray-400">Net consumption</div>
            <div class="mt-1 text-2xl font-semibold text-primary-600 dark:text-primary-400">{{ $money($totals['net_value']) }}</div>
        </x-filament::section>
    </div>

    <x-filament::section>
        <div class="overflow-x-auto">
            <table class="w-full text-start text-sm">
                <thead>
                    <tr class="border-b border-gray-200 text-xs uppercase tracking-wide text-gray-500 dark:border-white/10 dark:text-gray-400">
                        @if (in_array($group, ['department_machine', 'department']))
                            <th class="px-3 py-2 text-start">Department</th>
                        @endif
                        @if (in_array($group, ['department_machine', 'machine']))
                            <th class="px-3 py-2 text-start">Machine</th>
                        @endif
                        @if ($group === 'item') <th class="px-3 py-2 text-start">Item</th> @endif
                        @if ($group === 'category') <th class="px-3 py-2 text-start">Category</th> @endif
                        @if ($group === 'month') <th class="px-3 py-2 text-start">Month</th> @endif
                        <th class="px-3 py-2 text-end">Qty issued</th>
                        <th class="px-3 py-2 text-end">Outward value</th>
                        <th class="px-3 py-2 text-end">Returns</th>
                        <th class="px-3 py-2 text-end">Net consumption</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr class="border-b border-gray-100 dark:border-white/5">
                            @if (in_array($group, ['department_machine', 'department']))
                                <td class="px-3 py-2">{{ $row['department'] }}</td>
                            @endif
                            @if (in_array($group, ['department_machine', 'machine']))
                                <td class="px-3 py-2">{{ $row['machine'] }}</td>
                            @endif
                            @if ($group === 'item') <td class="px-3 py-2">{{ $row['item'] }}</td> @endif
                            @if ($group === 'category') <td class="px-3 py-2">{{ $row['category'] }}</td> @endif
                            @if ($group === 'month') <td class="px-3 py-2">{{ \Carbon\Carbon::createFromFormat('Y-m', $row['month'])->format('M Y') }}</td> @endif
                            <td class="px-3 py-2 text-end tabular-nums">{{ number_format((float) $row['outward_qty'], 2) }}</td>
                            <td class="px-3 py-2 text-end tabular-nums">{{ $money($row['outward_value']) }}</td>
                            <td class="px-3 py-2 text-end tabular-nums">{{ $money($row['return_value']) }}</td>
                            <td class="px-3 py-2 text-end font-medium tabular-nums">{{ $money($row['net_value']) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-3 py-10 text-center text-gray-500 dark:text-gray-400">
                                No consumption in the selected period and filters.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
            Net consumption = Outward value − accepted Department Return value (at the original Outward cost). Opening Stock,
            Inward, Supplier Returns and stock adjustments are not consumption. Outward lines without a machine appear as “Machine Not Specified”.
        </p>
    </x-filament::section>
</x-filament-panels::page>
