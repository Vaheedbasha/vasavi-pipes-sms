<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lets a return line prove (by composite FK) that its Inward line belongs to the chosen Inward voucher.
        Schema::table('inward_lines', function (Blueprint $table) {
            $table->unique(['inward_transaction_id', 'id'], 'inward_lines_voucher_id_unique');
        });

        Schema::create('supplier_returns', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable()->unique();
            $table->foreignId('inward_transaction_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete(); // copied from the Inward voucher
            $table->string('reason', 500);
            $table->string('credit_note_reference', 100)->nullable(); // debit/credit note, when available
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->date('dispatch_date')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE supplier_returns ADD CONSTRAINT supplier_returns_status_check CHECK (status IN ('draft','pending_approval','approved','rejected','posted','reversed'))");

        Schema::create('supplier_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_return_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('inward_transaction_id');
            $table->unsignedBigInteger('inward_line_id');
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('uom_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 2);
            // Posting snapshot at the ORIGINAL Inward valuation (Admin-only).
            $table->decimal('unit_cost', 18, 6)->nullable();
            $table->decimal('return_value', 20, 6)->nullable();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['supplier_return_id', 'inward_line_id'], 'supplier_return_lines_unique');
            $table->foreign(['inward_transaction_id', 'inward_line_id'], 'supplier_return_lines_inward_fk')
                ->references(['inward_transaction_id', 'id'])->on('inward_lines')->restrictOnDelete();
            $table->index('inward_line_id');
        });
        DB::statement('ALTER TABLE supplier_return_lines ADD CONSTRAINT supplier_return_lines_qty_check CHECK (quantity > 0)');

        // Optional supporting files for Department Returns and Supplier Returns (checkpoint C5).
        Schema::create('return_attachments', function (Blueprint $table) {
            $table->id();
            $table->morphs('attachable');
            $table->string('original_name', 190);
            $table->string('path', 255)->unique();
            $table->string('mime_type', 100);
            $table->unsignedInteger('size');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_attachments');
        Schema::dropIfExists('supplier_return_lines');
        Schema::dropIfExists('supplier_returns');
        Schema::table('inward_lines', fn (Blueprint $t) => $t->dropUnique('inward_lines_voucher_id_unique'));
    }
};
