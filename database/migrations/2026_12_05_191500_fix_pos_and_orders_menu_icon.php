<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Root cause: menus / fallbacks used "lab lab-pos", but Iconly only ships ".lab-line-pos".
 * That left the Pos & Orders sidebar parent with a blank icon.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('menus')
            ->where(function ($q) {
                $q->where('language', 'pos_and_orders')
                    ->orWhere('name', 'Pos & Orders')
                    ->orWhere('name', 'POS & Orders');
            })
            ->update([
                'icon' => 'lab lab-line-pos',
                'updated_at' => now(),
            ]);

        // Any leftover broken glyph class from older seed/migrations.
        DB::table('menus')
            ->where('icon', 'lab lab-pos')
            ->orWhere('icon', 'lab-pos')
            ->update([
                'icon' => 'lab lab-line-pos',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('menus')
            ->where('language', 'pos_and_orders')
            ->update([
                'icon' => 'lab lab-pos',
                'updated_at' => now(),
            ]);
    }
};
