<?php

namespace App\Services;

use App\Exceptions\StockException;
use App\Models\Item;
use App\Models\OpeningStock;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

/**
 * Bulk Opening Stock import (CSV / XLSX): template -> parse -> row-level validation -> draft voucher.
 * Only valid rows go into the draft; every rejected row is reported with its reason. Nothing posts
 * stock: the result is an ordinary draft that must still be reviewed and posted.
 */
class OpeningStockImporter
{
    public const MAX_ROWS = 1000;

    private const HEADERS = ['item_code', 'quantity', 'total_value'];

    private const NUMBER = '/^\d{1,13}(\.\d{1,2})?$/';

    /**
     * Read the file into raw rows. No formulas are evaluated; cell values are read as data only.
     *
     * @return array<int, array{row: int, item_code: string, quantity: string, total_value: string}>
     */
    public static function parse(string $path, string $extension): array
    {
        $extension = strtolower($extension);

        if (! in_array($extension, ['csv', 'xlsx'], true)) {
            throw new StockException('Only .csv and .xlsx files are supported.');
        }

        try {
            $reader = IOFactory::createReader($extension === 'csv' ? 'Csv' : 'Xlsx');
            $reader->setReadDataOnly(true);
            $sheet = $reader->load($path)->getSheet(0);
            $matrix = $sheet->toArray(null, false, false, false); // calculateFormulas = false
        } catch (Throwable) {
            throw new StockException('The file could not be read. Use the downloadable template.');
        }

        $headers = array_map(fn ($h) => self::normaliseHeader($h), $matrix[0] ?? []);

        if (array_slice($headers, 0, 3) !== self::HEADERS) {
            throw new StockException('Header row must be: Item Code, Quantity, Total Value (use the downloadable template).');
        }

        $rows = [];
        foreach (array_slice($matrix, 1, null, true) as $index => $cells) {
            $values = array_map(fn ($v) => self::cell($v), array_slice(array_pad($cells, 3, null), 0, 3));

            if (implode('', $values) === '') {
                continue; // skip fully blank rows
            }

            $rows[] = ['row' => $index + 1, 'item_code' => $values[0], 'quantity' => $values[1], 'total_value' => $values[2]];

            if (count($rows) > self::MAX_ROWS) {
                throw new StockException('A file may contain at most '.self::MAX_ROWS.' rows. Split it into several files.');
            }
        }

        if ($rows === []) {
            throw new StockException('The file has no data rows.');
        }

        return $rows;
    }

    /**
     * @param  array<int, array{row: int, item_code: string, quantity: string, total_value: string}>  $rows
     * @return array{valid: array<int, array<string, mixed>>, errors: array<int, array<string, mixed>>}
     */
    public static function validate(array $rows): array
    {
        $codes = collect($rows)->pluck('item_code')->map(fn ($c) => strtoupper($c))->filter()->unique()->all();
        $items = Item::selectable()->with('uom')->whereIn('code', $codes)->get()->keyBy('code');
        $allKnown = Item::whereIn('code', $codes)->pluck('code')->flip();

        $valid = [];
        $errors = [];
        $seen = [];

        foreach ($rows as $row) {
            $messages = [];
            $code = strtoupper($row['item_code']);
            $item = $items->get($code);

            if ($code === '') {
                $messages[] = 'Item Code is missing.';
            } elseif (! $item) {
                $messages[] = $allKnown->has($code) ? 'Item is not approved and active.' : 'Item Code not found.';
            } elseif (OpeningStockService::hasActiveMovements($item)) {
                $messages[] = 'Item already has stock; Opening Stock can only be entered once.';
            }

            if ($code !== '' && isset($seen[$code])) {
                $messages[] = "Duplicate of row {$seen[$code]}.";
            }

            foreach (['quantity' => true, 'total_value' => false] as $field => $mustBePositive) {
                $value = $row[$field];
                $label = $field === 'quantity' ? 'Quantity' : 'Total Value';

                if (str_starts_with($value, '=')) {
                    $messages[] = "{$label} must be a plain number, not a formula.";
                } elseif (! preg_match(self::NUMBER, $value)) {
                    $messages[] = "{$label} must be a number with at most 2 decimals.";
                } elseif ($mustBePositive && bccomp($value, '0', 2) <= 0) {
                    $messages[] = 'Quantity must be greater than zero.';
                }
            }

            if ($messages === []) {
                $seen[$code] = $row['row'];
                $valid[] = $row + ['item_id' => $item->id, 'item_name' => $item->name, 'uom' => $item->uom->name];
            } else {
                $errors[] = $row + ['messages' => $messages];
            }
        }

        return ['valid' => $valid, 'errors' => $errors];
    }

