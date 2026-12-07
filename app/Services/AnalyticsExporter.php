<?php

namespace App\Services;

use App\Models\Uom;
use App\Models\User;
use App\Reports\Analytics\AnalyticsReport;
use App\Services\Analytics\AnalyticsContext;
use App\Services\Analytics\AnalyticsFilters;
use Dompdf\Dompdf;
use Dompdf\Options;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\StatsOverviewWidget;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use ReflectionMethod;

/**
 * Exports an analytics page (KPI cards + charts) as PDF or Excel.
 *
 * The data comes from the SAME chart/stat widget classes the page renders, driven by the same filters and the
 * signed-in user, so an export always agrees with the screen and an Operator export never contains money
 * (value-only widgets refuse to show for them, and quantity widgets are single-UOM).
 */
class AnalyticsExporter
{
    /**
     * @param  class-string  $pageClass
     * @param  array<string, mixed>  $filters  the page filter state
     * @param  array<string, string>  $images  chart heading => PNG data URL captured from the live charts (PDF only)
     * @return array{filename: string, content: string, mime: string}
     */
    public static function export(string $pageClass, User $user, string $format, array $filters, string $scope = 'filtered', array $images = []): array
    {
        return self::render(self::collect($pageClass, $filters), $user, $format, $filters, $scope, $images);
    }

    /**
     * Exports one of the new analytics pages (App\Reports\Analytics). Same files as {@see export()}, built from the report
     * definition the screen itself uses, so the file always matches what the user sees.
     *
     * @param  array<string, mixed>  $filters
     * @param  array<string, string>  $images  chart title => PNG data URL captured from the live charts (PDF only)
     * @return array{filename: string, content: string, mime: string}
     */
    public static function exportReport(AnalyticsReport $report, User $user, string $format, array $filters, string $scope = 'filtered', array $images = []): array
    {
        $data = $report->build($user, $filters);
        // The chart sheets and the PDF read these keys; the report carries extra keys the exports ignore.
        $data['kpis'] = array_map(fn ($k) => ['label' => $k['label'], 'value' => $k['value'], 'note' => $k['note']], $data['kpis']);

        return self::render($data, $user, $format, $filters, $scope, $images);
    }

    /**
     * @param  array{title: string, filters: string, kpis: array<int, array<string, mixed>>, charts: array<int, array<string, mixed>>}  $data
     * @return array{filename: string, content: string, mime: string}
     */
    private static function render(array $data, User $user, string $format, array $filters, string $scope, array $images): array
    {
        abort_unless(in_array($format, ['xlsx', 'pdf'], true), 422);

        $data['by'] = $user->name;
        $slug = str($data['title'])->slug();
        $filename = "{$slug}_".AnalyticsContext::slug($filters).'_'.now()->format('Ymd-His').'.'.$format;

        $content = $format === 'xlsx' ? self::xlsx($data) : self::pdf($data, $scope === 'filtered' ? self::cleanImages($images) : []);

        AuditLogger::record('analytics.exported', null, after: [
            'page' => $data['title'],
            'format' => $format,
            'scope' => $scope,
            'filters' => $data['filters'],
            'charts' => count($data['charts']),
        ], actor: $user);

        return ['filename' => $filename, 'content' => $content, 'mime' => $format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'application/pdf'];
    }

