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
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * LOCAL DEVELOPMENT ONLY from the command line (the Admin 'Load demo data' button runs it through DemoDataManager, which only allows an empty system). Builds a believable sample factory dataset by going through the real
 * services (so stock, WAC, audit and approvals behave exactly as in production). Fictional data.
 */
class SeedDemoData extends Command
{
    protected $signature = 'sms:demo-data {--supplement : Only add Supplier Returns to an already-loaded demo set}';

    protected $description = 'Load fictional demo data for every module (local environment only; refuses if items already exist).';

    private User $admin;

    private User $operator;

    /** @var array<string, Item> */
    private array $items = [];

    public function handle(): int
    {
        if (! app()->environment('local') && ! DemoDataManager::isRunning()) {
            $this->error('Demo data may only be loaded in the local environment.');

            return self::FAILURE;
        }

        if ($this->option('supplement')) {
            return $this->supplement();
        }

        if (Item::query()->exists()) {
            $this->error('Items already exist. Demo data is only loaded into an empty system (reset your LOCAL database first if you want a fresh demo).');

            return self::FAILURE;
        }

        $admin = User::query()->where('role', Role::Admin->value)->where('is_active', true)->orderBy('id')->first();

        if (! $admin) {
            $this->error('Create an Admin first: php artisan sms:create-admin');

            return self::FAILURE;
        }

        $this->admin = $admin;
        $password = Str::password(16, symbols: false);
        $this->operator = new User(['name' => 'Demo Stores Operator', 'email' => 'operator@vasavi-demo.test', 'password' => $password]);
        $this->operator->forceFill(['role' => Role::StoresOperator, 'is_active' => true, 'email_verified_at' => now()])->save();

        $this->as($this->admin);
        $this->masters();
        $this->pendingMasters();
        $this->openingStock();
        $this->inwards();
        $this->outwards();
        $this->returns();
        $this->verifications();
        $this->supplierReturns();

        $this->newLine();
        $this->info('Demo data loaded.');
        $this->line('Operator login: operator@vasavi-demo.test');
        $this->line('Operator password (shown once): '.$password);

        return self::SUCCESS;
    }

    /** Adds the Supplier Return samples to a demo set that was loaded before Supplier Returns existed. */
    private function supplement(): int
    {
        $admin = User::query()->where('role', Role::Admin->value)->where('is_active', true)->orderBy('id')->first();
        $operator = User::query()->where('email', 'operator@vasavi-demo.test')->first();

        if (! $admin || ! $operator || ! Item::query()->where('name', 'Ball Bearing 6205')->exists()) {
            $this->error('The demo set is not loaded; run sms:demo-data first.');

            return self::FAILURE;
        }

        if (SupplierReturn::query()->exists()) {
            $this->error('Supplier Returns already exist.');

            return self::FAILURE;
        }

        $this->admin = $admin;
        $this->operator = $operator;
        $this->items = Item::query()->get()->keyBy('name')->all();
        $this->supplierReturns();
        $this->info('Supplier Return demo data added.');

        return self::SUCCESS;
    }

    private function supplierReturns(): void
    {
        $inward = InwardTransaction::where('invoice_number', 'MB/0912')->firstOrFail();
        $line = fn (string $name) => $inward->lines()->where('item_id', $this->items[$name]->id)->firstOrFail();

        $make = function (string $reason, array $lines, ?string $creditNote = null) use ($inward) {
            $this->as($this->operator);
            $return = SupplierReturn::create(['inward_transaction_id' => $inward->id, 'reason' => $reason, 'credit_note_reference' => $creditNote]);
            foreach ($lines as [$inwardLine, $qty]) {
                $return->lines()->create(['inward_line_id' => $inwardLine->id, 'quantity' => $qty]);
            }

            return $return;
        };

        // Posted: approved by Admin, then dispatched.
        $posted = $make('3 bearings failed incoming inspection', [[$line('Ball Bearing 6205'), 3]], 'DN-2041');
        SupplierReturnService::submit($posted, $this->operator);
        SupplierReturnService::approve($posted->fresh(), $this->admin);
        SupplierReturnService::post($posted->fresh(), $this->operator);

        // Approved, waiting for physical dispatch.
        $approved = $make('Wrong V-belt section supplied', [[$line('V-Belt B-52'), 2]]);
        SupplierReturnService::submit($approved, $this->operator);
        SupplierReturnService::approve($approved->fresh(), $this->admin);

        // Pending Admin approval.
        $pending = $make('Bolts rusted in transit', [[$line('Hex Bolt M12'), 50]]);
        SupplierReturnService::submit($pending, $this->operator);

        // Rejected.
        $rejected = $make('Return of usable stock', [[$line('Hex Bolt M12'), 20]]);
        SupplierReturnService::submit($rejected, $this->operator);
        SupplierReturnService::reject($rejected->fresh(), $this->admin, 'Stock is usable; keep it.');

        // Draft.
        $make('To be raised', [[$line('Ball Bearing 6205'), 1]]);

        $this->as($this->admin);
    }

