<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('type', 64);
            $table->string('trigger_source', 64)->nullable();
            $table->string('idempotency_key', 190)->nullable()->unique();
            $table->string('topic_name', 120)->nullable();
            $table->string('title', 255)->nullable();
            $table->text('body')->nullable();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->json('payload')->nullable();
            $table->unsignedInteger('token_count')->default(0);
            $table->unsignedInteger('accepted_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->unsignedInteger('deactivated_count')->default(0);
            $table->string('status', 32)->default('pending')->index();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['type', 'created_at']);
        });

        Schema::create('notification_delivery_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notification_event_id')
                ->constrained('notification_events')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->unsignedBigInteger('user_fcm_token_id')->nullable()->index();
            $table->string('token_masked', 64)->nullable();
            $table->unsignedTinyInteger('attempt_number')->default(1);
            $table->string('fcm_message_name', 255)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('error_code', 120)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->string('status', 32)->default('pending')->index();
            $table->timestamp('attempted_at')->nullable();
            $table->timestamp('client_displayed_at')->nullable();
            $table->timestamp('client_clicked_at')->nullable();
            $table->timestamps();

            // Explicit short name: MySQL identifier limit is 64 chars.
            $table->index(['notification_event_id', 'status'], 'nda_event_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_delivery_attempts');
        Schema::dropIfExists('notification_events');
    }
};
