<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lets a return line prove (by composite FK) that its Outward line belongs to the chosen Outward voucher.
        Schema::table('outward_lines', function (Blueprint $table) {
            $table->unique(['outward_voucher_id', 'id'], 'outward_lines_voucher_id_unique');
        });

        Schema::create('department_returns', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable()->unique();
            $table->foreignId('outward_voucher_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete(); // copied from the Outward voucher
            $table->date('transaction_date');
            $table->string('reason', 500);
            $table->text('inspection_remarks');
            $table->string('status', 20)->default('draft')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['department_id', 'transaction_date']);
        });
        DB::statement("ALTER TABLE department_returns ADD CONSTRAINT department_returns_status_check CHECK (status IN ('draft','posted','reversed'))");

        Schema::create('department_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_return_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('outward_voucher_id');
            $table->unsignedBigInteger('outward_line_id');
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('uom_id')->constrained()->restrictOnDelete();
            $table->decimal('received_quantity', 15, 2);
            $table->decimal('accepted_quantity', 15, 2);
            $table->decimal('rejected_quantity', 15, 2);
            // Posting snapshot at the ORIGINAL Outward valuation (Admin-only).
            $table->decimal('unit_cost', 18, 6)->nullable();
            $table->decimal('return_value', 20, 6)->nullable();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['department_return_id', 'outward_line_id'], 'dept_return_lines_unique');
            $table->foreign(['outward_voucher_id', 'outward_line_id'], 'dept_return_lines_outward_fk')
                ->references(['outward_voucher_id', 'id'])->on('outward_lines')->restrictOnDelete();
            $table->index('outward_line_id');
        });
        DB::statement('ALTER TABLE department_return_lines ADD CONSTRAINT dept_return_lines_qty_check CHECK (received_quantity > 0 AND accepted_quantity >= 0 AND rejected_quantity >= 0 AND accepted_quantity + rejected_quantity = received_quantity)');
    }

    public function down(): void
    {
        Schema::dropIfExists('department_return_lines');
        Schema::dropIfExists('department_returns');
        Schema::table('outward_lines', fn (Blueprint $t) => $t->dropUnique('outward_lines_voucher_id_unique'));
    }
};
