<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('slug', 60)->unique();
            $table->string('description', 255)->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('access_role_permissions', function (Blueprint $table) {
            $table->foreignId('access_role_id')->constrained('access_roles')->cascadeOnDelete();
            $table->string('permission', 60);
            $table->primary(['access_role_id', 'permission']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('access_role_id')->nullable()->after('role')->constrained('access_roles')->restrictOnDelete();
        });

        // The two built-in roles. Admin holds everything implicitly (no rows); Stores Operator starts with today's access.
        $now = now();
        $adminId = DB::table('access_roles')->insertGetId(['name' => 'Admin', 'slug' => 'admin', 'description' => 'Full access to everything, including Users, Roles, Settings and the Audit Trail. Cannot be changed.', 'is_system' => true, 'created_at' => $now, 'updated_at' => $now]);
        $operatorId = DB::table('access_roles')->insertGetId(['name' => 'Stores Operator', 'slug' => 'stores_operator', 'description' => 'Daily stores work: Inward, Outward, Opening Stock and quantity reports.', 'is_system' => true, 'created_at' => $now, 'updated_at' => $now]);

        DB::table('access_role_permissions')->insert(array_map(
            fn ($p) => ['access_role_id' => $operatorId, 'permission' => $p],
            Permissions::storesOperatorDefaults(),
        ));

        DB::table('users')->where('role', 'admin')->update(['access_role_id' => $adminId]);
        DB::table('users')->where('role', 'stores_operator')->update(['access_role_id' => $operatorId]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('access_role_id');
        });
        Schema::dropIfExists('access_role_permissions');
        Schema::dropIfExists('access_roles');
    }
};
