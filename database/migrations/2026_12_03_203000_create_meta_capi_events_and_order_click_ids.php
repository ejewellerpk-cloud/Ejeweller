<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('meta_capi_events')) {
            Schema::create('meta_capi_events', function (Blueprint $table) {
                $table->id();
                $table->string('event_name', 64);
                $table->string('event_id', 120);
                $table->string('action_source', 32)->default('website');
                $table->unsignedBigInteger('order_id')->nullable()->index();
                $table->string('status', 20)->default('pending')->index(); // pending|processing|delivered|failed
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->json('payload')->nullable();
                $table->string('last_error', 500)->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamps();

                $table->unique(['event_name', 'event_id'], 'meta_capi_events_name_id_unique');
            });
        }

        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (!Schema::hasColumn('orders', 'meta_fbp')) {
                    $table->string('meta_fbp', 255)->nullable()->after('note');
                }
                if (!Schema::hasColumn('orders', 'meta_fbc')) {
                    $table->string('meta_fbc', 255)->nullable()->after('meta_fbp');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (Schema::hasColumn('orders', 'meta_fbc')) {
                    $table->dropColumn('meta_fbc');
                }
                if (Schema::hasColumn('orders', 'meta_fbp')) {
                    $table->dropColumn('meta_fbp');
                }
            });
        }

        Schema::dropIfExists('meta_capi_events');
    }
};
