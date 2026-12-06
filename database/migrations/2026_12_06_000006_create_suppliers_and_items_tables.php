<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable()->unique();
            $table->string('name', 150)->unique();
            $table->string('contact_person', 100);
            $table->string('phone', 20);
            $table->string('email', 150)->nullable();
            $table->string('address', 500);
            $table->string('gstin', 15)->nullable()->unique();
            $this->approvalColumns($table);
            $table->timestamps();
        });

        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable()->unique();
            $table->string('name', 150);
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('uom_id')->constrained()->restrictOnDelete();
            $table->decimal('min_stock', 15, 3)->default(0);
            $this->approvalColumns($table);
            $table->timestamps();

            // Duplicate prevention enforced by the database: one name per category.
            $table->unique(['category_id', 'name']);
        });

        foreach (['suppliers', 'items'] as $t) {
            DB::statement("ALTER TABLE {$t} ADD CONSTRAINT {$t}_status_check CHECK (status IN ('draft','pending_approval','approved','rejected'))");
        }
        DB::statement('ALTER TABLE items ADD CONSTRAINT items_min_stock_check CHECK (min_stock >= 0)');
    }

    private function approvalColumns(Blueprint $table): void
    {
        $table->string('status', 20)->default('draft')->index();
        $table->boolean('is_active')->default(true)->index();
        $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->timestamp('submitted_at')->nullable();
        $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->timestamp('decided_at')->nullable();
        $table->string('rejection_reason', 500)->nullable();
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
        Schema::dropIfExists('suppliers');
    }
};
