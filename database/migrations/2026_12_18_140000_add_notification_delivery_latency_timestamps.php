<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_events', function (Blueprint $table) {
            $table->timestamp('queued_at')->nullable()->after('status');
            $table->timestamp('worker_started_at')->nullable()->after('queued_at');
            $table->timestamp('fcm_accepted_at')->nullable()->after('worker_started_at');
        });

        Schema::table('notification_delivery_attempts', function (Blueprint $table) {
            $table->timestamp('fcm_accepted_at')->nullable()->after('attempted_at');
            $table->timestamp('device_received_at')->nullable()->after('fcm_accepted_at');
            // notification_clicked_at is client_clicked_at (kept for backward compatibility)
        });
    }

    public function down(): void
    {
        Schema::table('notification_events', function (Blueprint $table) {
            $table->dropColumn(['queued_at', 'worker_started_at', 'fcm_accepted_at']);
        });

        Schema::table('notification_delivery_attempts', function (Blueprint $table) {
            $table->dropColumn(['fcm_accepted_at', 'device_received_at']);
        });
    }
};
