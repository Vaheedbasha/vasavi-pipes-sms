<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\Machine;
use App\Models\Supplier;
use App\Models\User;
use App\Reports\Report;
use Dompdf\Dompdf;
use Dompdf\Options;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Excel / PDF export of any report. Rows come from Report::cursor(), which only selects the columns the
 * user may see — an Operator export therefore never contains monetary data.
 */
class ReportExporter
{
    /** PDFs are rendered in memory, so they are capped; Excel has no practical cap. */
    public const PDF_MAX_ROWS = 500;

    /**
     * @param  array<string, mixed>  $filters
     * @return array{filename: string, content: string, mime: string}
     */
    public static function export(Report $report, User $user, string $format, array $filters = [], ?string $search = null, string $scope = 'filtered'): array
    {
        if (! in_array($format, ['xlsx', 'pdf'], true)) {
            throw new InvalidArgumentException('Unknown export format.');
        }

        $columns = $report->columns($user);
        $rows = $report->cursor($user, $filters, $search);

        $filename = $report->key().self::contextSlug($filters, $search).'_'.now()->format('Ymd-His').'.'.$format;
        $result = $format === 'xlsx'
            ? ['content' => self::xlsx($report, $columns, $rows, $filters, $search, $user->name), 'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
            : ['content' => self::pdf($report, $columns, $rows, $filters, $search, $user->name), 'mime' => 'application/pdf'];

        AuditLogger::record('report.exported', null, after: [
            'report' => $report->key(),
            'format' => $format,
            'scope' => $scope,
            'filters' => array_filter($filters, fn ($v) => $v !== null && $v !== '' && $v !== false),
            'search' => $search,
        ], actor: $user);

        return ['filename' => $filename] + $result;
    }

    /** @param  iterable<array<string, mixed>>  $rows */
    private static function xlsx(Report $report, array $columns, iterable $rows, array $filters, ?string $search, string $by = '—'): string
    {
        $sheet = new Spreadsheet;
        $ws = $sheet->getActiveSheet();
        // Excel forbids \ / ? * [ ] : and quotes in sheet names.
        $ws->setTitle(trim(mb_substr(preg_replace('#[\\\\/?*\[\]:\'"]+#', ' ', $report->title()), 0, 31)));

        $ws->setCellValue('A1', $report->title());
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $ws->setCellValue('A2', 'Vasavi Pipes Private Limited — prepared by '.$by.' on '.now()->format('d M Y H:i'));
        $ws->setCellValueExplicit('A3', 'Prepared for: '.$report->title().' — '.self::describeFilters($filters, $search), DataType::TYPE_STRING);
        $ws->getStyle('A3')->getFont()->setBold(true);

        $col = 1;
        foreach ($columns as $def) {
            $ws->setCellValue([$col, 5], $def['label']);
            $col++;
        }
        $last = Coordinate::stringFromColumnIndex(max(1, count($columns)));
        $ws->getStyle("A5:{$last}5")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2457C5']],
        ]);

        $r = 6;
        foreach ($rows as $row) {
            $c = 1;
            foreach ($columns as $key => $def) {
                $value = $row[$key] ?? null;
                if (in_array($def['type'], ['qty', 'money'], true) && is_numeric($value)) {
                    $ws->setCellValue([$c, $r], (float) $value);
                    $ws->getStyle([$c, $r])->getNumberFormat()->setFormatCode('#,##0.00');
                    $ws->getStyle([$c, $r])->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                } else {
                    // Always written as an explicit string so "=cmd" style content can never become a formula.
                    $ws->setCellValueExplicit([$c, $r], (string) ($value ?? ''), DataType::TYPE_STRING);
                }
                $c++;
            }
            $r++;
        }

        for ($i = 1; $i <= count($columns); $i++) {
            $ws->getColumnDimensionByColumn($i)->setAutoSize(true);
        }
        $ws->freezePane('A6');

        $path = tempnam(sys_get_temp_dir(), 'rpt');
        (new Xlsx($sheet))->save($path);
        $content = (string) file_get_contents($path);
        @unlink($path);

        return $content;
    }

    /** @param  iterable<array<string, mixed>>  $rows */
    private static function pdf(Report $report, array $columns, iterable $rows, array $filters, ?string $search, string $by = '—'): string
    {
        $body = [];
        $truncated = false;
        foreach ($rows as $row) {
            if (count($body) >= self::PDF_MAX_ROWS) {
                $truncated = true;
                break;
            }
            $body[] = $row;
        }

        $html = view('reports.pdf', [
            'title' => $report->title(),
            'columns' => $columns,
            'rows' => $body,
            'filters' => self::describeFilters($filters, $search),
            'generated' => now()->format('d M Y H:i'),
            'by' => $by,
            'truncated' => $truncated,
            'max' => self::PDF_MAX_ROWS,
        ])->render();

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', count($columns) > 6 ? 'landscape' : 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * Filters in plain words (names, not ids): "Period: 2026-04-01 to 2026-12-06 · Item: ITM-0007 – Ball Bearing 6205".
     *
     * @param  array<string, mixed>  $filters
     * @return array<int, array{label: string, value: string}>
     */
    public static function filterParts(array $filters, ?string $search): array
    {
        $parts = [];
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        if ($from || $to) {
            $parts[] = ['label' => 'Period', 'value' => ($from ?: 'start').' to '.($to ?: 'today')];
        }
        $name = fn (string $model, $id) => $id ? optional($model::find($id))->name : null;
        $lookups = [
            'category_id' => ['Category', fn ($v) => $name(Category::class, $v)],
            'department_id' => ['Department', fn ($v) => $name(Department::class, $v)],
            'machine_id' => ['Machine', fn ($v) => $name(Machine::class, $v)],
            'supplier_id' => ['Supplier', fn ($v) => $name(Supplier::class, $v)],
            'item_id' => ['Item', function ($v) {
                $i = $v ? Item::find($v) : null;

                return $i ? "{$i->code} – {$i->name}" : null;
            }],
        ];
        foreach ($filters as $key => $value) {
            if ($value === null || $value === '' || $value === false || in_array($key, ['from', 'to'], true)) {
                continue;
            }
            if (isset($lookups[$key])) {
                [$label, $resolve] = $lookups[$key];
                $parts[] = ['label' => $label, 'value' => (string) ($resolve($value) ?? $value)];
            } else {
                $parts[] = ['label' => ucfirst(str_replace('_', ' ', (string) $key)), 'value' => is_bool($value) ? 'yes' : ucfirst(str_replace('_', ' ', (string) $value))];
            }
        }
        if ($search !== null && trim($search) !== '') {
            $parts[] = ['label' => 'Search', 'value' => trim($search)];
        }

        return $parts;
    }

    /** @param  array<string, mixed>  $filters */
    public static function describeFilters(array $filters, ?string $search): string
    {
        $parts = self::filterParts($filters, $search);

        return $parts === [] ? 'No filters — all records' : implode(' · ', array_map(fn ($p) => "{$p['label']}: {$p['value']}", $parts));
    }

    /** Short filename fragment such as "_itm-0007_2026-04-01-to-2026-12-06" (empty when unfiltered). @param  array<string, mixed>  $filters */
    private static function contextSlug(array $filters, ?string $search): string
    {
        $bits = [];
        foreach (self::filterParts($filters, $search) as $p) {
            $value = $p['label'] === 'Item' ? explode(' – ', $p['value'])[0] : $p['value'];
            $bits[] = str($value)->slug()->toString();
        }
        $slug = substr(implode('_', array_filter($bits)), 0, 70);

        return $slug === '' ? '' : '_'.$slug;
    }
}
