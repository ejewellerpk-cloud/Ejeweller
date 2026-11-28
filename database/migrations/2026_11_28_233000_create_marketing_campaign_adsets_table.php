<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('marketing_campaign_adsets')) {
            return;
        }

        Schema::create('marketing_campaign_adsets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketing_campaign_id')->constrained('marketing_campaigns')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('name');
            $table->string('external_adset_id', 64)->nullable()->index();
            $table->string('external_ad_id', 64)->nullable()->index();
            $table->string('external_creative_id', 64)->nullable();
            $table->string('status', 16)->default('PAUSED'); // PAUSED | ACTIVE
            $table->string('meta_effective_status', 32)->nullable();
            $table->decimal('daily_budget', 14, 2)->default(0);
            $table->decimal('selling_price', 14, 2)->default(0);
            $table->decimal('discount_percent', 8, 2)->default(0);
            $table->decimal('effective_price', 14, 2)->default(0);
            $table->decimal('buying_price', 14, 2)->default(0);
            $table->decimal('shipping_cost', 14, 2)->default(0);
            $table->decimal('margin', 14, 2)->default(0);
            $table->decimal('max_cpa', 14, 2)->default(0);
            $table->unsignedTinyInteger('margin_share_pct')->default(35);
            $table->text('budget_reason')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->index(['marketing_campaign_id', 'product_id']);
            $table->index(['marketing_campaign_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_campaign_adsets');
    }
};
