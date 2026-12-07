<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 28px 24px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8px; color: #1f2937; }
    h1 { font-size: 15px; margin: 0 0 2px; color: #2457C5; }
    .meta { color: #6b7280; margin-bottom: 8px; font-size: 8px; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #2457C5; color: #fff; text-align: left; padding: 4px 5px; font-size: 8px; }
    td { padding: 3px 5px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
    tr:nth-child(even) td { background: #f3f6fc; }
    .r { text-align: right; }
    .prepared { background: #eef2ff; border-left: 3px solid #2457C5; padding: 4px 8px; margin: 4px 0 8px; font-size: 9px; }
    .note { margin-top: 8px; color: #b45309; }
</style>
</head>
<body>
<h1>{{ $title }}</h1>
<div class="meta">Vasavi Pipes Private Limited &middot; Prepared by {{ $by ?? '—' }} on {{ $generated }}</div>
<div class="prepared"><strong>Prepared for:</strong> {{ $title }} &mdash; {{ $filters }}</div>
<table>
    <thead>
    <tr>
        @foreach ($columns as $def)
            <th class="{{ in_array($def['type'], ['qty', 'money']) ? 'r' : '' }}">{{ $def['label'] }}</th>
        @endforeach
    </tr>
    </thead>
    <tbody>
    @forelse ($rows as $row)
        <tr>
            @foreach ($columns as $key => $def)
                @php $v = $row[$key] ?? ''; @endphp
                <td class="{{ in_array($def['type'], ['qty', 'money']) ? 'r' : '' }}">
                    @if (in_array($def['type'], ['qty', 'money']) && is_numeric($v))
                        {{ number_format((float) $v, 2) }}
                    @elseif ($def['type'] === 'date' && $v)
                        {{ \Carbon\Carbon::parse($v)->format('d M Y') }}
                    @elseif ($def['type'] === 'datetime' && $v)
                        {{ \Carbon\Carbon::parse($v)->format('d M Y H:i') }}
                    @else
                        {{ $v }}
                    @endif
                </td>
            @endforeach
        </tr>
    @empty
        <tr><td colspan="{{ count($columns) }}">No rows.</td></tr>
    @endforelse
    </tbody>
</table>
@if ($truncated)
    <div class="note">Only the first {{ number_format($max) }} rows are shown in the PDF. Use the Excel export for the full data.</div>
@endif
</body>
</html>
