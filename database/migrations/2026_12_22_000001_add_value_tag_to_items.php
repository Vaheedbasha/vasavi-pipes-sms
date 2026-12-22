<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nullable so items entered before the tag existed keep working; the item form requires it from now on.
        Schema::table('items', function (Blueprint $table) {
            $table->string('value_tag', 10)->nullable()->after('min_stock');
        });
        DB::statement("ALTER TABLE items ADD CONSTRAINT items_value_tag_check CHECK (value_tag IS NULL OR value_tag IN ('high', 'medium', 'low'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE items DROP CONSTRAINT items_value_tag_check');
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn('value_tag');
        });
    }
};
