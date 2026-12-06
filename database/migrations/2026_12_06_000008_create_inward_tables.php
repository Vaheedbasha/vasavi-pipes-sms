<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inward_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable()->unique();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('invoice_number', 60);
            $table->date('invoice_date');
            $table->date('transaction_date');
            // Optional: the combined total printed on the supplier invoice (C2). When present, the
            // line totals must add up to it exactly before the voucher can be posted.
            $table->decimal('invoice_total', 15, 2)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['supplier_id', 'invoice_number']);
        });

        // One live (draft or posted) voucher per supplier invoice: stops the same invoice being
        // received twice. A reversed voucher frees the invoice number again.
        DB::statement("ALTER TABLE inward_transactions ADD COLUMN live_invoice_key VARCHAR(100) AS (IF(status IN ('draft','posted'), CONCAT(supplier_id, '|', invoice_number), NULL)) PERSISTENT");
        DB::statement('CREATE UNIQUE INDEX inward_transactions_live_invoice_unique ON inward_transactions (live_invoice_key)');
        DB::statement("ALTER TABLE inward_transactions ADD CONSTRAINT inward_transactions_status_check CHECK (status IN ('draft','posted','reversed'))");
        DB::statement('ALTER TABLE inward_transactions ADD CONSTRAINT inward_transactions_total_check CHECK (invoice_total IS NULL OR invoice_total >= 0)');

        Schema::create('inward_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inward_transaction_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('uom_id')->constrained()->restrictOnDelete(); // snapshot of the item's fixed UOM
            $table->decimal('quantity', 15, 2);
            $table->decimal('line_total', 15, 2);
            $table->decimal('unit_cost', 18, 6)->nullable(); // derived at posting: line_total / quantity
            $table->timestamps();
        });
        DB::statement('ALTER TABLE inward_lines ADD CONSTRAINT inward_lines_qty_check CHECK (quantity > 0)');
        DB::statement('ALTER TABLE inward_lines ADD CONSTRAINT inward_lines_total_check CHECK (line_total >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('inward_lines');
        Schema::dropIfExists('inward_transactions');
    }
};
