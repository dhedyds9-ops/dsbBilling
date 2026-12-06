<?php

namespace Tests\Unit;

use App\Models\Setting;
use App\Services\Pengaturan\ConnectionSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class ConnectionSettingsRadiusTest extends TestCase
{
    use RefreshDatabase;

    public function test_radius_connection_returns_false_when_udp_port_is_closed_or_unreachable(): void
    {
        Event::fake();

        Setting::setValue('connection.radius_servers', [
            [
                'id' => 'rad-test-1',
                'name' => 'Test FreeRADIUS',
                'host' => '127.0.0.1',
                'auth_port' => 65431,
                'acct_port' => 65432,
                'shared_secret' => 'testsecret',
            ],
        ]);

        $service = app(ConnectionSettingsService::class);
        $result = $service->testRadius('rad-test-1');

        $this->assertFalse($result['success']);
        $this->assertNotEmpty($result['message']);
    }

    public function test_radius_connection_returns_false_for_unknown_connection_id(): void
    {
        $service = app(ConnectionSettingsService::class);
        $result = $service->testRadius('non-existent-id');

        $this->assertFalse($result['success']);
        $this->assertSame('Koneksi Radius tidak ditemukan.', $result['message']);
    }
}
