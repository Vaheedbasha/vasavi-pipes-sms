<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 28px 26px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1f2937; }
    h1 { font-size: 17px; margin: 0 0 2px; color: #2457C5; }
    h2 { font-size: 12px; margin: 0 0 2px; color: #1e293b; }
    .meta { color: #6b7280; margin-bottom: 10px; }
    .kpis { width: 100%; border-collapse: separate; border-spacing: 6px; margin: 0 -6px 6px; }
    .kpi { border: 1px solid #dbe3f3; background: #f3f6fc; padding: 6px 8px; width: 25%; }
    .kpi .l { color: #6b7280; font-size: 8px; }
    .kpi .v { font-size: 13px; font-weight: bold; color: #2457C5; }
    .kpi .n { font-size: 7px; color: #6b7280; }
    .chart { page-break-inside: avoid; margin-top: 12px; }
    .chart .d { color: #6b7280; margin-bottom: 4px; }
    img { margin: 4px 0; }
    table.data { width: 100%; border-collapse: collapse; margin-top: 4px; }
    table.data th { background: #2457C5; color: #fff; text-align: left; padding: 3px 5px; font-size: 8px; }
    table.data td { padding: 2px 5px; border-bottom: 1px solid #e5e7eb; }
    table.data th.r, table.data td.r { text-align: right; }
    .prepared { background: #eef2ff; border-left: 3px solid #2457C5; padding: 4px 8px; margin: 4px 0 8px; font-size: 9px; }
    .foot { margin-top: 10px; color: #9ca3af; font-size: 7px; }
</style>
</head>
<body>
<h1>{{ $title }}</h1>
<div class="meta">Vasavi Pipes Private Limited &middot; Prepared by {{ $by ?? '—' }} on {{ $generated }}</div>
<div class="prepared"><strong>Prepared for:</strong> {{ $title }} &mdash; {{ $filters }}</div>

@if (count($kpis))
    <table class="kpis"><tr>
        @foreach ($kpis as $i => $k)
            <td class="kpi"><div class="l">{{ $k['label'] }}</div><div class="v">{{ $k['value'] }}</div><div class="n">{{ $k['note'] }}</div></td>
            @if (($i + 1) % 4 === 0 && ! $loop->last) </tr><tr> @endif
        @endforeach
    </tr></table>
@endif

@forelse ($charts as $c)
    <div class="chart">
        <h2>{{ $c['title'] }}</h2>
        @if ($c['description'])<div class="d">{{ $c['description'] }}</div>@endif
        @if (! empty($c['scope']))<div class="d"><strong>For:</strong> {{ $c['scope'] }} &middot; all {{ count($c['labels']) }} shown</div>@endif
        @php
            // The picture keeps its proportions and fits the page; a very long list is left to the table below, which holds every row.
            $png = $images[$c['title']] ?? null;
            $size = $png ? @unpack('N2', substr((string) base64_decode(substr($png, 22, 64)), 16, 8)) : null;
            $w = 540;
            $h = $size && ! empty($size[1]) ? (int) round($w * $size[2] / $size[1]) : 0;
            if ($h > 400) {
                $w = (int) round($w * 400 / $h);
                $h = 400;
            }
        @endphp
        @if ($png && count($c['labels']) <= 45 && $h > 0)
            <img src="{{ $png }}" alt="{{ $c['title'] }}" style="width: {{ $w }}pt; height: {{ $h }}pt;">
        @elseif ($png)
            <div class="d">The chart has {{ count($c['labels']) }} rows: see the table below for every one.</div>
        @endif
        <table class="data">
            <thead><tr><th>Name</th>@foreach ($c['datasets'] as $ds)<th class="r">{{ $ds['label'] }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach ($c['labels'] as $row => $label)
                <tr><td>{{ $label }}</td>@foreach ($c['datasets'] as $ds)<td class="r">{{ is_numeric($ds['data'][$row] ?? null) ? number_format((float) $ds['data'][$row], 2) : '' }}</td>@endforeach</tr>
            @endforeach
            </tbody>
        </table>
    </div>
@empty
    <p>No data for the selected filters.</p>
@endforelse

@if (empty($images))
    <div class="foot">Chart pictures are included in filtered-view exports; this file contains the data tables only.</div>
@endif
</body>
</html>
