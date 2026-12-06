<?php

namespace Tests\Unit;

use App\Services\ISP\Accounting\RadiusTimestampNormalizer;
use Tests\TestCase;

class RadiusTimestampNormalizerTest extends TestCase
{
    public function test_naive_radius_timestamp_uses_application_timezone(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);

        $timestamp = app(RadiusTimestampNormalizer::class)->parse('2026-12-03 02:01:00');

        $this->assertNotNull($timestamp);
        $this->assertSame('Asia/Jakarta', $timestamp->timezoneName);
        $this->assertSame('2026-12-03 02:01:00', $timestamp->format('Y-m-d H:i:s'));
    }

    public function test_utc_timestamp_is_converted_to_application_timezone(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);

        $timestamp = app(RadiusTimestampNormalizer::class)->parse('2026-12-03T02:01:00+00:00');

        $this->assertNotNull($timestamp);
        $this->assertSame('2026-12-03 09:01:00', $timestamp->format('Y-m-d H:i:s'));
    }

    public function test_unix_timestamp_is_returned_in_application_timezone(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);

        $timestamp = app(RadiusTimestampNormalizer::class)->parse('1796263260');

        $this->assertNotNull($timestamp);
        $this->assertSame('Asia/Jakarta', $timestamp->timezoneName);
        $this->assertSame('2026-12-03 09:01:00', $timestamp->format('Y-m-d H:i:s'));
    }
}
