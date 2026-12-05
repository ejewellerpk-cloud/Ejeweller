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
        $permissions = [
            ['name' => 'mixtures', 'title' => 'Mixtures', 'url' => 'mixtures'],
            ['name' => 'mixtures_create', 'title' => 'Mixtures Create', 'url' => 'mixtures/create'],
            ['name' => 'mixtures_edit', 'title' => 'Mixtures Edit', 'url' => 'mixtures/edit'],
            ['name' => 'mixtures_delete', 'title' => 'Mixtures Delete', 'url' => 'mixtures/delete'],
            ['name' => 'mixtures_show', 'title' => 'Mixtures Show', 'url' => 'mixtures/show'],
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(
                ['name' => $permission['name'], 'guard_name' => 'sanctum'],
                [
                    'title' => $permission['title'],
                    'url'   => $permission['url'],
                ]
            );
        }

        $names = array_column($permissions, 'name');
        Role::find(EnumRole::ADMIN)?->givePermissionTo($names);
        Role::find(EnumRole::MANAGER)?->givePermissionTo($names);

        $promoParent = DB::table('menus')
            ->where('language', 'promo')
            ->first();

        if ($promoParent && !DB::table('menus')->where('url', 'mixtures')->exists()) {
            DB::table('menus')->insert([
                'name'       => 'Mixtures',
                'language'   => 'mixtures',
                'url'        => 'mixtures',
                'icon'       => 'lab lab-line-promotion',
                'priority'   => 102,
                'status'     => 1,
                'parent'     => $promoParent->id,
                'type'       => MenuType::BACKEND,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        try {
            Artisan::call('permission:cache-reset');
        } catch (\Throwable $e) {
            //
        }
    }

    public function down(): void
    {
        DB::table('menus')->where('url', 'mixtures')->delete();

        $names = ['mixtures', 'mixtures_create', 'mixtures_edit', 'mixtures_delete', 'mixtures_show'];
        $permissionIds = Permission::query()->whereIn('name', $names)->pluck('id');

        if ($permissionIds->isNotEmpty()) {
            DB::table('role_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
            Permission::query()->whereIn('id', $permissionIds)->delete();
        }

        try {
            Artisan::call('permission:cache-reset');
        } catch (\Throwable $e) {
            //
        }
    }
};
