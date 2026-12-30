<?php

declare(strict_types=1);

namespace Tests\Feature\WhatsApp;

use App\Models\Setting;
use App\Services\Notifications\WhatsApp\Drivers\AlijayaWaDriver;
use App\Services\Notifications\WhatsApp\Exceptions\WaGatewayException;
use App\Services\Notifications\WhatsApp\WaGatewayRegistry;
use App\Services\Notifications\WhatsApp\ValueObjects\WaOutgoingMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Menguji driver WA Gateway self-hosted (alijayanet/wa-gateway):
 * kirim teks/media, parsing webhook masuk, health, dan pemilihan driver di registry.
 */
class AlijayaWaDriverTest extends TestCase
{
    use RefreshDatabase;

    private function driver(array $overrides = []): AlijayaWaDriver
    {
        return (new AlijayaWaDriver())->withConfig(array_merge([
            'api_base_url' => 'https://wa.example.com',
            'api_token' => 'testkey',
            'sender_number' => '628111111111',
        ], $overrides));
    }

    public function test_send_text_posts_correct_payload(): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'id' => 'MSG1'], 200)]);

        $res = $this->driver()->sendMessage(
            new WaOutgoingMessage(toPhone: '08123456789', type: 'text', text: 'Halo')
        );

        $this->assertTrue($res->success);
        $this->assertSame('MSG1', $res->gatewayMessageId);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://wa.example.com/api/send-message'
                && $request->hasHeader('x-api-key', 'testkey')
                && $request['sender'] === '628111111111'
                && $request['number'] === '628123456789'
                && $request['message'] === 'Halo';
        });
    }

    public function test_send_media_posts_to_send_media_endpoint(): void
    {
        Http::fake(['*' => Http::response(['status' => true], 200)]);

        $res = $this->driver()->sendMessage(
            new WaOutgoingMessage(toPhone: '628123456789', type: 'image', text: 'caption', mediaUrl: 'https://x/y.jpg')
        );

        $this->assertTrue($res->success);
        Http::assertSent(fn ($request) => $request->url() === 'https://wa.example.com/api/send-media'
            && $request['url'] === 'https://x/y.jpg'
            && $request['caption'] === 'caption'
            && $request['sender'] === '628111111111');
    }

    public function test_base_url_with_endpoint_suffix_is_normalized(): void
    {
        Http::fake(['*' => Http::response(['status' => true], 200)]);

        $this->driver(['api_base_url' => 'https://wa.example.com/api/send-message'])
            ->sendMessage(new WaOutgoingMessage(toPhone: '628123456789', text: 'x'));

        Http::assertSent(fn ($request) => $request->url() === 'https://wa.example.com/api/send-message');
    }

    public function test_send_failure_returns_error_message(): void
    {
        Http::fake(['*' => Http::response(['status' => false, 'message' => 'Device offline'], 200)]);

        $res = $this->driver()->sendMessage(new WaOutgoingMessage(toPhone: '628123456789', text: 'x'));

        $this->assertFalse($res->success);
        $this->assertStringContainsString('Device offline', $res->errorMessage);
    }

    public function test_missing_sender_throws_exception(): void
    {
        $this->expectException(WaGatewayException::class);

        $this->driver(['sender_number' => ''])
            ->sendMessage(new WaOutgoingMessage(toPhone: '628123456789', text: 'x'));
    }

    public function test_parse_webhook_maps_incoming_message(): void
    {
        $body = json_encode([
            'device' => '6281234567890',
            'from' => '6289876543210',
            'remoteJid' => '6289876543210@s.whatsapp.net',
            'pushName' => 'Budi',
            'message' => 'Halo admin',
            'timestamp' => 1732900000,
            'isGroup' => false,
        ], JSON_UNESCAPED_SLASHES);

        $incoming = $this->driver()->parseWebhook((string)$body, []);

        $this->assertNotNull($incoming);
        $this->assertSame('6289876543210', $incoming->fromPhone);
        $this->assertSame('halo admin', $incoming->text);
        $this->assertSame('Halo admin', $incoming->rawText);
        $this->assertSame('Budi', $incoming->senderName);
        $this->assertTrue($incoming->isTextMessage());
        $this->assertFalse($incoming->isGroup);
        $this->assertSame('alijaya', $incoming->driverKey);
    }

    public function test_parse_webhook_returns_null_for_non_text_or_invalid_payload(): void
    {
        $this->assertNull($this->driver()->parseWebhook((string)json_encode(['from' => '6281', 'message' => '']), []));
        $this->assertNull($this->driver()->parseWebhook('not-json', []));
    }

    public function test_health_returns_ok(): void
    {
        Http::fake(['*' => Http::response(['data' => [['sender' => '628111111111']]], 200)]);

        $health = $this->driver()->health();

        $this->assertTrue($health['ok']);
        Http::assertSent(fn ($request) => $request->url() === 'https://wa.example.com/api/devices'
            && $request->hasHeader('x-api-key', 'testkey'));
    }

    public function test_registry_registers_alijaya_driver(): void
    {
        $this->assertContains('alijaya', app(WaGatewayRegistry::class)->allDriverKeys());
    }

    public function test_registry_primary_follows_active_provider_setting(): void
    {
        Setting::setValue('whatsapp.connection', [
            'provider' => 'alijaya',
            'api_token' => 'k',
            'base_url' => 'https://wa.example.com',
            'sender_number' => '628111111111',
        ]);

        $primary = app(WaGatewayRegistry::class)->primary();

        $this->assertInstanceOf(AlijayaWaDriver::class, $primary);
        $this->assertSame('alijaya', $primary->driverKey());
    }
}
