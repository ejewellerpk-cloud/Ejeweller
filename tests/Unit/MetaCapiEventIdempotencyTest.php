<?php

namespace Tests\Unit;

use App\Models\MetaCapiEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MetaCapiEventIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_unique_event_name_and_event_id(): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('meta_capi_events')) {
            $this->markTestSkipped('meta_capi_events table not migrated in this environment');
        }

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
