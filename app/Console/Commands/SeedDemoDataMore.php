<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Department;
use App\Models\DepartmentReturn;
use App\Models\InwardTransaction;
use App\Models\Item;
use App\Models\ItemBalance;
use App\Models\Machine;
use App\Models\OpeningStock;
use App\Models\OutwardVoucher;
use App\Models\StockVerification;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Models\Uom;
use App\Models\User;
use App\Services\DemoDataManager;
use App\Services\DepartmentReturnService;
use App\Services\InwardService;
use App\Services\OpeningStockService;
use App\Services\OutwardService;
use App\Services\StockVerificationService;
use App\Services\SupplierReturnService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * LOCAL DEVELOPMENT ONLY from the command line (the Admin 'Load demo data' button runs it through DemoDataManager, which only allows an empty system). Adds a larger, multi-year fictional history (April 2024 to today) on top of the basic
 * demo set, so the analytics pages, financial-year comparison and exports have realistic volume. Everything goes
 * through the real posting services, so stock, WAC, audit and approvals behave as in production.
 */
class SeedDemoDataMore extends Command
{
    protected $signature = 'sms:demo-data-more';

    protected $description = 'Add ~2.5 years of extra fictional demo history (local environment only; run once after sms:demo-data).';

    private User $admin;

    private User $operator;

    /** @var array<string, array{item: Item, price: float, usage: int}> */
    private array $stock = [];

    /** @var array<string, array<int, string>> department => machines */
    private array $machines = [];

    public function handle(): int
    {
        if (! app()->environment('local') && ! DemoDataManager::isRunning()) {
            $this->error('Demo data may only be loaded in the local environment.');

            return self::FAILURE;
        }

        $admin = User::query()->where('role', Role::Admin->value)->where('is_active', true)->orderBy('id')->first();
        $operator = User::query()->where('email', 'operator@vasavi-demo.test')->first();

        if (! $admin || ! $operator || ! Item::query()->where('name', 'Ball Bearing 6205')->exists()) {
            $this->error('Load the basic demo set first: php artisan sms:demo-data');

            return self::FAILURE;
        }
        if (Item::query()->where('name', 'Mechanical Seal 25mm')->exists()) {
            $this->error('The extended demo history is already loaded.');

            return self::FAILURE;
        }

        $this->admin = $admin;
        $this->operator = $operator;
        mt_srand(2026); // deterministic: same history every time

        $this->as($admin);
        $this->masters();
        $this->openingStock();
        $this->history();
        $this->recentActivityOnOriginalItems();
        $this->pendingAndDrafts();

        $this->info('Extended demo history loaded.');

        return self::SUCCESS;
    }

    private function as(User $user): void
    {
        Auth::setUser($user);
    }

    private function rand(float $min, float $max): float
    {
        return $min + (mt_rand() / mt_getrandmax()) * ($max - $min);
    }

    private function pick(array $list): mixed
    {
        return $list[mt_rand(0, count($list) - 1)];
    }

