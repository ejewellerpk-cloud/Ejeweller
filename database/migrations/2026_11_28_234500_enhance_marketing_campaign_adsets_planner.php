<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('marketing_campaign_adsets')) {
            Schema::table('marketing_campaign_adsets', function (Blueprint $table) {
                if (!Schema::hasColumn('marketing_campaign_adsets', 'is_draft')) {
                    $table->boolean('is_draft')->default(true)->after('status');
                }
                if (!Schema::hasColumn('marketing_campaign_adsets', 'targeting')) {
                    $table->json('targeting')->nullable()->after('budget_reason');
                }
                if (!Schema::hasColumn('marketing_campaign_adsets', 'sort_order')) {
                    $table->unsignedInteger('sort_order')->default(0)->after('targeting');
                }
            });
        }

        if (!Schema::hasTable('marketing_campaign_adset_product')) {
            Schema::create('marketing_campaign_adset_product', function (Blueprint $table) {
                $table->id();
                // Short FK names — MySQL identifier limit is 64 chars.
                $table->unsignedBigInteger('marketing_campaign_adset_id');
                $table->unsignedBigInteger('product_id');
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->foreign('marketing_campaign_adset_id', 'mcap_adset_fk')
                    ->references('id')
                    ->on('marketing_campaign_adsets')
                    ->cascadeOnDelete();
                $table->foreign('product_id', 'mcap_product_fk')
                    ->references('id')
                    ->on('products')
                    ->cascadeOnDelete();
                $table->unique(['marketing_campaign_adset_id', 'product_id'], 'mcap_adset_product_unique');
            });
        }

        // Backfill pivot from legacy product_id
        if (Schema::hasTable('marketing_campaign_adset_product') && Schema::hasTable('marketing_campaign_adsets')) {
            $rows = DB::table('marketing_campaign_adsets')
                ->whereNotNull('product_id')
                ->get(['id', 'product_id']);
            foreach ($rows as $row) {
                $exists = DB::table('marketing_campaign_adset_product')
                    ->where('marketing_campaign_adset_id', $row->id)
                    ->where('product_id', $row->product_id)
                    ->exists();
                if (!$exists) {
                    DB::table('marketing_campaign_adset_product')->insert([
                        'marketing_campaign_adset_id' => $row->id,
                        'product_id' => $row->product_id,
                        'sort_order' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            if (Schema::hasColumn('marketing_campaign_adsets', 'is_draft')) {
                DB::table('marketing_campaign_adsets')
                    ->whereNotNull('external_adset_id')
                    ->update(['is_draft' => false]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_campaign_adset_product');

        if (Schema::hasTable('marketing_campaign_adsets')) {
            Schema::table('marketing_campaign_adsets', function (Blueprint $table) {
                if (Schema::hasColumn('marketing_campaign_adsets', 'sort_order')) {
                    $table->dropColumn('sort_order');
                }
                if (Schema::hasColumn('marketing_campaign_adsets', 'targeting')) {
                    $table->dropColumn('targeting');
                }
                if (Schema::hasColumn('marketing_campaign_adsets', 'is_draft')) {
                    $table->dropColumn('is_draft');
                }
            });
        }
    }
};
