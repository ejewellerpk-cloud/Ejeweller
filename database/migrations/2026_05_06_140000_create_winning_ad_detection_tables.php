<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('marketing_ad_insight_dailies')) {
            Schema::create('marketing_ad_insight_dailies', function (Blueprint $table) {
                $table->id();
                $table->string('meta_ad_account_id', 64)->nullable()->index();
                $table->string('meta_ad_id', 64)->index();
                $table->string('meta_ad_name', 255)->nullable();
                $table->string('meta_adset_id', 64)->nullable()->index();
                $table->string('meta_campaign_id', 64)->nullable()->index();
                $table->string('meta_creative_id', 64)->nullable();
                $table->foreignId('marketing_campaign_id')->nullable()->constrained('marketing_campaigns')->nullOnDelete();
                $table->foreignId('marketing_campaign_adset_id')->nullable()->constrained('marketing_campaign_adsets')->nullOnDelete();
                $table->date('insight_date');
                $table->decimal('spend', 14, 4)->default(0);
                $table->unsignedBigInteger('impressions')->default(0);
                $table->unsignedBigInteger('reach')->nullable();
                $table->decimal('frequency', 10, 4)->nullable();
                $table->unsignedBigInteger('clicks')->default(0);
                $table->unsignedBigInteger('inline_link_clicks')->nullable();
                $table->decimal('ctr', 12, 6)->nullable();
                $table->decimal('cpc', 14, 4)->nullable();
                $table->decimal('cpm', 14, 4)->nullable();
                $table->unsignedInteger('purchases')->default(0);
                $table->decimal('purchase_value', 14, 4)->default(0);
                $table->decimal('meta_roas', 12, 4)->nullable();
                $table->decimal('meta_cpa', 14, 4)->nullable();
                $table->unsignedInteger('store_orders')->nullable();
                $table->decimal('store_revenue', 14, 4)->nullable();
                $table->decimal('store_roas', 12, 4)->nullable();
                $table->string('currency', 8)->default('PKR');
                $table->string('sync_batch', 64)->nullable()->index();
                $table->timestamp('synced_at')->nullable();
                $table->timestamps();

                $table->unique(['meta_ad_id', 'insight_date'], 'mad_insight_ad_date_uq');
                $table->index(['marketing_campaign_id', 'insight_date']);
            });
        }

        if (!Schema::hasTable('marketing_ad_verdicts')) {
            Schema::create('marketing_ad_verdicts', function (Blueprint $table) {
                $table->id();
                $table->string('meta_ad_id', 64)->index();
                $table->string('meta_ad_name', 255)->nullable();
                $table->string('meta_adset_id', 64)->nullable()->index();
                $table->string('meta_campaign_id', 64)->nullable()->index();
                $table->foreignId('marketing_campaign_id')->nullable()->constrained('marketing_campaigns')->nullOnDelete();
                $table->foreignId('marketing_campaign_adset_id')->nullable()->constrained('marketing_campaign_adsets')->nullOnDelete();
                $table->string('window', 8)->default('7d');
                $table->string('status', 16)->default('testing');
                $table->decimal('confidence', 8, 4)->nullable();
                $table->decimal('spend', 14, 4)->default(0);
                $table->unsignedBigInteger('impressions')->default(0);
                $table->unsignedBigInteger('clicks')->default(0);
                $table->unsignedInteger('purchases')->default(0);
                $table->decimal('purchase_value', 14, 4)->default(0);
                $table->decimal('meta_roas', 12, 4)->nullable();
                $table->decimal('meta_cpa', 14, 4)->nullable();
                $table->decimal('store_roas', 12, 4)->nullable();
                $table->decimal('ctr', 12, 6)->nullable();
                $table->decimal('frequency', 10, 4)->nullable();
                $table->decimal('account_median_roas', 12, 4)->nullable();
                $table->json('reasons')->nullable();
                $table->json('scores')->nullable();
                $table->string('recommendation', 32)->nullable();
                $table->string('recommendation_status', 16)->default('open');
                $table->timestamp('synced_at')->nullable();
                $table->timestamp('computed_at')->nullable();
                $table->timestamps();

                $table->unique(['meta_ad_id', 'window'], 'mad_verdict_ad_window_uq');
                $table->index(['status', 'window']);
                $table->index(['recommendation_status', 'recommendation']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_ad_verdicts');
        Schema::dropIfExists('marketing_ad_insight_dailies');
    }
};
