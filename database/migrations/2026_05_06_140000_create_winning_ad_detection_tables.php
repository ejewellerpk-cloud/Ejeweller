<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Prior attempt failed on long MySQL index names and may have left a partial table
        // (migration never recorded). Safe to drop & recreate before first successful run.
        Schema::dropIfExists('marketing_ad_verdicts');
        Schema::dropIfExists('marketing_ad_insight_dailies');

        Schema::create('marketing_ad_insight_dailies', function (Blueprint $table) {
            $table->id();
            $table->string('meta_ad_account_id', 64)->nullable();
            $table->string('meta_ad_id', 64);
            $table->string('meta_ad_name', 255)->nullable();
            $table->string('meta_adset_id', 64)->nullable();
            $table->string('meta_campaign_id', 64)->nullable();
            $table->string('meta_creative_id', 64)->nullable();
            $table->unsignedBigInteger('marketing_campaign_id')->nullable();
            $table->unsignedBigInteger('marketing_campaign_adset_id')->nullable();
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
            $table->string('sync_batch', 64)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->foreign('marketing_campaign_id', 'mad_ins_camp_fk')
                ->references('id')->on('marketing_campaigns')->nullOnDelete();
            $table->foreign('marketing_campaign_adset_id', 'mad_ins_adset_fk')
                ->references('id')->on('marketing_campaign_adsets')->nullOnDelete();

            $table->unique(['meta_ad_id', 'insight_date'], 'mad_ins_ad_date_uq');
            $table->index('meta_ad_account_id', 'mad_ins_acct_idx');
            $table->index('meta_ad_id', 'mad_ins_ad_idx');
            $table->index('meta_adset_id', 'mad_ins_adset_idx');
            $table->index('meta_campaign_id', 'mad_ins_mcamp_idx');
            $table->index('sync_batch', 'mad_ins_batch_idx');
            $table->index(['marketing_campaign_id', 'insight_date'], 'mad_ins_camp_date_idx');
        });

        Schema::create('marketing_ad_verdicts', function (Blueprint $table) {
            $table->id();
            $table->string('meta_ad_id', 64);
            $table->string('meta_ad_name', 255)->nullable();
            $table->string('meta_adset_id', 64)->nullable();
            $table->string('meta_campaign_id', 64)->nullable();
            $table->unsignedBigInteger('marketing_campaign_id')->nullable();
            $table->unsignedBigInteger('marketing_campaign_adset_id')->nullable();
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

            $table->foreign('marketing_campaign_id', 'mad_ver_camp_fk')
                ->references('id')->on('marketing_campaigns')->nullOnDelete();
            $table->foreign('marketing_campaign_adset_id', 'mad_ver_adset_fk')
                ->references('id')->on('marketing_campaign_adsets')->nullOnDelete();

            $table->unique(['meta_ad_id', 'window'], 'mad_ver_ad_win_uq');
            $table->index('meta_ad_id', 'mad_ver_ad_idx');
            $table->index('meta_adset_id', 'mad_ver_adset_idx');
            $table->index('meta_campaign_id', 'mad_ver_mcamp_idx');
            $table->index(['status', 'window'], 'mad_ver_status_win_idx');
            $table->index(['recommendation_status', 'recommendation'], 'mad_ver_rec_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_ad_verdicts');
        Schema::dropIfExists('marketing_ad_insight_dailies');
    }
};