    private function masters(): void
    {
        $cat = fn (string $n) => Category::firstOrCreate(['name' => $n])->id;
        $uom = fn (string $n) => Uom::where('name', $n)->firstOrFail()->id;

        // name, category, uom, min stock, base price, typical monthly usage
        $defs = [
            ['Mechanical Seal 25mm', 'Pumps & Seals', 'Nos', 4, 1800, 3], ['Pump Impeller 100mm', 'Pumps & Seals', 'Nos', 2, 4200, 1], ['O-Ring Kit', 'Pumps & Seals', 'Set', 6, 650, 4],
            ['Cutting Insert CNMG', 'Tools', 'Nos', 20, 320, 18], ['Drill Bit 10mm HSS', 'Tools', 'Nos', 10, 240, 6], ['Allen Key Set', 'Tools', 'Set', 3, 450, 2],
            ['Pressure Gauge 0-10 bar', 'Instrumentation', 'Nos', 4, 780, 2], ['Temperature Sensor PT100', 'Instrumentation', 'Nos', 5, 950, 3], ['Flow Switch', 'Instrumentation', 'Nos', 2, 2300, 1],
            ['Cotton Waste', 'Consumables', 'Kg', 25, 85, 40], ['Cleaning Solvent', 'Consumables', 'Ltr', 20, 140, 25], ['Teflon Tape', 'Consumables', 'Nos', 30, 35, 30], ['Welding Electrode E6013', 'Consumables', 'Kg', 10, 120, 12],
            ['Hex Nut M12', 'Fasteners', 'Nos', 200, 4, 150], ['Washer M12', 'Fasteners', 'Nos', 300, 2, 200], ['Allen Bolt M8', 'Fasteners', 'Nos', 150, 6, 90],
            ['MCB 32A', 'Electrical', 'Nos', 6, 420, 4], ['Terminal Block', 'Electrical', 'Nos', 40, 28, 25],
        ];
        foreach ($defs as [$name, $c, $u, $min, $price, $usage]) {
            $item = Item::create(['name' => $name, 'category_id' => $cat($c), 'uom_id' => $uom($u), 'min_stock' => $min]);
            $this->stock[$name] = ['item' => $item, 'price' => (float) $price, 'usage' => $usage];
        }

        foreach ([
            ['Deccan Industrial Traders', 'P. Reddy', '9848055555', 'Jeedimetla, Hyderabad', 'sales@deccantraders.test', '36AAAAA1111A1Z1'],
            ['Precision Tools & Gauges', 'K. Murali', '9848066666', 'Moula Ali, Hyderabad', null, null],
            ['Annapurna Chemicals', 'S. Devi', '9848077777', 'Patancheru', 'orders@annapurnachem.test', null],
        ] as [$name, $contact, $phone, $address, $email, $gstin]) {
            Supplier::create(['name' => $name, 'contact_person' => $contact, 'phone' => $phone, 'address' => $address, 'email' => $email, 'gstin' => $gstin]);
        }

        $depts = [];
        foreach (['Quality Control', 'Utilities', 'Dispatch', 'Tool Room'] as $n) {
            $depts[$n] = Department::create(['name' => $n]);
        }
        $all = Department::query()->get()->keyBy('name');
        foreach ([
            'CNC Lathe' => ['Tool Room'], 'Chiller Unit' => ['Utilities', 'Extrusion'], 'Boiler' => ['Utilities'],
            'Forklift' => ['Dispatch'], 'Cutting Machine' => ['Extrusion', 'Packing'], 'Granulator' => ['Moulding'],
        ] as $name => $dn) {
            Machine::create(['name' => $name])->syncDepartments(array_map(fn ($d) => $all[$d]->id, $dn));
        }

        foreach (Machine::query()->with('departments')->get() as $m) {
            foreach ($m->departments as $d) {
                $this->machines[$d->name][] = $m->name;
            }
        }
    }

    private function openingStock(): void
    {
        $voucher = OpeningStock::create(['transaction_date' => '2024-04-01', 'notes' => 'Opening balances for the extended demo history']);
        foreach ($this->stock as $s) {
            $qty = max(5, $s['usage'] * 6);
            $voucher->lines()->create(['item_id' => $s['item']->id, 'quantity' => $qty, 'total_value' => round($qty * $s['price'] * 0.95, 2)]);
        }
        OpeningStockService::post($voucher, $this->admin);
    }

    private function balance(Item $item): float
    {
        return (float) (ItemBalance::find($item->id)?->quantity ?? 0);
    }

    /** Month by month, in date order: inwards, outwards, returns, quarterly counts and a few supplier returns. */
    private function history(): void
    {
        $suppliers = Supplier::query()->whereIn('name', ['Deccan Industrial Traders', 'Precision Tools & Gauges', 'Annapurna Chemicals', 'Metro Bearings & Tools', 'Sri Hydraulics'])->get()->all();
        $departments = ['Extrusion', 'Moulding', 'Maintenance', 'Packing', 'Quality Control', 'Utilities', 'Dispatch', 'Tool Room'];
        $names = array_keys($this->stock);
        $today = now()->startOfDay();
        $cursor = Carbon::create(2024, 4, 1);
        $month = 0;
        $inwards = [];

        while ($cursor->lte($today)) {
            $monthEnd = $cursor->copy()->endOfMonth()->min($today);

            // 1) Inwards: restock what is running low, plus a random pick.
            $restock = collect($names)->filter(fn ($n) => $this->balance($this->stock[$n]['item']) < $this->stock[$n]['usage'] * 2)->all();
            $picks = array_unique(array_merge($restock, [$this->pick($names), $this->pick($names)]));
            foreach (array_chunk($picks, 4) as $chunk) {
                $date = $cursor->copy()->addDays(mt_rand(0, 9))->min($monthEnd);
                $inwards[] = $this->inward($chunk, $this->pick($suppliers), $date, $month);
            }

            // 2) Outwards (alternating Admin / Operator as the poster).
            $vouchers = [];
            for ($i = 0, $n = mt_rand(4, 7); $i < $n; $i++) {
                $date = $cursor->copy()->addDays(mt_rand(3, 27))->min($monthEnd);
                $v = $this->outward($this->pick($departments), $date, $i % 2 ? $this->operator : $this->admin);
                if ($v) {
                    $vouchers[] = [$v, $date];
                }
            }

            // 3) A department return against roughly every fifth voucher.
            foreach ($vouchers as $k => [$v, $date]) {
                if ($k % 5 === 2 && $date->copy()->addDays(3)->lte($today)) {
                    $this->departmentReturn($v, $date->copy()->addDays(mt_rand(1, 3)));
                }
            }

            // 4) Quarter-end physical stock verification, approved by Admin.
            if (in_array($cursor->month, [6, 9, 12, 3], true) && $monthEnd->lte($today)) {
                $this->verification($monthEnd);
            }

            $cursor->addMonthNoOverflow();
            $month++;
        }

        // 5) A few supplier returns from older inwards (full approval and dispatch workflow).
        foreach ([2, 9, 17] as $idx) {
            if (isset($inwards[$idx]) && $inwards[$idx]) {
                $this->supplierReturn($inwards[$idx]);
            }
        }
    }

