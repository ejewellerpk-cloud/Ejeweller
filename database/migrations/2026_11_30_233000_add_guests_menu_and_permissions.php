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
            ['name' => 'guests', 'title' => 'Guests', 'url' => 'guests'],
            ['name' => 'guests_edit', 'title' => 'Guests Edit', 'url' => 'guests/edit'],
            ['name' => 'guests_delete', 'title' => 'Guests Delete', 'url' => 'guests/delete'],
            ['name' => 'guests_show', 'title' => 'Guests Show', 'url' => 'guests/show'],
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

        $usersParent = DB::table('menus')
            ->where('language', 'users')
            ->where('url', '#')
            ->first();

        if ($usersParent && !DB::table('menus')->where('url', 'guests')->exists()) {
            $customers = DB::table('menus')
                ->where('url', 'customers')
                ->where('parent', $usersParent->id)
                ->first();

            DB::table('menus')->insert([
                'name'       => 'Guests',
                'language'   => 'guests',
                'url'        => 'guests',
                'icon'       => 'lab lab-line-user',
                'priority'   => $customers ? ((int) $customers->priority) : 100,
                'status'     => 1,
                'parent'     => $usersParent->id,
                'type'       => MenuType::BACKEND,
                'created_at' => now(),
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
        DB::table('menus')->where('url', 'guests')->delete();

        $names = ['guests', 'guests_edit', 'guests_delete', 'guests_show'];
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
