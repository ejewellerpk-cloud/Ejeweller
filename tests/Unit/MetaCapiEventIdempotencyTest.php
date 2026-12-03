<?php

namespace Tests\Unit;

use App\Models\MetaCapiEvent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Avoid RefreshDatabase: full migrate:fresh fails on sqlite because some
 * analytics migrations use MySQL-only SHOW INDEX syntax.
 */
class MetaCapiEventIdempotencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('meta_capi_events');
        Schema::create('meta_capi_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_name', 64);
            $table->string('event_id', 100);
            $table->string('action_source', 32)->default('website');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('status', 32)->default(MetaCapiEvent::STATUS_PENDING);
            $table->unsignedInteger('attempts')->default(0);
            $table->json('payload')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->unique(['event_name', 'event_id'], 'meta_capi_events_name_id_unique');
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('meta_capi_events');
        parent::tearDown();
    }

    public function test_unique_event_name_and_event_id(): void
    {
        MetaCapiEvent::create([
            'event_name' => 'Purchase',
            'event_id' => 'purchase_TEST1',
            'action_source' => 'website',
            'status' => MetaCapiEvent::STATUS_DELIVERED,
            'payload' => ['ok' => true],
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        MetaCapiEvent::create([
            'event_name' => 'Purchase',
            'event_id' => 'purchase_TEST1',
            'action_source' => 'website',
            'status' => MetaCapiEvent::STATUS_PENDING,
            'payload' => ['ok' => false],
        ]);
    }
}
