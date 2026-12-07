<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The owner removed Department Returns, Supplier Returns and Stock Verification from the product (2026-12-07,
 * docs/08). This drops their tables. Ledger rows already posted by those modules stay in stock_movements
 * (the ledger is immutable history); only the source documents go away.
 *
 * Irreversible by design: restore from a backup (or recreate the earlier migrations 000010-000012) to bring
 * the data back.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Children first; the foreign keys between them are restrict/cascade.
        foreach ([
            'return_attachments',
            'department_return_lines',
            'department_returns',
            'stock_verification_lines',
            'stock_verifications',
            'supplier_return_lines',
            'supplier_returns',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    public function down(): void
    {
        // Intentionally empty: the data cannot be recreated.
    }
};
