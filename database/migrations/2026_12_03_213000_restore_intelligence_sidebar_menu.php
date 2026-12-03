<?php

use App\Enums\MenuType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/**
 * Re-add Customer Intelligence to the admin sidebar.
 * Permission `intelligence` remains administrator-scoped (not role-default).
 */
return new class extends Migration
{
    public function up(): void
    {
        Permission::firstOrCreate(
            ['name' => 'intelligence', 'guard_name' => 'sanctum'],
            ['title' => 'Customer Intelligence', 'url' => 'intelligence']
        );

        DB::table('permissions')
            ->where('name', 'intelligence')
            ->where('guard_name', 'sanctum')
            ->update([
                'title' => 'Customer Intelligence',
                'url' => 'intelligence',
            ]);

        if (!DB::table('menus')->where('url', 'intelligence')->exists()) {
            $campaigns = DB::table('menus')->where('url', 'campaigns')->where('parent', 0)->first();
            $priority = $campaigns ? ((int) $campaigns->priority + 1) : 26;

            DB::table('menus')->insert([
                'name' => 'Customer Intelligence',
                'language' => 'intelligence',
                'url' => 'intelligence',
                'icon' => 'lab lab-line-chart',
                'priority' => $priority,
                'status' => 1,
                'parent' => 0,
                'type' => MenuType::BACKEND,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('menus')->where('url', 'intelligence')->update([
                'name' => 'Customer Intelligence',
                'language' => 'intelligence',
                'icon' => 'lab lab-line-chart',
                'status' => 1,
                'parent' => 0,
                'type' => MenuType::BACKEND,
                'updated_at' => now(),
            ]);
        }

        try {
            Artisan::call('permission:cache-reset');
        } catch (\Throwable $e) {
            // best-effort
        }
    }

    public function down(): void
    {
        DB::table('menus')->where('url', 'intelligence')->delete();
    }
};
