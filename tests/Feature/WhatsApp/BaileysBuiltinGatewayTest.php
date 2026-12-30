<?php

declare(strict_types=1);

namespace Tests\Feature\WhatsApp;

use App\Livewire\Pengaturan\WhatsApp\Index as WhatsAppIndex;
use App\Models\Setting;
use App\Models\User;
use App\Services\Notifications\WhatsApp\Drivers\BaileysRestWaDriver;
use App\Services\Notifications\WhatsApp\ValueObjects\WaOutgoingMessage;
use App\Services\Pengaturan\WhatsAppGatewaySettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Menguji kontrak gateway WhatsApp self-hosted dsBilling (scripts/baileys-bot)
 * terhadap driver Laravel BaileysRestWaDriver:
 * endpoint /client/{session}/send-*, /status, parsing webhook masuk, dan
 * pemetaan session_id dari konfigurasi Pengaturan WhatsApp.
 */
class BaileysBuiltinGatewayTest extends TestCase
{
    use RefreshDatabase;

    private function driver(array $overrides = []): BaileysRestWaDriver
    {
        return (new BaileysRestWaDriver())->withConfig(array_merge([
            'api_base_url' => 'http://127.0.0.1:3000',
            'api_token' => 'token-rahasia',
            'session_id' => 'dsbilling',
        ], $overrides));
    }

    public function test_send_text_hits_builtin_bot_endpoint(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'messageID' => 'ABC123'], 200)]);

        $res = $this->driver()->sendMessage(
            new WaOutgoingMessage(toPhone: '08123456789', type: 'text', text: 'Halo')
        );

        $this->assertTrue($res->success);
        $this->assertSame('ABC123', $res->gatewayMessageId);

        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:3000/client/dsbilling/send-text'
            && $request->hasHeader('Authorization', 'Bearer token-rahasia')
            && $request['to'] === '628123456789@s.whatsapp.net'
            && $request['text'] === 'Halo');
    }

    public function test_send_image_hits_send_image_endpoint(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'messageID' => 'IMG1'], 200)]);

        $res = $this->driver()->sendMessage(
            new WaOutgoingMessage(toPhone: '628123456789', type: 'image', text: 'caption', mediaUrl: 'https://x/y.jpg')
        );

        $this->assertTrue($res->success);
        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:3000/client/dsbilling/send-image'
            && $request['imageUrl'] === 'https://x/y.jpg'
            && $request['caption'] === 'caption');
    }

    public function test_parse_webhook_maps_builtin_bot_payload(): void
    {
        $body = (string)json_encode([
            'key' => ['remoteJid' => '6289876543210@s.whatsapp.net', 'id' => 'MSG9', 'fromMe' => false],
            'pushName' => 'Budi',
            'message' => ['conversation' => 'Halo admin'],
            'messageTimestamp' => 1732900000,
        ], JSON_UNESCAPED_SLASHES);

        $incoming = $this->driver()->parseWebhook($body, []);

        $this->assertNotNull($incoming);
        $this->assertSame('6289876543210', $incoming->fromPhone);
        $this->assertSame('halo admin', $incoming->text);
        $this->assertSame('Halo admin', $incoming->rawText);
        $this->assertSame('Budi', $incoming->senderName);
        $this->assertSame('MSG9', $incoming->messageId);
        $this->assertSame('baileys', $incoming->driverKey);
        $this->assertTrue($incoming->isTextMessage());
        $this->assertFalse($incoming->isGroup);
    }

    public function test_health_calls_status_endpoint(): void
    {
        Http::fake(['*' => Http::response(['status' => 'connected'], 200)]);

        $health = $this->driver()->health();

        $this->assertTrue($health['ok']);
        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:3000/client/dsbilling/status'
            && $request->hasHeader('Authorization', 'Bearer token-rahasia'));
    }

    public function test_settings_service_exposes_session_id_from_device_id(): void
    {
        Setting::setValue('whatsapp.connection', [
            'provider' => 'baileys',
            'api_token' => 'token-rahasia',
            'base_url' => 'http://127.0.0.1:3000',
            'device_id' => 'isp-utama',
        ]);

        $cfg = app(WhatsAppGatewaySettingsService::class)->get('baileys');

        $this->assertSame('isp-utama', $cfg['session_id']);
        $this->assertSame('http://127.0.0.1:3000', $cfg['api_base_url']);
        $this->assertSame('token-rahasia', $cfg['api_token']);
    }

    public function test_qr_panel_loads_image_from_bot_for_baileys_provider(): void
    {
        $this->actingAs(User::factory()->create());

        Setting::setValue('whatsapp.connection', [
            'provider' => 'baileys',
            'api_token' => 'token-rahasia',
            'base_url' => 'http://127.0.0.1:3005',
            'device_id' => 'dsbilling',
        ]);

        Http::fake(['*' => Http::response(['status' => 'disconnected', 'qr_image' => 'data:image/png;base64,AAAA'], 200)]);

        Livewire::test(WhatsAppIndex::class)
            ->call('toggleQrPanel')
            ->assertSet('showQrPanel', true)
            ->assertSet('qrState', 'disconnected')
            ->assertSet('qrImage', 'data:image/png;base64,AAAA');

        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:3005/client/dsbilling/qr'
            && $request->hasHeader('Authorization', 'Bearer token-rahasia'));
    }

    public function test_qr_panel_does_not_call_bot_for_non_baileys_provider(): void
    {
        $this->actingAs(User::factory()->create());

        Setting::setValue('whatsapp.connection', [
            'provider' => 'fonnte',
            'api_token' => 'token-rahasia',
            'base_url' => 'https://api.fonnte.com/send',
        ]);

        Http::fake();

        Livewire::test(WhatsAppIndex::class)
            ->call('toggleQrPanel')
            ->assertSet('showQrPanel', true)
            ->assertSet('qrState', 'idle');

        Http::assertNothingSent();
    }
}