    /**
     * @param  class-string  $pageClass
     * @return array{title: string, filters: string, kpis: array<int, array{label: string, value: string, note: string}>, charts: array<int, array{title: string, description: string, type: string, labels: array<int, string>, datasets: array<int, array{label: string, data: array<int, float|int|null>}>}>}
     */
    public static function collect(string $pageClass, array $filters): array
    {
        $page = app($pageClass);
        $kpis = [];
        $charts = [];

        $parsed = AnalyticsFilters::fromArray($filters);
        foreach ($page->getWidgets() as $class) {
            if (! is_string($class) || ! $class::canView()) {
                continue;
            }
            if (method_exists($class, 'relevantFor') && ! $class::relevantFor($parsed)) {
                continue;
            }
            $widget = app($class);
            $widget->pageFilters = $filters;

            if ($widget instanceof StatsOverviewWidget) {
                foreach (self::call($widget, 'getStats') as $stat) {
                    $kpis[] = [
                        'label' => (string) $stat->getLabel(),
                        'value' => strip_tags((string) $stat->getValue()),
                        'note' => strip_tags((string) $stat->getDescription()),
                    ];
                }
            } elseif ($widget instanceof ChartWidget) {
                $data = self::call($widget, 'getData');
                $labels = array_map('strval', $data['labels'] ?? []);
                $datasets = [];
                foreach ($data['datasets'] ?? [] as $ds) {
                    if (($ds['data'] ?? []) !== []) {
                        $datasets[] = ['label' => (string) ($ds['label'] ?? 'Value'), 'data' => array_values($ds['data'])];
                    }
                }
                if ($labels === [] || $datasets === []) {
                    continue; // empty chart: nothing honest to export
                }
                $desc = $widget->getDescription();
                $charts[] = [
                    'title' => (string) $widget->getHeading(),
                    'description' => $desc ? strip_tags(str_replace('<br>', ' — ', (string) $desc)) : '',
                    'type' => (string) self::call($widget, 'getType'),
                    'labels' => $labels,
                    'datasets' => $datasets,
                ];
            }
        }

        return [
            'title' => (string) $page->getTitle(),
            'filters' => self::describe($filters),
            'kpis' => $kpis,
            'charts' => $charts,
        ];
    }

    private static function call(object $widget, string $method): mixed
    {
        $m = new ReflectionMethod($widget, $method);
        $m->setAccessible(true);

        return $m->invoke($widget);
    }

    /** Human-readable filter line shown on both exports. */
    public static function describe(array $filters): string
    {
        return AnalyticsContext::line($filters);
    }

    /** @return array<string, string> only well-formed PNG data URLs of a sane size */
    private static function cleanImages(array $images): array
    {
        $out = [];
        foreach ($images as $title => $url) {
            if (is_string($url) && preg_match('#^data:image/png;base64,[A-Za-z0-9+/=]+$#', $url) && strlen($url) < 3_000_000) {
                $out[(string) $title] = $url;
            }
        }

        return $out;
    }

    private static function pdf(array $data, array $images): string
    {
        $html = view('reports.analytics-pdf', $data + ['images' => $images, 'generated' => now()->format('d M Y H:i')])->render();

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html);
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();

