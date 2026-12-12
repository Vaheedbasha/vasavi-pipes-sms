@props(['title' => null, 'columns'])

{{-- A plain read-only table (voucher lines): same look as the list tables, without search, sorting or paging. --}}
@php $stackClass = 'sms-stack-'.substr(md5(json_encode($columns)), 0, 8); @endphp
<x-sms.panel :title="$title" flush {{ $attributes }}>
    <div class="sms-scroll overflow-x-auto">
        <style>
            @media (max-width: 639px) {
                @foreach (array_values($columns) as $n => $col)
                    .{{ $stackClass }} tbody td:nth-child({{ $n + 1 }})::before { content: {!! json_encode((string) $col['label'], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) !!}; }
                @endforeach
            }
        </style>
        <table class="w-full min-w-[32rem] text-sm sms-stack {{ $stackClass }}">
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
