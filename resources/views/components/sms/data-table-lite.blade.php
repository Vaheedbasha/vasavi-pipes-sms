@props(['title' => null, 'columns'])

{{-- A plain read-only table (voucher lines): same look as the list tables, without search, sorting or paging. --}}
<x-sms.panel :title="$title" flush {{ $attributes }}>
    <div class="sms-scroll overflow-x-auto">
        <table class="w-full min-w-[32rem] text-sm">
            <thead class="border-b border-line bg-surface-2/60 text-xs uppercase tracking-wide text-muted">
                <tr>
                    @foreach ($columns as $col)
                        <th scope="col" @class(['whitespace-nowrap px-3 py-2 font-medium', 'text-right' => ($col['align'] ?? 'left') === 'right', 'text-left' => ($col['align'] ?? 'left') !== 'right'])>{{ $col['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-line text-ink">{{ $slot }}</tbody>
        </table>
    </div>
</x-sms.panel>
