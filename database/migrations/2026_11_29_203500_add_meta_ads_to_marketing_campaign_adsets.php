<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketing_campaign_adsets')) {
            return;
        }

        Schema::table('marketing_campaign_adsets', function (Blueprint $table) {
            if (! Schema::hasColumn('marketing_campaign_adsets', 'meta_ads')) {
                $table->json('meta_ads')->nullable()->after('meta_effective_status');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('marketing_campaign_adsets')) {
            return;
        }

        Schema::table('marketing_campaign_adsets', function (Blueprint $table) {
            if (Schema::hasColumn('marketing_campaign_adsets', 'meta_ads')) {
                $table->dropColumn('meta_ads');
            }
        });
    }
};