    private function as(User $user): void
    {
        Auth::setUser($user);
    }

    private function masters(): void
    {
        $cats = [];
        foreach (['Pneumatic', 'Hydraulic', 'Mechanical', 'Electrical', 'Lubricants'] as $name) {
            $cats[$name] = Category::create(['name' => $name]);
        }

        $uom = fn (string $n) => Uom::where('name', $n)->firstOrFail()->id;
        $defs = [
            ['Pneumatic Cylinder 63mm', 'Pneumatic', 'Nos', 4], ['Air Filter Regulator', 'Pneumatic', 'Nos', 3],
            ['Polyurethane Tube 8mm', 'Pneumatic', 'Mtr', 50], ['Hydraulic Hose 1/2 inch', 'Hydraulic', 'Mtr', 30],
            ['Hydraulic Oil ISO 68', 'Hydraulic', 'Ltr', 100], ['Hydraulic Seal Kit', 'Hydraulic', 'Set', 5],
            ['Ball Bearing 6205', 'Mechanical', 'Nos', 10], ['V-Belt B-52', 'Mechanical', 'Nos', 6],
            ['Hex Bolt M12', 'Mechanical', 'Nos', 100], ['Contactor 25A', 'Electrical', 'Nos', 4],
            ['Proximity Sensor M18', 'Electrical', 'Nos', 5], ['Copper Cable 2.5 sq mm', 'Electrical', 'Mtr', 100],
            ['Grease Lithium EP2', 'Lubricants', 'Kg', 20], ['Gear Oil 90', 'Lubricants', 'Ltr', 40],
        ];
        foreach ($defs as [$name, $cat, $u, $min]) {
            $this->items[$name] = Item::create(['name' => $name, 'category_id' => $cats[$cat]->id, 'uom_id' => $uom($u), 'min_stock' => $min]);
        }

        foreach ([
            ['Sri Hydraulics', 'R. Krishna', '9848011111', 'Balanagar, Hyderabad', 'sales@srihydraulics.test', '36ABCDE1234F1Z5'],
            ['Bharat Electricals', 'M. Anand', '9848022222', 'Secunderabad', null, null],
            ['Metro Bearings & Tools', 'S. Prasad', '9848033333', 'Nacharam, Hyderabad', 'orders@metrobearings.test', null],
        ] as [$name, $contact, $phone, $address, $email, $gstin]) {
            Supplier::create(['name' => $name, 'contact_person' => $contact, 'phone' => $phone, 'address' => $address, 'email' => $email, 'gstin' => $gstin]);
        }

        $dept = [];
        foreach (['Extrusion', 'Moulding', 'Maintenance', 'Packing'] as $n) {
            $dept[$n] = Department::create(['name' => $n]);
        }
        foreach ([
            'Extruder 1' => ['Extrusion'], 'Extruder 2' => ['Extrusion'], 'Injection Moulder 2' => ['Moulding'],
            'Packing Line' => ['Packing'], 'Air Compressor' => ['Extrusion', 'Moulding', 'Maintenance'], 'Hydraulic Press' => ['Moulding', 'Maintenance'],
        ] as $name => $depts) {
            Machine::create(['name' => $name])->syncDepartments(array_map(fn ($d) => $dept[$d]->id, $depts));
        }
    }

    /** Operator submissions waiting for (or already decided by) the Admin. */
    private function pendingMasters(): void
    {
        $this->as($this->operator);

        $cat = Category::create(['name' => 'Safety Items']);
        $cat->submit($this->operator);

        $pending = Item::create(['name' => 'Safety Gloves (Pair)', 'category_id' => Category::where('name', 'Mechanical')->value('id'), 'uom_id' => Uom::where('name', 'Pair')->value('id'), 'min_stock' => 20]);
        $pending->submit($this->operator);

        $rejected = Item::create(['name' => 'Welding Rod 3.15mm', 'category_id' => Category::where('name', 'Mechanical')->value('id'), 'uom_id' => Uom::where('name', 'Kg')->value('id'), 'min_stock' => 10]);
        $rejected->submit($this->operator);
        $rejected->reject($this->admin, 'Not stocked here; purchased per job.');

        $supplier = Supplier::create(['name' => 'Kaveri Industrial Supplies', 'contact_person' => 'D. Rao', 'phone' => '9848044444', 'address' => 'Kukatpally, Hyderabad']);
        $supplier->submit($this->operator);

        $this->as($this->admin);
    }

