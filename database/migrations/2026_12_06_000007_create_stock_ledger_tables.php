<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Precision policy (owner-confirmed): quantities 2 dp, money 2 dp; unit cost / WAC and
        // running stock value keep 6 dp internally so repeated rounding cannot drift.
        DB::statement('ALTER TABLE items DROP CONSTRAINT items_min_stock_check');
        DB::statement('ALTER TABLE items MODIFY min_stock DECIMAL(15,2) NOT NULL DEFAULT 0');
        DB::statement('ALTER TABLE items ADD CONSTRAINT items_min_stock_check CHECK (min_stock >= 0)');

        Schema::create('item_balances', function (Blueprint $table) {
            $table->foreignId('item_id')->primary()->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 2)->default(0);
            $table->decimal('stock_value', 20, 6)->default(0);
            $table->decimal('wac', 18, 6)->default(0);
            $table->unsignedBigInteger('last_movement_id')->nullable();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE item_balances ADD CONSTRAINT item_balances_qty_check CHECK (quantity >= 0)');
        DB::statement('ALTER TABLE item_balances ADD CONSTRAINT item_balances_value_check CHECK (stock_value >= 0)');

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->string('movement_type', 30)->index();
            $table->string('source_type', 100);
            $table->unsignedBigInteger('source_id');
            $table->date('transaction_date')->index();
            $table->timestamp('entered_at')->useCurrent(); // actual system-entry timestamp
            $table->decimal('quantity_in', 15, 2)->default(0);
            $table->decimal('quantity_out', 15, 2)->default(0);
            $table->decimal('balance_after', 15, 2);
            $table->decimal('unit_cost', 18, 6)->default(0);
            $table->decimal('value_change', 20, 6)->default(0); // signed
            $table->decimal('value_after', 20, 6)->default(0);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('reverses_movement_id')->nullable()->unique();
            $table->string('reason', 500)->nullable();

            $table->index(['item_id', 'id']);
            $table->index(['source_type', 'source_id']);
            $table->foreign('reverses_movement_id')->references('id')->on('stock_movements')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_direction_check CHECK ((quantity_in > 0 AND quantity_out = 0) OR (quantity_in = 0 AND quantity_out > 0))');
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_balance_check CHECK (balance_after >= 0)');

        Schema::create('opening_stocks', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable()->unique();
            $table->date('transaction_date');
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE opening_stocks ADD CONSTRAINT opening_stocks_status_check CHECK (status IN ('draft','posted','reversed'))");

        Schema::create('opening_stock_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opening_stock_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 2);
            $table->decimal('total_value', 15, 2);
            $table->decimal('unit_cost', 18, 6)->nullable(); // derived at posting
            $table->timestamps();

            $table->unique(['opening_stock_id', 'item_id']);
        });
        DB::statement('ALTER TABLE opening_stock_lines ADD CONSTRAINT opening_stock_lines_qty_check CHECK (quantity > 0)');
        DB::statement('ALTER TABLE opening_stock_lines ADD CONSTRAINT opening_stock_lines_value_check CHECK (total_value >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('opening_stock_lines');
        Schema::dropIfExists('opening_stocks');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('item_balances');
    }
};
