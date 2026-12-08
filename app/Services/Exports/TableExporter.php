<?php

namespace App\Services\Exports;

use App\Models\User;
use App\Reports\Report;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Exports a register (a Report definition) as Excel or PDF for the signed-in user.
 *
 * The rows come from the same Report query the user's role is allowed to see: money columns are flagged `admin` and are
 * never selected for a Stores Operator, so an Operator file cannot contain a rate or value. Every export is audited.
 */
class TableExporter
{
    /** The PDF is for reading and printing; the Excel file carries the complete data. */
    public const PDF_MAX_ROWS = 300;

    /** Columns left out of the PDF (they stay in Excel) so a printed page is not a wall of small text. */
    private const PDF_SKIP = ['entered_at', 'posted_at', 'reversal_reason', 'category', 'invoice_date', 'notes', 'reason', 'entered_by'];

    /**
     * @param  array<string, mixed>  $filters  Report filter keys (not the page's filter keys)
     * @param  string  $describe  the filters in words, written into the file and the audit log
     * @return array{filename: string, path: string, mime: string, delete: bool}
     */
    public static function export(Report $report, User $user, string $format, array $filters, ?string $search, string $scope, string $describe): array
    {
        abort_unless(in_array($format, ['xlsx', 'pdf'], true), 422);

        $columns = $report->columns($user);
        $rows = $report->cursor($user, $filters, $search);
        $stamp = now()->format('Ymd-His');
        $filename = str($report->title())->slug()."_{$scope}_{$stamp}.{$format}";
        $count = 0;

        if ($format === 'xlsx') {
            $path = self::xlsx($report, $user, $columns, $rows, $describe, $count);
        } else {
            $path = self::pdf($report, $user, $columns, $rows, $describe, $count);
        }

        AuditLogger::record('register.exported', null, after: [
            'register' => $report->title(),
            'format' => $format,
            'scope' => $scope,
            'filters' => $describe,
            'rows' => $count,
        ], actor: $user);

        return [
            'filename' => $filename,
            'path' => $path,
            'mime' => $format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'application/pdf',
        ];
    }

    private static function xlsx(Report $report, User $user, array $columns, iterable $rows, string $describe, int &$count): string
    {
        $keys = array_keys($columns);
        $widths = array_map(fn ($c) => match ($c['type']) {
            'date' => 13.0, 'datetime' => 18.0, 'qty' => 12.0, 'money' => 14.0,
            default => max(12.0, min(38.0, mb_strlen($c['label']) + 6.0)),
        }, array_values($columns));
        // Wide text columns get more room.
        foreach ($keys as $i => $k) {
            if (in_array($k, ['item', 'supplier', 'department', 'machine', 'reversal_reason', 'notes', 'reason'], true)) {
                $widths[$i] = 30.0;
            }
        }

        $w = new XlsxStreamWriter($report->title(), $widths);
        $w->begin(4); // title, prepared-by, filters, header
        $w->row([[$report->title(), XlsxStreamWriter::S_TITLE]]);
        $w->row([['Vasavi Pipes Private Limited — prepared by '.$user->name.' on '.now()->format('d M Y H:i'), XlsxStreamWriter::S_NOTE]]);
        $w->row([['Filters: '.$describe, XlsxStreamWriter::S_NOTE]]);
        $w->row(array_map(fn ($c) => [$c['label'], XlsxStreamWriter::S_HEADER], array_values($columns)));
        $w->markHeader();

        foreach ($rows as $row) {
            $count++;
            $cells = [];
            foreach ($columns as $key => $def) {
                $cells[] = self::cell($row[$key] ?? null, $def['type']);
            }
            $w->row($cells);
        }

        return $w->finish();
    }

    /** @return array{0: mixed, 1: int} */
    private static function cell(mixed $v, string $type): array
    {
        if ($v === null || $v === '') {
            return ['', 0];
        }

        return match ($type) {
            'qty' => [(float) $v, XlsxStreamWriter::S_QTY],
            'money' => [(float) $v, XlsxStreamWriter::S_MONEY],
            'date' => [self::serial($v, false), XlsxStreamWriter::S_DATE],
            'datetime' => [self::serial($v, true), XlsxStreamWriter::S_DATETIME],
            default => [(string) $v, 0],
        };
    }

    /** Excel stores a date as days since 1899-12-30. */
    private static function serial(string $value, bool $withTime): float
    {
        $d = CarbonImmutable::parse($value);
        $days = intdiv($d->setTime(0, 0)->getTimestamp() + $d->getOffset(), 86400) + 25569;

        return $withTime ? $days + ($d->hour * 3600 + $d->minute * 60 + $d->second) / 86400 : (float) $days;
    }

    private static function pdf(Report $report, User $user, array $columns, iterable $rows, string $describe, int &$count): string
    {
        $columns = array_diff_key($columns, array_flip(self::PDF_SKIP));
        $kept = [];
        $truncated = false;
        foreach ($rows as $row) {
            $count++;
            if (count($kept) < self::PDF_MAX_ROWS) {
                $kept[] = $row;
            } else {
                $truncated = true;
            }
        }

        $html = view('reports.pdf', [
            'title' => $report->title(),
            'by' => $user->name,
            'generated' => now()->format('d M Y H:i'),
            'filters' => $describe,
            'columns' => $columns,
            'rows' => $kept,
            'truncated' => $truncated,
            'max' => self::PDF_MAX_ROWS,
        ])->render();

        // Dompdf lays out the whole table in memory; allow it more room than a normal request needs.
        @ini_set('memory_limit', '384M');
        @set_time_limit(120);

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html);
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();

        $path = tempnam(sys_get_temp_dir(), 'smsp');
        file_put_contents($path, $pdf->output());

        return $path;
    }
}
