<?php

namespace Tests\Unit;

use App\Services\FcmTokenMask;
use PHPUnit\Framework\TestCase;

class FcmTokenMaskTest extends TestCase
{
    public function test_masks_long_token(): void
    {
        $token = 'abcdefghijklmnop1234567890';
        $masked = FcmTokenMask::mask($token);
        $this->assertStringStartsWith('abcdefgh', $masked);
        $this->assertStringEndsWith('7890', $masked);
        $this->assertStringNotContainsString('ijklmnop', $masked);
    }

    public function test_empty_token(): void
    {
        $this->assertSame('', FcmTokenMask::mask(''));
    }
}
