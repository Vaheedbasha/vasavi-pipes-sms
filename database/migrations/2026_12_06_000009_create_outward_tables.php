<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outward_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable()->unique(); // voucher number
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->date('transaction_date');
            $table->string('requested_by', 100); // manual text: there is no Employee master
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete(); // = Issued By
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['department_id', 'transaction_date']);
        });
        DB::statement("ALTER TABLE outward_vouchers ADD CONSTRAINT outward_vouchers_status_check CHECK (status IN ('draft','posted','reversed'))");

        Schema::create('outward_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outward_voucher_id')->constrained()->cascadeOnDelete();
            // Denormalised copy of the voucher's department so the database itself can enforce that
            // a selected Machine belongs to that Department (composite FK below).
            $table->unsignedBigInteger('department_id');
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('uom_id')->constrained()->restrictOnDelete(); // snapshot of the item's fixed UOM
            $table->unsignedBigInteger('machine_id')->nullable(); // optional; NULL => "Machine Not Specified" in reports
            $table->decimal('quantity', 15, 2);
            // Issue-time valuation snapshot, written once at posting (never recalculated).
            $table->decimal('unit_cost', 18, 6)->nullable();
            $table->decimal('issue_value', 20, 6)->nullable();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->timestamps();

            $table->foreign('department_id')->references('id')->on('departments')->restrictOnDelete();
            $table->foreign(['department_id', 'machine_id'], 'outward_lines_dept_machine_fk')
                ->references(['department_id', 'machine_id'])->on('department_machine')->restrictOnDelete();
            $table->index('machine_id');
        });
        DB::statement('ALTER TABLE outward_lines ADD CONSTRAINT outward_lines_qty_check CHECK (quantity > 0)');

        Schema::create('outward_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outward_voucher_id')->constrained()->cascadeOnDelete();
            $table->string('original_name', 190);
            $table->string('path', 255)->unique(); // random name on the private disk
            $table->string('mime_type', 100);
            $table->unsignedInteger('size');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outward_attachments');
        Schema::dropIfExists('outward_lines');
        Schema::dropIfExists('outward_vouchers');
    }
};
