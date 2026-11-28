<?php

use App\Enums\MenuType;
use App\Enums\Role as EnumRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::firstOrCreate(
            ['name' => 'campaigns', 'guard_name' => 'sanctum'],
            ['title' => 'Meta Campaigns', 'url' => 'campaigns']
        );

        Role::find(EnumRole::ADMIN)?->givePermissionTo($permission);
        Role::find(EnumRole::MANAGER)?->givePermissionTo($permission);

        $existing = DB::table('menus')->where('url', 'campaigns')->first();

        $payload = [
            'name'       => 'Meta Campaigns',
            'language'   => 'campaigns',
            'url'        => 'campaigns',
            'icon'       => 'fa-brands fa-meta',
            'priority'   => 25, // under Products / Online Orders
            'status'     => 1,
            'parent'     => 0, // top-level sidebar item
            'type'       => MenuType::BACKEND,
            'updated_at' => now(),
        ];

        if ($existing) {
            DB::table('menus')->where('id', $existing->id)->update($payload);
        } else {
            DB::table('menus')->insert(array_merge($payload, [
                'created_at' => now(),
            ]));
        }

        // Keep permission title aligned with menu branding.
        DB::table('permissions')
            ->where('name', 'campaigns')
            ->where('guard_name', 'sanctum')
            ->update([
                'title' => 'Meta Campaigns',
                'url'   => 'campaigns',
            ]);

        try {
            Artisan::call('permission:cache-reset');
        } catch (\Throwable $e) {
            // best-effort
        }
    }

    public function down(): void
    {
        $promo = DB::table('menus')->where('language', 'promo')->where('parent', 0)->first();

        DB::table('menus')->where('url', 'campaigns')->update([
            'name'       => 'Campaigns',
            'icon'       => 'lab lab-line-promotion',
            'parent'     => $promo->id ?? 0,
            'priority'   => 90,
            'updated_at' => now(),
        ]);
    }
};
