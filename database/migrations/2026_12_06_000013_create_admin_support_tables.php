<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        // Snapshot of deleted DRAFT vouchers (header + lines). Restoring recreates them as drafts.
        Schema::create('recycle_bin_items', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 100)->index();   // morph class of the voucher
            $table->unsignedBigInteger('original_id');
            $table->string('label', 60);                    // voucher code, e.g. OUT-0007
            $table->json('payload');
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('deleted_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recycle_bin_items');
        Schema::dropIfExists('app_settings');
    }
};
