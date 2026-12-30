<?php

declare(strict_types=1);

namespace App\Services\Notifications\WhatsApp\Drivers;

use App\Services\Notifications\WhatsApp\Contracts\WaGatewayDriverInterface;
use App\Services\Notifications\WhatsApp\Exceptions\WaGatewayException;
use App\Services\Notifications\WhatsApp\ValueObjects\WaIncomingMessage;
use App\Services\Notifications\WhatsApp\ValueObjects\WaOutgoingMessage;
use App\Services\Notifications\WhatsApp\ValueObjects\WaSendResult;
use Illuminate\Support\Facades\Http;

/**
 * WA Gateway Self-Hosted Driver (alijayanet/wa-gateway).
 *
 * Gateway WhatsApp mandiri (Node.js + Baileys + SQLite + AdminLTE) sebagai
 * alternatif self-hosted Fonnte/Wablas. Autentikasi via header `x-api-key`.
 *
 * Endpoint yang dipakai:
 *   • POST /api/send-message  {sender, number, message}          → teks
 *   • POST /api/send-media    {sender, number, url, caption}     → media
 *   • GET  /api/devices                                          → health cek device
 *
 * `sender` = nomor device WhatsApp (mis. 6281234567890). Setiap device punya
 * API Key & Webhook URL sendiri di panel gateway.
 *
 * Webhook pesan masuk (POST JSON): {device, from, remoteJid, pushName, message, timestamp, isGroup}
 */
final class AlijayaWaDriver implements WaGatewayDriverInterface
{
    private array $config = [];

    public static function driverKey(): string { return 'alijaya'; }
    public static function driverLabel(): string { return 'WA Gateway Self-Hosted (Baileys Node.js)'; }

    public function withConfig(array $config): self
    {
        $this->config = $config;
        return $this;
    }

    /**
     * Normalisasi base host: toleran bila pengguna menempelkan URL endpoint lengkap
     * (mis. https://wa.domain.com/api/send-message) di kolom Base URL.
     */
    private function baseHost(): string
    {
        $base = trim((string)($this->config['api_base_url'] ?? ''));
        $base = (string)preg_replace(
            '#/api/(send-message|send-media|send-location|send-vcard|send-poll|check-number|groups|devices)/?$#i',
            '',
            $base
        );
        return rtrim($base, '/');
    }

    private function apiKey(): string { return (string)($this->config['api_token'] ?? ''); }
    private function sender(): string { return trim((string)($this->config['sender_number'] ?? '')); }

    private function client(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withHeaders(['x-api-key' => $this->apiKey()]);
    }

    public function sendMessage(WaOutgoingMessage $msg): WaSendResult
    {
        if ($this->apiKey() === '') throw WaGatewayException::create(self::driverKey(), 'api_key kosong');
        if ($this->sender() === '') throw WaGatewayException::create(self::driverKey(), 'sender (nomor device) kosong');
        if (!$msg->isPhoneValid()) {
            return new WaSendResult(success: false, errorMessage: 'Invalid phone number format: ' . $msg->toPhone);
        }

        $t0 = microtime(true);
        try {
            $isMedia = in_array($msg->type, ['image', 'video', 'document', 'audio'], true);
            $url = $this->baseHost() . ($isMedia ? '/api/send-media' : '/api/send-message');

            $payload = $isMedia
                ? [
                    'sender' => $this->sender(),
                    'number' => $this->targetNumber($msg->toPhone),
                    'url' => $msg->mediaUrl,
                    'caption' => $msg->text,
                ]
                : [
                    'sender' => $this->sender(),
                    'number' => $this->targetNumber($msg->toPhone),
                    'message' => $msg->text,
                ];

            $resp = $this->client()->timeout($isMedia ? 30 : 20)->asJson()->post($url, $payload);
            $raw = $resp->body();
            $lat = (microtime(true) - $t0) * 1000;
            $data = json_decode($raw, true) ?: [];

            $explicitFail = (($data['status'] ?? true) === false)
                || (($data['success'] ?? true) === false)
                || !empty($data['error']);
            $ok = $resp->successful() && !$explicitFail;

            if (!$ok) {
                return new WaSendResult(
                    success: false,
                    latencyMs: $lat,
                    errorCode: (string)($data['code'] ?? (string)$resp->status()),
                    errorMessage: (string)($data['message'] ?? ($data['error'] ?? ('HTTP ' . $resp->status()))),
                    rawResponse: $raw,
                );
            }

            return new WaSendResult(
                success: true,
                gatewayMessageId: (string)($data['id'] ?? ($data['messageId'] ?? ($data['key']['id'] ?? ''))),
                latencyMs: $lat,
                rawResponse: $raw,
            );
        } catch (\Throwable $e) {
            return new WaSendResult(
                success: false,
                latencyMs: (microtime(true) - $t0) * 1000,
                errorMessage: $e->getMessage(),
            );
        }
    }