        return $pdf->output();
    }

    private static function xlsx(array $data): string
    {
        $book = new Spreadsheet;
        $sum = $book->getActiveSheet();
        $sum->setTitle('Summary');
        $sum->setCellValue('A1', $data['title']);
        $sum->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sum->setCellValue('A2', 'Vasavi Pipes Private Limited — prepared by '.($data['by'] ?? '—').' on '.now()->format('d M Y H:i'));
        $sum->setCellValueExplicit('A3', 'Prepared for: '.$data['title'].' — '.$data['filters'], DataType::TYPE_STRING);
        $sum->getStyle('A3')->getFont()->setBold(true);

        $r = 5;
        if ($data['kpis'] !== []) {
            foreach (['Indicator', 'Value', 'Note'] as $i => $h) {
                $sum->setCellValue([$i + 1, $r], $h);
            }
            self::header($sum, "A{$r}:C{$r}");
            foreach ($data['kpis'] as $k) {
                $r++;
                $sum->setCellValueExplicit([1, $r], $k['label'], DataType::TYPE_STRING);
                $sum->setCellValueExplicit([2, $r], $k['value'], DataType::TYPE_STRING);
                $sum->setCellValueExplicit([3, $r], $k['note'], DataType::TYPE_STRING);
            }
            $r += 2;
        }
        $sum->setCellValue([1, $r], 'Charts included');
        $sum->getStyle([1, $r])->getFont()->setBold(true);
        foreach ($data['charts'] as $i => $c) {
            $r++;
            $sum->setCellValueExplicit([1, $r], ($i + 1).'. '.$c['title'], DataType::TYPE_STRING);
        }
        foreach (['A', 'B', 'C'] as $col) {
            $sum->getColumnDimension($col)->setAutoSize(true);
        }

        foreach ($data['charts'] as $i => $c) {
            self::chartSheet($book, $c, $i + 1);
        }

        $path = tempnam(sys_get_temp_dir(), 'ana');
        $writer = new Xlsx($book);
        $writer->setIncludeCharts(true);
        $writer->save($path);
        $content = (string) file_get_contents($path);
        @unlink($path);

        return $content;
    }

    private static function header($ws, string $range): void
    {
        $ws->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2457C5']],
        ]);
    }

    /** One sheet per chart: the data table plus a native (editable) Excel chart drawn from it. */
    private static function chartSheet(Spreadsheet $book, array $c, int $n): void
    {
        $short = preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z0-9]+/', ' ', str_replace(['Department-wise', 'Item-wise', 'Financial Year', 'Consumption'], ['Dept', 'Item', 'FY', 'Cons.'], $c['title'])));
        $name = substr($n.' '.trim($short), 0, 31);
        $ws = $book->createSheet();
        $ws->setTitle(trim($name));
        $q = "'".str_replace("'", "''", $ws->getTitle())."'";

        $ws->setCellValue('A1', $c['title']);
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        if ($c['description'] !== '') {
            $ws->setCellValueExplicit('A2', $c['description'], DataType::TYPE_STRING);
        }

        $headRow = 4;
        $ws->setCellValue([1, $headRow], 'Name');
        foreach ($c['datasets'] as $i => $ds) {
            $ws->setCellValueExplicit([$i + 2, $headRow], $ds['label'], DataType::TYPE_STRING);
        }
        $last = Coordinate::stringFromColumnIndex(count($c['datasets']) + 1);
        self::header($ws, "A{$headRow}:{$last}{$headRow}");

        foreach ($c['labels'] as $row => $label) {
            $ws->setCellValueExplicit([1, $headRow + 1 + $row], $label, DataType::TYPE_STRING);
            foreach ($c['datasets'] as $i => $ds) {
                $v = $ds['data'][$row] ?? null;
                if (is_numeric($v)) {
                    $ws->setCellValue([$i + 2, $headRow + 1 + $row], (float) $v);
                    $ws->getStyle([$i + 2, $headRow + 1 + $row])->getNumberFormat()->setFormatCode('#,##0.00');
                }
            }
        }
        for ($i = 1; $i <= count($c['datasets']) + 1; $i++) {
            $ws->getColumnDimensionByColumn($i)->setAutoSize(true);
        }

        $first = $headRow + 1;
        $end = $headRow + count($c['labels']);
        $cats = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "{$q}!\$A\${$first}:\$A\${$end}", null, count($c['labels']))];
        $labels = $values = [];
        foreach ($c['datasets'] as $i => $ds) {
            $col = Coordinate::stringFromColumnIndex($i + 2);
            $labels[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "{$q}!\${$col}\${$headRow}", null, 1);
            $values[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "{$q}!\${$col}\${$first}:\${$col}\${$end}", null, count($c['labels']));
        }

        $pie = in_array($c['type'], ['pie', 'doughnut'], true);
        $type = match ($c['type']) {
            'line' => DataSeries::TYPE_LINECHART,
            'pie' => DataSeries::TYPE_PIECHART,
            'doughnut' => DataSeries::TYPE_DONUTCHART,
            default => DataSeries::TYPE_BARCHART,
        };
        $series = new DataSeries($type, $pie || $type === DataSeries::TYPE_LINECHART ? null : DataSeries::GROUPING_CLUSTERED, range(0, count($values) - 1), $labels, $cats, $values);
        if ($type === DataSeries::TYPE_BARCHART) {
            $series->setPlotDirection(DataSeries::DIRECTION_COL);
        }

        $chart = new Chart('chart'.$n, new Title($c['title']), new Legend(Legend::POSITION_BOTTOM, null, false), new PlotArea(null, [$series]));
        $chart->setTopLeftPosition('F4');
        $chart->setBottomRightPosition('Q26');
        $ws->addChart($chart);
    }
}
