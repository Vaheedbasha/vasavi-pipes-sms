<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable()->unique(); // system-generated after insert
            $table->string('name', 100)->unique();
            $table->string('description', 255)->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE categories ADD CONSTRAINT categories_status_check CHECK (status IN ('draft','pending_approval','approved','rejected'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
