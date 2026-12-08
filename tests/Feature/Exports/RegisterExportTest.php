<?php

namespace Tests\Feature\Exports;

use App\Livewire\Stock\InwardIndex;
use App\Livewire\Stock\OpeningStockIndex;
use App\Livewire\Stock\OutwardIndex;
use App\Livewire\Stock\StockLedger;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Department;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\Machine;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Services\InwardService;
use App\Services\OpeningStockService;
use App\Services\OutwardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Excel and PDF exports of the Inward, Outward, Stock Ledger and Opening Stock lists. */
class RegisterExportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $operator;

    private Department $extrusion;

    private Supplier $sriTraders;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->admin()->create(['name' => 'Asha Admin']);
        $this->operator = User::factory()->create(['name' => 'Omar Operator']);
        $this->actingAs($this->admin);

        $nos = Uom::create(['name' => 'Nos']);
        $bearing = Item::create(['name' => 'Bearing', 'category_id' => Category::create(['name' => 'Mechanical'])->id, 'uom_id' => $nos->id, 'min_stock' => 0]);
        $seal = Item::create(['name' => 'Seal', 'category_id' => Category::create(['name' => 'Rubber'])->id, 'uom_id' => $nos->id, 'min_stock' => 0]);
        $this->extrusion = Department::create(['name' => 'Extrusion']);
        $moulding = Department::create(['name' => 'Moulding']);
        $machine = Machine::create(['name' => 'Extruder 1']);
        $machine->syncDepartments([$this->extrusion->id]);
        $this->sriTraders = Supplier::create(['name' => 'Sri Traders', 'contact_person' => 'R', 'phone' => '9876543210', 'address' => 'Hyd']);
        $other = Supplier::create(['name' => 'Bharat Supply', 'contact_person' => 'B', 'phone' => '9876543211', 'address' => 'Hyd']);

        $os = OpeningStock::create(['transaction_date' => now()->subDays(80)->toDateString(), 'notes' => 'Year start']);
        $os->lines()->create(['item_id' => $bearing->id, 'quantity' => 100, 'total_value' => 10000]);
        $os->lines()->create(['item_id' => $seal->id, 'quantity' => 50, 'total_value' => 2500]);
        OpeningStockService::post($os, $this->admin);

        foreach ([[$this->sriTraders, $bearing, 40, 4400, 50, 'INV-1'], [$other, $seal, 20, 1100, 20, 'INV-2']] as [$supplier, $item, $qty, $total, $days, $invoice]) {
            $in = InwardTransaction::create(['supplier_id' => $supplier->id, 'invoice_number' => $invoice, 'invoice_date' => now()->subDays($days)->toDateString(), 'transaction_date' => now()->subDays($days)->toDateString()]);
            $in->lines()->create(['item_id' => $item->id, 'quantity' => $qty, 'line_total' => $total]);
            InwardService::post($in, $this->admin);
        }

        $this->outward($this->extrusion, $bearing, 30, $machine, 10);
        $this->outward($moulding, $seal, 10, null, 5);
    }

    private function outward(Department $dept, Item $item, int $qty, ?Machine $machine, int $daysAgo): void
    {
        $v = OutwardVoucher::create(['department_id' => $dept->id, 'transaction_date' => now()->subDays($daysAgo)->toDateString(), 'requested_by' => 'Foreman', 'created_by' => $this->admin->id]);
        $v->lines()->create(['item_id' => $item->id, 'quantity' => $qty, 'machine_id' => $machine?->id]);
        $path = 'outward-attachments/'.uniqid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n%%EOF");
        OutwardService::attachStored($v, $path, 'a.pdf', $this->admin);
        OutwardService::post($v, $this->admin);
    }

    /** @return list<list<mixed>> the sheet's rows, header first (the three intro rows are dropped) */
    private function sheet(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($path, $content);
        $rows = IOFactory::load($path)->getActiveSheet()->toArray(null, true, false);
        @unlink($path);

        return array_slice($rows, 3);
    }

    private function download(string $component, string $method, array $args = [], ?User $as = null, array $set = []): array
    {
        $test = Livewire::actingAs($as ?? $this->admin)->test($component);
        foreach ($set as $k => $v) {
            $test->set($k, $v);
        }
        $test->call($method, ...$args)->assertFileDownloaded();

        return ['name' => $test->effects['download']['name'], 'content' => base64_decode($test->effects['download']['content'])];
    }

    public function test_each_list_exports_every_line_to_excel_for_admin(): void
    {
        $inward = $this->sheet($this->download(InwardIndex::class, 'exportExcel', ['all'])['content']);
        $this->assertSame(['Voucher', 'Received', 'Supplier', 'Invoice no.'], array_slice($inward[0], 0, 4));
        $this->assertContains('Unit cost', $inward[0]);
        $this->assertCount(3, $inward); // header + 2 lines

        $outward = $this->sheet($this->download(OutwardIndex::class, 'exportExcel', ['all'])['content']);
        $this->assertCount(3, $outward);
        $this->assertContains('Issue value', $outward[0]);
        $this->assertContains('Machine Not Specified', array_merge(...$outward));
        $this->assertContains('Extruder 1', array_merge(...$outward));

        $opening = $this->sheet($this->download(OpeningStockIndex::class, 'exportExcel', ['all'])['content']);
        $this->assertCount(3, $opening);
        $this->assertContains('Total value', $opening[0]);

        $ledger = $this->sheet($this->download(StockLedger::class, 'exportExcel', ['all'])['content']);
        $this->assertCount(7, $ledger); // 2 opening + 2 inward + 2 outward + header
        $voucherColumn = array_search('Voucher', $ledger[0], true);
        $this->assertNotEmpty(array_filter(array_column($ledger, $voucherColumn)), 'ledger rows carry their voucher codes');
        $this->assertContains('Outward', array_column($ledger, array_search('Type', $ledger[0], true)));
    }

    public function test_the_export_follows_the_screens_filters_and_search(): void
    {
        $filtered = $this->sheet($this->download(InwardIndex::class, 'exportExcel', ['filtered'], null, ['filters.supplier' => $this->sriTraders->id])['content']);
        $this->assertCount(2, $filtered);
        $this->assertSame('Sri Traders', $filtered[1][2]);

        $searched = $this->sheet($this->download(OutwardIndex::class, 'exportExcel', ['filtered'], null, ['search' => 'Extrusion'])['content']);
        $this->assertCount(2, $searched);

        $byDept = $this->sheet($this->download(OutwardIndex::class, 'exportExcel', ['filtered'], null, ['filters.department' => $this->extrusion->id])['content']);
        $this->assertCount(2, $byDept);

        // "All records" ignores whatever is filtered on screen.
        $all = $this->sheet($this->download(InwardIndex::class, 'exportExcel', ['all'], null, ['filters.supplier' => $this->sriTraders->id])['content']);
        $this->assertCount(3, $all);
    }

    public function test_a_stores_operator_file_never_contains_money(): void
    {
        foreach ([InwardIndex::class, OutwardIndex::class, OpeningStockIndex::class, StockLedger::class] as $page) {
            $rows = $this->sheet($this->download($page, 'exportExcel', ['all'], $this->operator)['content']);
            $headers = implode('|', $rows[0]);
            foreach (['cost', 'value', 'total', 'Unit', 'Issue value'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $headers, "$page exposes '$forbidden'");
            }
            $this->assertGreaterThan(1, count($rows), "$page exported nothing");
        }
    }

    public function test_pdf_exports_download_for_every_list(): void
    {
        foreach ([InwardIndex::class, OutwardIndex::class, OpeningStockIndex::class, StockLedger::class] as $page) {
            $file = $this->download($page, 'exportPdf', ['all']);
            $this->assertStringStartsWith('%PDF', $file['content']);
            $this->assertStringEndsWith('.pdf', $file['name']);
        }
    }

    public function test_exports_are_audited(): void
    {
        $this->download(OutwardIndex::class, 'exportExcel', ['filtered'], null, ['filters.department' => $this->extrusion->id]);

        $log = AuditLog::where('action', 'register.exported')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('Outward Register', $log->after['register'] ?? null);
    }

    public function test_the_export_menu_is_on_each_list(): void
    {
        foreach (['sms.stock.inward', 'sms.stock.outward', 'sms.stock.opening', 'sms.stock.ledger'] as $route) {
            if (Route::has($route)) {
                $this->get(route($route))->assertOk()->assertSee('Excel — all records');
            }
        }
    }
}
