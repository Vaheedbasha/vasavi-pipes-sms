<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_verifications', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable()->unique();
            $table->date('count_date');
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete(); // approver / rejecter
            $table->timestamp('decided_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE stock_verifications ADD CONSTRAINT stock_verifications_status_check CHECK (status IN ('draft','pending_approval','posted','rejected'))");

        Schema::create('stock_verification_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_verification_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('uom_id')->constrained()->restrictOnDelete();
            $table->decimal('counted_quantity', 15, 2);
            $table->string('reason', 500)->nullable(); // required whenever the count differs from the system
            // Snapshot taken at submission
            $table->decimal('system_quantity', 15, 2)->nullable();
            $table->decimal('variance', 15, 2)->nullable();
            // Adjustment result written at approval (value is Admin-only)
            $table->decimal('adjustment_value', 20, 6)->nullable();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['stock_verification_id', 'item_id'], 'stock_verification_lines_unique');
        });
        DB::statement('ALTER TABLE stock_verification_lines ADD CONSTRAINT stock_verification_lines_qty_check CHECK (counted_quantity >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_verification_lines');
        Schema::dropIfExists('stock_verifications');
    }
};