    private function inward(array $itemNames, Supplier $supplier, Carbon $date, int $month): ?InwardTransaction
    {
        $by = mt_rand(0, 1) ? $this->admin : $this->operator;
        $this->as($by);
        $voucher = InwardTransaction::create([
            'supplier_id' => $supplier->id,
            'invoice_number' => strtoupper(Str::random(2)).'/'.mt_rand(1000, 9999),
            'invoice_date' => $date->toDateString(),
            'transaction_date' => $date->toDateString(),
        ]);
        foreach ($itemNames as $name) {
            $s = $this->stock[$name];
            $qty = max(2, (int) round($s['usage'] * $this->rand(1.5, 3.5)));
            $price = $s['price'] * (1 + 0.012 * $month) * $this->rand(0.95, 1.06); // slow price inflation
            $voucher->lines()->create(['item_id' => $s['item']->id, 'quantity' => $qty, 'line_total' => round($qty * $price, 2)]);
        }

        return InwardService::post($voucher, $by);
    }

    private function outward(string $deptName, Carbon $date, User $by): ?OutwardVoucher
    {
        $lines = [];
        foreach (array_slice($this->shuffled(array_keys($this->stock)), 0, mt_rand(1, 3)) as $name) {
            $s = $this->stock[$name];
            $qty = (int) min(max(1, round($s['usage'] / 3 * $this->rand(0.5, 1.6))), floor($this->balance($s['item']) * 0.6));
            if ($qty >= 1) {
                $lines[] = [$s['item'], $qty];
            }
        }
        if ($lines === []) {
            return null;
        }

        $this->as($by);
        $voucher = OutwardVoucher::create([
            'department_id' => Department::where('name', $deptName)->value('id'),
            'transaction_date' => $date->toDateString(),
            'requested_by' => $this->pick(['Ramesh', 'Suresh', 'Venkat', 'Lakshmi', 'Anil', 'Praveen', 'Kavitha']),
            'notes' => 'Demo voucher',
        ]);
        $machines = $this->machines[$deptName] ?? [];
        $machineId = ($machines !== [] && mt_rand(0, 9) > 1) ? Machine::where('name', $this->pick($machines))->value('id') : null;
        foreach ($lines as [$item, $qty]) {
            $voucher->lines()->create(['item_id' => $item->id, 'quantity' => $qty, 'machine_id' => $machineId]);
        }

        $path = 'outward-attachments/demo-'.Str::lower(Str::random(12)).'.pdf';
        Storage::disk('local')->put($path, app(SeedDemoData::class)->pdf("Issue slip - {$deptName}"));
        OutwardService::attachStored($voucher, $path, 'issue-slip.pdf', $by);

        return OutwardService::post($voucher, $by);
    }

    private function departmentReturn(OutwardVoucher $voucher, Carbon $date): void
    {
        $line = $voucher->lines()->first();
        if (! $line) {
            return;
        }
        $received = min((int) $line->quantity, mt_rand(1, 2));
        $rejected = ($received > 1 && mt_rand(0, 2) === 0) ? 1 : 0;

        $this->as($this->operator);
        $return = DepartmentReturn::create([
            'outward_voucher_id' => $voucher->id, 'transaction_date' => $date->toDateString(),
            'reason' => 'Surplus after job completion', 'inspection_remarks' => $rejected ? 'One piece damaged on inspection' : 'Unused, original condition',
        ]);
        $return->lines()->create(['outward_line_id' => $line->id, 'received_quantity' => $received, 'accepted_quantity' => $received - $rejected, 'rejected_quantity' => $rejected]);
        DepartmentReturnService::post($return, $this->operator);
    }

