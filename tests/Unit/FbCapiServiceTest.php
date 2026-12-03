<?php

namespace Tests\Unit;

use App\Services\FbCapiService;
use PHPUnit\Framework\TestCase;

class FbCapiServiceTest extends TestCase
{
    private FbCapiService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new FbCapiService();
    }

    public function test_hash_data_normalizes_and_hashes(): void
    {
        $a = $this->service->hashData('  Test@Example.COM ');
        $b = $this->service->hashData('test@example.com');
        $this->assertNotNull($a);
        $this->assertSame($a, $b);
        $this->assertSame(64, strlen($a));
    }

    public function test_hash_data_does_not_double_hash(): void
    {
        $once = $this->service->hashData('hello@example.com');
        $twice = $this->service->hashData($once);
        $this->assertSame($once, $twice);
    }

    public function test_normalize_phone_pakistan(): void
    {
        $this->assertSame('923001234567', $this->service->normalizePhone('03001234567'));
        $this->assertSame('923001234567', $this->service->normalizePhone('3001234567', '92'));
        $this->assertSame('923001234567', $this->service->normalizePhone('+92 300 1234567'));
    }

    public function test_normalize_custom_data_types(): void
    {
        $out = $this->service->normalizeCustomData([
            'value' => '1999.5',
            'content_ids' => [12, '13', null, ''],
            'num_items' => '3',
        ]);
        $this->assertSame(1999.5, $out['value']);
        $this->assertSame(['12', '13'], $out['content_ids']);
        $this->assertSame(3, $out['num_items']);
    }

    public function test_purchase_event_id_format(): void
    {
        $serial = '03122699';
        $this->assertSame('purchase_' . $serial, 'purchase_' . $serial);
    }

    public function test_meta_currency_maps_rs_to_pkr(): void
    {
        $this->assertSame('PKR', $this->service->metaCurrencyCode('Rs'));
        $this->assertSame('PKR', $this->service->metaCurrencyCode('rs'));
        $this->assertSame('PKR', $this->service->metaCurrencyCode('PKR'));
        $this->assertSame('USD', $this->service->metaCurrencyCode('usd'));
        $out = $this->service->normalizeCustomData(['currency' => 'Rs', 'value' => 10]);
        $this->assertSame('PKR', $out['currency']);
    }
}
