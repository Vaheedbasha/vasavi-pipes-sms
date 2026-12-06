<?php

namespace Database\Seeders;

use App\Models\Uom;
use Illuminate\Database\Seeder;

class UomSeeder extends Seeder
{
    /** Initial UOM values from docs/02 §1.2. Idempotent. */
    public function run(): void
    {
        foreach (['Nos', 'Kg', 'Ltr', 'Mtr', 'Box', 'Set', 'Pair', 'Roll', 'Packet', 'Pcs'] as $name) {
            Uom::firstOrCreate(['name' => $name], ['is_active' => true]);
        }
    }
}
