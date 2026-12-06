<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('return_and_refunds', function (Blueprint $table) {
            if (!Schema::hasColumn('return_and_refunds', 'source')) {
                $table->string('source', 32)->default('customer')->after('status');
            }
            if (!Schema::hasColumn('return_and_refunds', 'stock_restored')) {
                $table->boolean('stock_restored')->default(false)->after('source');
            }
            if (!Schema::hasColumn('return_and_refunds', 'wallet_credited')) {
                $table->boolean('wallet_credited')->default(false)->after('stock_restored');
            }
            if (!Schema::hasColumn('return_and_refunds', 'fulfilled_at')) {
                $table->timestamp('fulfilled_at')->nullable()->after('wallet_credited');
            }
        });

        // System reasons for admin / PostEx auto returns
        $now = now();
        foreach ([
            ['title' => 'PostEx / Courier return', 'status' => 5],
            ['title' => 'Admin manual return', 'status' => 5],
        ] as $row) {
            $exists = DB::table('return_reasons')->where('title', $row['title'])->exists();
            if (!$exists) {
                DB::table('return_reasons')->insert([
                    'title'      => $row['title'],
                    'status'     => $row['status'],
                    'details'    => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('return_and_refunds', function (Blueprint $table) {
            foreach (['fulfilled_at', 'wallet_credited', 'stock_restored', 'source'] as $col) {
                if (Schema::hasColumn('return_and_refunds', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
