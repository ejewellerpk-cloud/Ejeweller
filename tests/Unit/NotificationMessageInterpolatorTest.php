<?php

namespace Tests\Unit;

use App\Services\NotificationMessageInterpolator;
use PHPUnit\Framework\TestCase;

class NotificationMessageInterpolatorTest extends TestCase
{
    public function test_interpolates_order_placeholders_preserving_urdu_text(): void
    {
        $msg = 'آپ کا آرڈر #{ORDER_ID} تیار ہے۔ Order {order_id} ready.';
        $out = NotificationMessageInterpolator::interpolate($msg, [
            'ORDER_ID' => 42,
            'order_id' => 42,
        ]);
        $this->assertStringContainsString('42', $out);
        $this->assertStringNotContainsString('{ORDER_ID}', $out);
        $this->assertStringContainsString('آپ کا آرڈر', $out);
    }

    public function test_interpolates_tracking(): void
    {
        $out = NotificationMessageInterpolator::interpolate(
            'Track {TRACKING} / {tracking_number}',
            ['TRACKING' => 'PEX123', 'tracking_number' => 'PEX123']
        );
        $this->assertSame('Track PEX123 / PEX123', $out);
    }
}
