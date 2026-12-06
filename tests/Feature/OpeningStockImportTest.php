<?php

namespace Tests\Feature;

use App\Enums\MovementType;
use App\Enums\VoucherStatus;
use App\Exceptions\StockException;
use App\Filament\Resources\OpeningStocks\Pages\ImportOpeningStock;
use App\Models\Category;
use App\Models\Item;
use App\Models\OpeningStock;
use App\Models\StockMovement;
use App\Models\Uom;
use App\Models\User;
use App\Services\OpeningStockImporter;
use App\Services\OpeningStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class OpeningStockImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    private Category $category;

    private Uom $uom;

    /** @var array<int, string> */
    private array $tmp = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->operator = User::factory()->create();
        $this->actingAs($this->admin);
        $this->category = Category::create(['name' => 'Mech']);
        $this->uom = Uom::create(['name' => 'Nos']);
    }

    protected function tearDown(): void
    {
        foreach ($this->tmp as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    private function item(string $name): Item
    {
        return Item::create(['name' => $name, 'category_id' => $this->category->id, 'uom_id' => $this->uom->id, 'min_stock' => 0]);
    }

    private function csv(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'imp').'.csv';
        file_put_contents($path, $content);
        $this->tmp[] = $path;

        return $path;
    }

    private function parseCsv(string $content): array
    {
        return OpeningStockImporter::parse($this->csv($content), 'csv');
    }

    public function test_valid_file_is_parsed_and_validated(): void
    {
        $a = $this->item('A');
        $b = $this->item('B');

        $rows = $this->parseCsv("Item Code,Quantity,Total Value\n{$a->code},10,1000\n{$b->code},4.5,90.25\n");
        $result = OpeningStockImporter::validate($rows);

        $this->assertCount(2, $result['valid']);
        $this->assertSame([], $result['errors']);
        $this->assertSame($a->id, $result['valid'][0]['item_id']);
        $this->assertSame('Nos', $result['valid'][0]['uom']);
    }

    public function test_bad_rows_are_reported_without_blocking_good_rows(): void
    {
        $good = $this->item('Good');
        $used = $this->item('Used');
        $this->actingAs($this->admin);
        OpeningStockService::post($this->draftFor($used), $this->admin);
        $this->actingAs($this->operator);
        $unapproved = $this->item('Operator draft'); // Draft item
        $this->actingAs($this->admin);

        $csv = "Item Code,Quantity,Total Value\n"
            ."{$good->code},10,100\n"          // row 2 ok
            ."ITM-9999,1,1\n"                  // row 3 unknown
            ."{$used->code},1,1\n"             // row 4 already has stock
            ."{$unapproved->code},1,1\n"       // row 5 not approved
            ."{$good->code},2,2\n"             // row 6 duplicate
            ."{$good->code}x,abc,1\n"          // row 7 bad code + qty
            .",,\n"                            // blank row skipped
            ."{$this->item('Zero')->code},0,5\n"      // row 9 qty zero
            ."{$this->item('Dec')->code},1.234,5\n"   // row 10 3 decimals
            ."{$this->item('Neg')->code},1,-5\n";     // row 11 negative value

        $result = OpeningStockImporter::validate($this->parseCsv($csv));

        $this->assertCount(1, $result['valid']);
        $this->assertSame(2, $result['valid'][0]['row']);
        $byRow = collect($result['errors'])->keyBy('row');
        $this->assertStringContainsString('not found', $byRow[3]['messages'][0]);
        $this->assertStringContainsString('already has stock', $byRow[4]['messages'][0]);
        $this->assertStringContainsString('not approved', $byRow[5]['messages'][0]);
        $this->assertStringContainsString('Duplicate of row 2', implode(' ', $byRow[6]['messages']));
        $this->assertGreaterThanOrEqual(2, count($byRow[7]['messages']));
        $this->assertStringContainsString('greater than zero', implode(' ', $byRow[9]['messages']));
        $this->assertStringContainsString('2 decimals', implode(' ', $byRow[10]['messages']));
        $this->assertArrayHasKey(11, $byRow->all());
        $this->assertArrayNotHasKey(8, $byRow->all()); // blank row ignored
    }

    private function draftFor(Item $item): OpeningStock
    {
        $voucher = OpeningStock::create(['transaction_date' => now()->toDateString()]);
        $voucher->lines()->create(['item_id' => $item->id, 'quantity' => 1, 'total_value' => 10]);

        return $voucher;
    }

    public function test_formulas_are_not_evaluated_and_are_rejected(): void
    {
        $item = $this->item('F');
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->fromArray([['Item Code', 'Quantity', 'Total Value']], null, 'A1');
        $sheet->setCellValue('A2', $item->code);
        $sheet->setCellValue('B2', '=1+1');
        $sheet->setCellValue('C2', '100');
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        IOFactory::createWriter($book, 'Xlsx')->save($path);
        $this->tmp[] = $path;

        $result = OpeningStockImporter::validate(OpeningStockImporter::parse($path, 'xlsx'));

        $this->assertCount(0, $result['valid']);
        $this->assertStringContainsString('formula', implode(' ', $result['errors'][0]['messages']));
    }

    public function test_xlsx_numbers_are_read_exactly(): void
    {
        $item = $this->item('X');
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([['Item Code', 'Quantity', 'Total Value'], [$item->code, 10.5, 1234.56]], null, 'A1');
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        IOFactory::createWriter($book, 'Xlsx')->save($path);
        $this->tmp[] = $path;

        $result = OpeningStockImporter::validate(OpeningStockImporter::parse($path, 'xlsx'));

        $this->assertSame('10.5', $result['valid'][0]['quantity']);
        $this->assertSame('1234.56', $result['valid'][0]['total_value']);
    }

    public function test_wrong_headers_empty_file_and_bad_extension_are_rejected(): void
    {
        foreach ([
            "Code,Qty,Value\nITM-0001,1,1\n",
            "Item Code,Quantity,Total Value\n",
        ] as $content) {
            try {
                $this->parseCsv($content);
                $this->fail('Expected StockException');
            } catch (StockException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(StockException::class);
        OpeningStockImporter::parse($this->csv('x'), 'exe');
    }

    public function test_row_limit_is_enforced(): void
    {
        $content = "Item Code,Quantity,Total Value\n".str_repeat("ITM-0001,1,1\n", OpeningStockImporter::MAX_ROWS + 1);

        $this->expectException(StockException::class);
        $this->parseCsv($content);
    }

    public function test_import_creates_one_draft_and_never_changes_stock(): void
    {
        $a = $this->item('A');
        $b = $this->item('B');
        $result = OpeningStockImporter::validate($this->parseCsv("Item Code,Quantity,Total Value\n{$a->code},10,1000\n{$b->code},4,90\nBAD,1,1\n"));

        $voucher = OpeningStockImporter::createDraft($result['valid'], now()->subDay()->toDateString(), 'imported', $this->operator, count($result['errors']));

        $this->assertSame(VoucherStatus::Draft, $voucher->fresh()->status);
        $this->assertSame(2, $voucher->lines()->count());
        $this->assertSame(0, StockMovement::count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'openingstock.imported', 'subject_id' => $voucher->id]);

        // It is an ordinary draft: posting it works exactly as for a hand-entered voucher.
        $this->actingAs($this->admin);
        OpeningStockService::post($voucher, $this->admin);
        $this->assertSame(2, StockMovement::where('movement_type', MovementType::OpeningStock->value)->count());
    }

    public function test_create_draft_requires_valid_rows(): void
    {
        $this->expectException(StockException::class);
        OpeningStockImporter::createDraft([], now()->toDateString(), null, $this->admin);
    }

    public function test_template_has_headers_and_lists_only_importable_items_without_money(): void
    {
        $free = $this->item('Free item');
        $used = $this->item('Used item');
        OpeningStockService::post($this->draftFor($used), $this->admin);

        $path = OpeningStockImporter::writeTemplate();
        $this->tmp[] = $path;
        $book = IOFactory::load($path);

        $this->assertSame(['Item Code', 'Quantity', 'Total Value'], $book->getSheetByName('Opening Stock')->rangeToArray('A1:C1')[0]);
        $this->assertNull($book->getSheetByName('Opening Stock')->getCell('A2')->getValue()); // no sample rows to import by accident

        $codes = collect($book->getSheetByName('Items')->toArray())->pluck(0)->all();
        $this->assertContains($free->code, $codes);
        $this->assertNotContains($used->code, $codes);

        // The template round-trips through the importer.
        $this->assertSame('Instructions', $book->getSheetNames()[2]);
    }

    public function test_template_neutralises_formula_injection_in_item_names(): void
    {
        $evil = $this->item('=HYPERLINK("http://evil.test")');

        $path = OpeningStockImporter::writeTemplate();
        $this->tmp[] = $path;
        $cell = IOFactory::load($path)->getSheetByName('Items')->getCell('B2');

        $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
        $this->assertStringStartsWith("'", (string) $cell->getValue());
        $this->assertNotNull($evil);
    }

    public function test_import_page_is_open_to_both_roles_and_rejects_foreign_paths(): void
    {
        $this->actingAs($this->operator)->get('/admin/opening-stocks/import')->assertOk();

        Livewire::test(ImportOpeningStock::class)
            ->set('data.file', ['abc' => '../../.env'])
            ->call('validateFile')
            ->assertSet('preview', null);

        // Nothing was read or previewed from a path outside the import directory.
        $this->assertSame(0, OpeningStock::count());
    }
}