    /**
     * Nomor tujuan: ID grup WhatsApp dipakai apa adanya, nomor personal dinormalisasi ke 62.
     */
    private function targetNumber(string $toPhone): string
    {
        if (str_ends_with($toPhone, '@g.us') || str_contains($toPhone, '-')) return $toPhone;
        return WaOutgoingMessage::normalizePhone($toPhone);
    }

    public function parseWebhook(string $rawBody, array $headers): ?WaIncomingMessage
    {
        // Verifikasi token opsional (bila dikonfigurasi) via header atau body.
        $token = (string)($this->config['webhook_token'] ?? '');
        if ($token !== '') {
            $recvd = '';
            foreach ($headers as $k => $v) {
                if (in_array(strtolower((string)$k), ['x-webhook-token', 'x-api-key'], true)) {
                    $recvd = is_array($v) ? (string)($v[0] ?? '') : (string)$v;
                    break;
                }
            }
            $tokenData = json_decode($rawBody, true);
            $inToken = is_array($tokenData) ? (string)($tokenData['token'] ?? '') : '';
            if (!hash_equals($token, $recvd) && !hash_equals($token, $inToken)) return null;
        }

        $data = json_decode($rawBody, true);
        if (!is_array($data)) return null;

        $remoteJid = (string)($data['remoteJid'] ?? '');
        $from = (string)($data['from'] ?? '');
        if ($from === '' && $remoteJid !== '') $from = (string)preg_replace('/@.*$/', '', $remoteJid);
        if ($from === '') return null;

        $text = (string)($data['message'] ?? '');
        if (trim($text) === '') return null;

        $isGroup = (bool)($data['isGroup'] ?? false) || str_contains($remoteJid, '@g.us');
        $msgId = (string)($data['id'] ?? ($remoteJid !== '' ? $remoteJid . ':' . (string)($data['timestamp'] ?? '') : ''));

        return new WaIncomingMessage(
            fromPhone: WaOutgoingMessage::normalizePhone($from),
            text: trim(mb_strtolower($text)),
            rawText: $text,
            messageId: $msgId,
            driverKey: self::driverKey(),
            senderName: isset($data['pushName']) ? (string)$data['pushName'] : null,
            isGroup: $isGroup,
            groupId: ($isGroup && $remoteJid !== '') ? $remoteJid : null,
            receivedAtIso: now()->toIso8601String(),
            rawPayload: $data,
        );
    }

    public function health(): array
    {
        $t0 = microtime(true);
        try {
            $resp = $this->client()->timeout(8)->get($this->baseHost() . '/api/devices');
            $lat = round((microtime(true) - $t0) * 1000, 1);
            $data = json_decode($resp->body(), true);
            $devices = is_array($data) ? ($data['data'] ?? $data) : [];
            $count = is_array($devices) ? count($devices) : 0;

            return [
                'ok' => $resp->successful(),
                'latency_ms' => $lat,
                'message' => $resp->successful()
                    ? ('Gateway OK — ' . $count . ' device terdaftar')
                    : ('HTTP ' . $resp->status() . ': ' . $resp->body()),
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'latency_ms' => round((microtime(true) - $t0) * 1000, 1), 'message' => $e->getMessage()];
        }
    }
}
