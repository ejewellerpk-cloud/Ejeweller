<?php

namespace Tests\Unit;

use App\Services\FirebaseService;
use PHPUnit\Framework\TestCase;

class FirebaseServiceClassifyTest extends TestCase
{
    public function test_classifies_errors(): void
    {
        $svc = new FirebaseService();
        $this->assertSame('unregistered', $svc->classifyTokenError('UNREGISTERED: gone'));
        $this->assertSame('sender_mismatch', $svc->classifyTokenError('SENDER_ID_MISMATCH: bad'));
        $this->assertSame('transient', $svc->classifyTokenError('UNAVAILABLE: try again'));
        $this->assertSame('transient', $svc->classifyTokenError('QUOTA_EXCEEDED: slow down'));
        $this->assertSame('config', $svc->classifyTokenError('NOT_FOUND: project'));
        $this->assertSame('permanent', $svc->classifyTokenError('INVALID_ARGUMENT: payload'));
    }
}
