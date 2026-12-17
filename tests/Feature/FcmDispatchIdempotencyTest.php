<?php

namespace Tests\Feature;

use App\Models\NotificationEvent;
use App\Services\FcmNotificationDispatcher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FcmDispatchIdempotencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('notification_delivery_attempts');
        Schema::dropIfExists('notification_events');

        Schema::create('notification_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('type', 64);
            $table->string('trigger_source', 64)->nullable();
            $table->string('idempotency_key', 190)->nullable()->unique();
            $table->string('topic_name', 120)->nullable();
            $table->string('title', 255)->nullable();
            $table->text('body')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->json('payload')->nullable();
            $table->unsignedInteger('token_count')->default(0);
            $table->unsignedInteger('accepted_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->unsignedInteger('deactivated_count')->default(0);
            $table->string('status', 32)->default('pending');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notification_delivery_attempts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('notification_event_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('user_fcm_token_id')->nullable();
            $table->string('token_masked', 64)->nullable();
            $table->unsignedTinyInteger('attempt_number')->default(1);
            $table->string('fcm_message_name', 255)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('error_code', 120)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->string('status', 32)->default('pending');
            $table->timestamp('attempted_at')->nullable();
            $table->timestamp('client_displayed_at')->nullable();
            $table->timestamp('client_clicked_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_idempotency_key_prevents_duplicate_events(): void
    {
        $dispatcher = app(FcmNotificationDispatcher::class);
        $payload = (object) [
            'title' => 'Test',
            'description' => 'Body',
            'order_id' => 99,
        ];

        $key = 'order:99:status:1:pending';
        $first = $dispatcher->dispatchAsync(
            $payload,
            [],
            'Order Notification',
            'order_status',
            'test',
            $key,
            ['order_id' => 99, 'audience' => 'customer']
        );

        $second = $dispatcher->dispatchAsync(
            $payload,
            [],
            'Order Notification',
            'order_status',
            'test',
            $key,
            ['order_id' => 99, 'audience' => 'customer']
        );

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, NotificationEvent::where('idempotency_key', $key)->count());
    }
}