    private function openingStock(): void
    {
        $voucher = OpeningStock::create(['transaction_date' => now()->subDays(40)->toDateString(), 'notes' => 'Opening balances (demo)']);
        foreach ([
            ['Ball Bearing 6205', 40, 4000], ['V-Belt B-52', 12, 3600], ['Hydraulic Oil ISO 68', 400, 52000], ['Hydraulic Seal Kit', 8, 9600],
            ['Contactor 25A', 10, 15000], ['Grease Lithium EP2', 60, 18000], ['Hex Bolt M12', 500, 5000], ['Pneumatic Cylinder 63mm', 6, 21000],
        ] as [$name, $qty, $value]) {
            $voucher->lines()->create(['item_id' => $this->items[$name]->id, 'quantity' => $qty, 'total_value' => $value]);
        }
        OpeningStockService::post($voucher, $this->admin);
    }

    private function inwards(): void
    {
        $supplier = fn (string $n) => Supplier::where('name', $n)->firstOrFail()->id;

        $this->inward($this->admin, 'Sri Hydraulics', 'SH/2231', 30, [['Hydraulic Hose 1/2 inch', 100, 25000], ['Hydraulic Oil ISO 68', 200, 27200], ['Hydraulic Seal Kit', 4, 5200]]);
        // One combined invoice total, allocated by hand across the lines (checkpoint C2).
        $this->inward($this->admin, 'Bharat Electricals', 'BE-7781', 20, [['Proximity Sensor M18', 20, 18000], ['Copper Cable 2.5 sq mm', 500, 18000], ['Contactor 25A', 5, 5000]], invoiceTotal: 41000);
        $this->inward($this->operator, 'Metro Bearings & Tools', 'MB/0912', 10, [['Ball Bearing 6205', 30, 3300], ['V-Belt B-52', 6, 2000], ['Hex Bolt M12', 300, 3300]]);
        $this->inward($this->operator, 'Metro Bearings & Tools', 'MB/0977', 0, [['Gear Oil 90', 100, 11000]], post: false);
        unset($supplier);
    }

    private function inward(User $by, string $supplierName, string $invoice, int $daysAgo, array $lines, ?int $invoiceTotal = null, bool $post = true): void
    {
        $this->as($by);
        $voucher = InwardTransaction::create([
            'supplier_id' => Supplier::where('name', $supplierName)->value('id'),
            'invoice_number' => $invoice,
            'invoice_date' => now()->subDays($daysAgo)->toDateString(),
            'transaction_date' => now()->subDays($daysAgo)->toDateString(),
            'invoice_total' => $invoiceTotal,
        ]);
        foreach ($lines as [$name, $qty, $total]) {
            $voucher->lines()->create(['item_id' => $this->items[$name]->id, 'quantity' => $qty, 'line_total' => $total]);
        }
        if ($post) {
            InwardService::post($voucher, $by);
        }
    }

    private function outwards(): void
    {
        $this->outward($this->admin, 'Extrusion', 'Ramesh (Shift A)', 25, 'Extruder 1', [['Ball Bearing 6205', 10], ['Grease Lithium EP2', 5], ['Hydraulic Oil ISO 68', 60]]);
        $this->outward($this->admin, 'Moulding', 'Suresh', 18, 'Injection Moulder 2', [['Hydraulic Seal Kit', 3], ['Hydraulic Hose 1/2 inch', 20], ['Contactor 25A', 4]]);
        $this->outward($this->admin, 'Maintenance', 'Venkat', 12, null, [['V-Belt B-52', 8], ['Hex Bolt M12', 120], ['Proximity Sensor M18', 5]]); // no machine
        $this->outward($this->operator, 'Packing', 'Lakshmi', 6, 'Packing Line', [['Pneumatic Cylinder 63mm', 2], ['Copper Cable 2.5 sq mm', 80]]);
        $this->outward($this->admin, 'Extrusion', 'Ramesh (Shift B)', 3, 'Air Compressor', [['Hydraulic Seal Kit', 6], ['Hydraulic Oil ISO 68', 100]]); // leaves seal kits low

        $wrong = $this->outward($this->operator, 'Maintenance', 'Venkat', 9, null, [['Contactor 25A', 2]]);
        $this->as($this->admin);
        OutwardService::reverse($wrong->fresh(), $this->admin, 'Issued against the wrong job card');

        $this->outward($this->operator, 'Extrusion', 'Ramesh', 0, 'Extruder 1', [['Ball Bearing 6205', 4]], post: false);
    }