    private function verification(Carbon $date): void
    {
        $this->as($this->operator);
        $sv = StockVerification::create(['count_date' => $date->toDateString(), 'notes' => 'Quarter-end physical count (demo)']);
        $any = false;
        foreach (array_slice($this->shuffled(array_keys($this->stock)), 0, 5) as $name) {
            $item = $this->stock[$name]['item'];
            $delta = $this->pick([-2, -1, 0, 0, 1, 2]);
            $counted = max(0, $this->balance($item) + $delta);
            $sv->lines()->create(['item_id' => $item->id, 'counted_quantity' => $counted, 'reason' => $delta === 0 ? 'Count matches' : ($delta < 0 ? 'Loss found during count' : 'Extra found during count')]);
            $any = true;
        }
        if ($any) {
            StockVerificationService::submit($sv, $this->operator);
            StockVerificationService::approve($sv->fresh(), $this->admin);
        }
        $this->as($this->admin);
    }

    private function supplierReturn(InwardTransaction $inward): void
    {
        $line = $inward->lines()->first();
        if (! $line || $this->balance($line->item) < 2) {
            return;
        }
        $this->as($this->operator);
        $return = SupplierReturn::create(['inward_transaction_id' => $inward->id, 'reason' => 'Failed incoming inspection', 'credit_note_reference' => 'CN-'.mt_rand(100, 999)]);
        $return->lines()->create(['inward_line_id' => $line->id, 'quantity' => 1]);
        SupplierReturnService::submit($return, $this->operator);
        SupplierReturnService::approve($return->fresh(), $this->admin);
        SupplierReturnService::post($return->fresh(), $this->operator);
        $this->as($this->admin);
    }

    /** The original demo items opened 40 days ago, so extra activity on them is limited to the last month. */
    private function recentActivityOnOriginalItems(): void
    {
        $this->as($this->admin);
        $originals = Item::query()->whereIn('name', ['Ball Bearing 6205', 'Hydraulic Oil ISO 68', 'Hex Bolt M12', 'Grease Lithium EP2', 'V-Belt B-52', 'Hydraulic Hose 1/2 inch'])->get();
        $departments = ['Extrusion', 'Moulding', 'Maintenance', 'Packing', 'Utilities', 'Tool Room'];

        foreach ($originals as $i => $item) {
            $qty = (int) min(max(1, round($this->balance($item) * 0.08)), floor($this->balance($item) * 0.5));
            if ($qty < 1) {
                continue;
            }
            $by = $i % 2 ? $this->operator : $this->admin;
            $this->as($by);
            $deptName = $departments[$i % count($departments)];
            $voucher = OutwardVoucher::create(['department_id' => Department::where('name', $deptName)->value('id'), 'transaction_date' => now()->subDays(mt_rand(1, 14))->toDateString(), 'requested_by' => 'Anil', 'notes' => 'Demo voucher']);
            $voucher->lines()->create(['item_id' => $item->id, 'quantity' => $qty]);
            $path = 'outward-attachments/demo-'.Str::lower(Str::random(12)).'.pdf';
            Storage::disk('local')->put($path, app(SeedDemoData::class)->pdf("Issue slip - {$deptName}"));
            OutwardService::attachStored($voucher, $path, 'issue-slip.pdf', $by);
            OutwardService::post($voucher, $by);
        }
        $this->as($this->admin);
    }

    /** Drafts and Operator submissions so list pages, approval queues and dashboards have work waiting. */
    private function pendingAndDrafts(): void
    {
        $this->as($this->operator);

        $item = Item::create(['name' => 'Nitrile Gloves (Box)', 'category_id' => Category::firstOrCreate(['name' => 'Consumables'])->id, 'uom_id' => Uom::where('name', 'Nos')->value('id'), 'min_stock' => 10]);
        $item->submit($this->operator);
        $supplier = Supplier::create(['name' => 'Godavari Safety Supplies', 'contact_person' => 'T. Rao', 'phone' => '9848088888', 'address' => 'Uppal, Hyderabad']);
        $supplier->submit($this->operator);

        $draft = InwardTransaction::create(['supplier_id' => Supplier::where('name', 'Annapurna Chemicals')->value('id'), 'invoice_number' => 'AC/5521', 'invoice_date' => now()->toDateString(), 'transaction_date' => now()->toDateString()]);
        $draft->lines()->create(['item_id' => $this->stock['Cleaning Solvent']['item']->id, 'quantity' => 40, 'line_total' => 5600]);

        $this->as($this->admin);
    }

    /** @return array<int, string> */
    private function shuffled(array $list): array
    {
        for ($i = count($list) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$list[$i], $list[$j]] = [$list[$j], $list[$i]];
        }

        return $list;
    }
}