    /** Create ONE draft voucher from the valid rows. Does not post and does not touch stock. */
    public static function createDraft(array $validRows, string $transactionDate, ?string $notes, User $actor, int $rejected = 0): OpeningStock
    {
        Gate::forUser($actor)->authorize('create', OpeningStock::class);

        if ($validRows === []) {
            throw new StockException('There are no valid rows to import.');
        }

        return DB::transaction(function () use ($validRows, $transactionDate, $notes, $actor, $rejected) {
            $voucher = OpeningStock::create(['transaction_date' => $transactionDate, 'notes' => $notes]);

            foreach ($validRows as $row) {
                $voucher->lines()->create([
                    'item_id' => $row['item_id'],
                    'quantity' => $row['quantity'],
                    'total_value' => $row['total_value'],
                ]);
            }

            AuditLogger::record('openingstock.imported', $voucher, after: ['rows_imported' => count($validRows), 'rows_rejected' => $rejected], actor: $actor);

            return $voucher;
        });
    }

    /** Downloadable template: headers only on sheet 1, plus an Items reference and instructions. */
    public static function template(): Spreadsheet
    {
        $book = new Spreadsheet;

        $data = $book->getActiveSheet()->setTitle('Opening Stock');
        $data->fromArray([['Item Code', 'Quantity', 'Total Value']], null, 'A1');
        $data->getStyle('A1:C1')->getFont()->setBold(true);
        foreach (['A' => 16, 'B' => 14, 'C' => 16] as $col => $width) {
            $data->getColumnDimension($col)->setWidth($width);
        }

        $items = $book->createSheet()->setTitle('Items');
        $items->fromArray([['Item Code', 'Item Name', 'Category', 'UOM']], null, 'A1');
        $items->getStyle('A1:D1')->getFont()->setBold(true);
        $row = 2;
        Item::selectable()->with(['category', 'uom'])->orderBy('code')->get()
            ->filter(fn (Item $i) => ! OpeningStockService::hasActiveMovements($i))
            ->each(function (Item $i) use ($items, &$row) {
                $items->fromArray([array_map(self::safe(...), [$i->code, $i->name, $i->category->name, $i->uom->name])], null, 'A'.$row++);
            });
        foreach (['A' => 14, 'B' => 36, 'C' => 20, 'D' => 10] as $col => $width) {
            $items->getColumnDimension($col)->setWidth($width);
        }

        $help = $book->createSheet()->setTitle('Instructions');
        $help->fromArray([
            ['How to fill the "Opening Stock" sheet'],
            ['1. One row per item. Use the Item Code from the "Items" sheet (system-generated, e.g. ITM-0001).'],
            ['2. Quantity: a number greater than 0, at most 2 decimals, in the item\'s own UOM.'],
            ['3. Total Value: the total value of that quantity in rupees (not the unit price), at most 2 decimals.'],
            ['4. Each item may appear once. Items that already have stock cannot be imported.'],
            ['5. Plain numbers only, no formulas. Maximum '.self::MAX_ROWS.' rows per file.'],
            ['6. Upload the file: valid rows become a DRAFT voucher; invalid rows are listed with the reason. Stock changes only when you post the draft.'],
        ], null, 'A1');
        $help->getStyle('A1')->getFont()->setBold(true);
        $help->getColumnDimension('A')->setWidth(110);

        $book->setActiveSheetIndex(0);

        return $book;
    }

    public static function writeTemplate(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'os-tpl');
        (new Xlsx(self::template()))->save($path);

        return $path;
    }

    /** Neutralise spreadsheet formula injection in exported text cells. */
    private static function safe(string $text): string
    {
        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }

    private static function normaliseHeader(mixed $value): string
    {
        return strtolower(trim((string) preg_replace('/[\s_]+/', '_', trim((string) $value))));
    }

    /** Cell -> trimmed plain string. Floats are rendered without exponent notation. */
    private static function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_float($value) || is_int($value)) {
            return rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.');
        }

        return trim((string) $value);
    }
}