    private function outward(User $by, string $dept, string $requestedBy, int $daysAgo, ?string $machine, array $lines, bool $post = true): OutwardVoucher
    {
        $this->as($by);
        $voucher = OutwardVoucher::create([
            'department_id' => Department::where('name', $dept)->value('id'),
            'transaction_date' => now()->subDays($daysAgo)->toDateString(),
            'requested_by' => $requestedBy,
            'notes' => 'Demo voucher',
        ]);
        $machineId = $machine ? Machine::where('name', $machine)->value('id') : null;
        foreach ($lines as [$name, $qty]) {
            $voucher->lines()->create(['item_id' => $this->items[$name]->id, 'quantity' => $qty, 'machine_id' => $machineId]);
        }

        $path = 'outward-attachments/demo-'.Str::lower(Str::random(12)).'.pdf';
        Storage::disk('local')->put($path, $this->pdf("Issue slip - {$dept} - {$requestedBy}"));
        OutwardService::attachStored($voucher, $path, 'issue-slip.pdf', $by);

        if ($post) {
            OutwardService::post($voucher, $by);
        }

        return $voucher;
    }

    private function returns(): void
    {
        $first = OutwardVoucher::where('requested_by', 'Ramesh (Shift A)')->firstOrFail();
        $this->as($this->operator);
        $return = DepartmentReturn::create([
            'outward_voucher_id' => $first->id, 'transaction_date' => now()->subDays(20)->toDateString(),
            'reason' => 'Surplus after job completion', 'inspection_remarks' => '2 bearings fine; 1 bearing damaged on inspection',
        ]);
        foreach ([['Ball Bearing 6205', 3, 2, 1], ['Grease Lithium EP2', 1, 1, 0]] as [$name, $received, $accepted, $rejected]) {
            $return->lines()->create([
                'outward_line_id' => $first->lines()->where('item_id', $this->items[$name]->id)->value('id'),
                'received_quantity' => $received, 'accepted_quantity' => $accepted, 'rejected_quantity' => $rejected,
            ]);
        }
        DepartmentReturnService::post($return, $this->operator);

        $third = OutwardVoucher::where('requested_by', 'Venkat')->where('status', 'posted')->firstOrFail();
        $draft = DepartmentReturn::create(['outward_voucher_id' => $third->id, 'transaction_date' => now()->toDateString(), 'reason' => 'Wrong size issued', 'inspection_remarks' => 'Unused, in original pack']);
        $draft->lines()->create(['outward_line_id' => $third->lines()->where('item_id', $this->items['V-Belt B-52']->id)->value('id'), 'received_quantity' => 2, 'accepted_quantity' => 2, 'rejected_quantity' => 0]);

        $this->as($this->admin);
    }

    private function verifications(): void
    {
        $system = fn (string $name): float => (float) (ItemBalance::find($this->items[$name]->id)?->quantity ?? 0);
        $make = function (User $by, string $name, float $delta, string $reason, int $daysAgo) use ($system) {
            $this->as($by);
            $v = StockVerification::create(['count_date' => now()->subDays($daysAgo)->toDateString(), 'notes' => 'Cycle count (demo)']);
            $v->lines()->create(['item_id' => $this->items[$name]->id, 'counted_quantity' => $system($name) + $delta, 'reason' => $reason]);

            return $v;
        };

        $approved = $make($this->operator, 'Ball Bearing 6205', -1, 'One bearing found damaged in the rack', 5);
        StockVerificationService::submit($approved, $this->operator);
        StockVerificationService::approve($approved->fresh(), $this->admin);

        $pending = $make($this->operator, 'Grease Lithium EP2', -2, 'Spillage during drum change', 2);
        StockVerificationService::submit($pending, $this->operator);

        $rejected = $make($this->operator, 'Hex Bolt M12', 10, 'Loose bolts counted', 4);
        StockVerificationService::submit($rejected, $this->operator);
        StockVerificationService::reject($rejected->fresh(), $this->admin, 'Recount inside the sealed bins first.');

        $make($this->operator, 'Contactor 25A', 0, 'Routine check', 0); // draft

        $this->as($this->admin);
    }

    /** A tiny but valid single-page PDF so attachments open in a browser. */
    public function pdf(string $text): string
    {
        $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        $stream = "BT /F1 18 Tf 60 740 Td ({$text}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }

        return $pdf."trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }
}
