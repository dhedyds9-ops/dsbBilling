<?php

declare(strict_types=1);

namespace App\Services\Adapters\Payment\Drivers;

use App\Services\Adapters\Payment\Contracts\PaymentGatewayDriverInterface;
use App\Services\Adapters\Payment\Exceptions\InvalidPaymentSignatureException;
use App\Services\Adapters\Payment\ValueObjects\CreatePaymentRequest;
use App\Services\Adapters\Payment\ValueObjects\CreatePaymentResponse;
use App\Services\Adapters\Payment\ValueObjects\PaymentStatusResponse;
use App\Services\Adapters\Payment\ValueObjects\WebhookEvent;
use Illuminate\Support\Facades\Http;

/**
 * Tripay Driver (Closed Payment - multi channel: VA, QRIS, Ewallet, Retail).
 *
 * Tripay signature HMAC-SHA256:
 *   callback: hash_hmac('sha256', $jsonBody, $privateKey)
 *   create: hash_hmac('sha256', merchantCode.$merchantRef.$amount, $privateKey)
 * Docs: https://tripay.co.id/developer
 */
final class TripayPaymentDriver implements PaymentGatewayDriverInterface
{
    private array $config = [];

    public static function driverKey(): string { return 'tripay'; }

    public function withConfig(array $config): self
    {
        $this->config = $config;
        return $this;
    }

    private function baseUrl(): string
    {
        return (($this->config['environment'] ?? 'sandbox') === 'sandbox')
            ? 'https://tripay.co.id/api-sandbox'
            : 'https://tripay.co.id/api';
    }

    public function createPayment(CreatePaymentRequest $req): CreatePaymentResponse
    {
        $apiKey = trim((string)($this->config['server_key'] ?? ''));
        $privateKey = trim((string)($this->config['webhook_secret'] ?? ''));
        $merchantCode = trim((string)($this->config['merchant_id'] ?? ''));
        $env = strtolower((string)($this->config['environment'] ?? 'sandbox'));
        if ($apiKey === '' || $merchantCode === '' || $privateKey === '') {
            $missing = [];
            if ($merchantCode === '') $missing[] = 'Merchant Code';
            if ($apiKey === '') $missing[] = 'API Key (' . strtoupper($env) . ')';
            if ($privateKey === '') $missing[] = 'Private Key';
            return new CreatePaymentResponse(
                success: false,
                errorMessage: 'Konfigurasi Tripay belum lengkap (' . implode(', ', $missing) . ' masih kosong di Pengaturan Payment Gateway).'
            );
        }

        $method = $this->mapMethod($req->paymentMethodCode);
        if ($method === null) {
            // List channel tersedia jika user tidak pilih method: default QRIS dulu
            $method = 'QRIS';
        }
        $signature = hash_hmac('sha256', $merchantCode . $req->orderId . $req->amountIdr, $privateKey);

        $items = [];
        if (count($req->itemDetails) > 0) {
            foreach ($req->itemDetails as $i) {
                $items[] = [
                    'name' => (string)($i['name'] ?? 'Item'),
                    'price' => (int)($i['price'] ?? 0),
                    'quantity' => (int)($i['qty'] ?? 1),
                ];
            }
        } else {
            $items[] = [
                'name' => 'Pembayaran Tagihan #' . $req->orderId,
                'price' => $req->amountIdr,
                'quantity' => 1,
            ];
        }

        $payload = [
            'method'            => $method,
            'merchant_ref'      => $req->orderId,
            'amount'            => $req->amountIdr,
            'customer_name'     => $req->customerName ?: 'Customer dsBilling',
            'customer_email'    => $req->customerEmail ?: ('customer+' . $req->orderId . '@dsbilling.local'),
            'customer_phone'    => $req->customerPhone ?: null,
            'order_items'       => $items,
            'callback_url'      => $req->callbackUrl ?: ($this->config['callback_url'] ?? ''),
            'return_url'        => $req->successRedirectUrl ?: null,
            'expired_time'      => (int)(time() + ($req->expiryMinutes * 60)),
            'signature'         => $signature,
        ];
        try {
            $resp = Http::withToken($apiKey)
                ->asForm()
                ->timeout(20)
                ->post($this->baseUrl() . '/transaction/create', $payload);
            $raw = $resp->body();
            if (!$resp->successful()) {
                $errJson = json_decode($raw, true) ?: [];
                $errMsg = trim((string) ($errJson['message'] ?? ''));
                if (stripos($errMsg, 'Invalid API Key') !== false) {
                    $friendly = "Tripay: API Key {$env} tidak valid. Pastikan API Key "
                        . ($env === 'sandbox' ? 'Sandbox (awalan DEV-)' : 'Production')
                        . ' sudah benar sesuai mode aktif di Pengaturan Payment Gateway.';
                    return new CreatePaymentResponse(success: false, rawResponse: $raw, errorMessage: $friendly);
                }
                if (stripos($errMsg, 'Invalid Signature') !== false) {
                    return new CreatePaymentResponse(
                        success: false,
                        rawResponse: $raw,
                        errorMessage: "Tripay: Signature {$env} tidak valid. Periksa kembali Merchant Code dan Private Key di Pengaturan Payment Gateway."
                    );
                }
                return new CreatePaymentResponse(
                    success: false,
                    rawResponse: $raw,
                    errorMessage: 'Tripay: ' . $resp->status() . ' - ' . ($errMsg !== '' ? $errMsg : mb_substr($raw, 0, 500))
                );
            }
            $data = json_decode($raw, true) ?: [];
            if (($data['success'] ?? false) !== true) {
                return new CreatePaymentResponse(success: false, rawResponse: $raw, errorMessage: (string)($data['message'] ?? 'Tripay gagal'));
            }
            $t = $data['data'] ?? [];
            $payCode = (string)($t['pay_code'] ?? '');
            $payUrl = (string)($t['checkout_url'] ?? '');
            $qr = (string)($t['qr_string'] ?? ($t['qr_url'] ?? ''));
            $methodLower = strtolower($method);
            $mode = 'redirect';
            if ($qr !== '') {
                $mode = 'qr_code';
            } elseif ($payCode !== '' && str_ends_with($methodLower, 'va')) {
                $mode = 'va_number';
            } elseif ($payCode !== '' && (str_contains($methodLower, 'alfamart') || str_contains($methodLower, 'indomaret') || str_contains($methodLower, 'alfamidi'))) {
                $mode = 'retail_code';
            }

            return new CreatePaymentResponse(
                success: true,
                gatewayReferenceId: (string)($t['reference'] ?? ''),
                paymentMode: $mode,
                redirectUrl: $payUrl,
                qrContent: $qr,
                bankCode: $this->bankFromMethod($method),
                vaNumber: $payCode,
                retailOutlet: str_contains(strtolower($method), 'alfamart') ? 'alfamart' : (str_contains(strtolower($method), 'indomaret') ? 'indomaret' : ''),
                retailCode: ($mode === 'retail_code') ? $payCode : '',
                expiryAtEpoch: (int)($t['expired_time'] ?? (time() + $req->expiryMinutes * 60)),
                rawResponse: $raw,
            );
        } catch (\Throwable $e) {
            return new CreatePaymentResponse(success: false, errorMessage: $e->getMessage());
        }
    }

    public function checkStatus(string $externalReference): PaymentStatusResponse
    {
        $apiKey = (string)($this->config['server_key'] ?? '');
        try {
            $resp = Http::withToken($apiKey)
                ->timeout(10)
                ->get($this->baseUrl() . '/transaction/detail', ['reference' => $externalReference]);
            $raw = $resp->body();
            $data = json_decode($raw, true) ?: [];
            if (($data['success'] ?? false) !== true) {
                return new PaymentStatusResponse(status: 'failed', rawResponse: $raw, message: (string)($data['message'] ?? ''));
            }
            $t = $data['data'] ?? [];
            $status = strtolower((string)($t['status'] ?? 'UNPAID'));
            $mapped = match ($status) {
                'paid' => 'paid',
                'unpaid', 'pending' => 'pending',
                'expired' => 'expired',
                default => 'failed',
            };
            return new PaymentStatusResponse(
                status: $mapped,
                gatewayReferenceId: (string)($t['reference'] ?? $externalReference),
                paidAmountIdr: (int)($t['total_amount'] ?? 0),
                paidAtIso: (string)($t['paid_at'] ?? ''),
                paymentMethod: (string)($t['payment_method'] ?? ''),
                rawResponse: $raw,
            );
        } catch (\Throwable $e) {
            return new PaymentStatusResponse(status: 'failed', message: $e->getMessage());
        }
    }

    public function verifyAndParseWebhook(string $rawBody, array $headers): WebhookEvent
    {
        $privateKey = (string)($this->config['webhook_secret'] ?? '');
        if ($privateKey === '') {
            throw InvalidPaymentSignatureException::create(self::driverKey(), 'private_key not configured');
        }

        $event = '';
        $recvd = '';
        foreach ($headers as $k => $v) {
            $headerName = strtolower((string)$k);
            $headerVal = is_array($v) ? (string)($v[0] ?? '') : (string)$v;
            if ($headerName === 'x-callback-event') {
                $event = strtolower(trim($headerVal));
            } elseif ($headerName === 'x-callback-signature') {
                $recvd = strtolower(trim($headerVal));
            }
        }

        $hmac = hash_hmac('sha256', $rawBody, $privateKey);
        if ($recvd === '' || !hash_equals($hmac, $recvd)) {
            throw InvalidPaymentSignatureException::create(self::driverKey(), 'hmac sha256 mismatch');
        }

        if ($event !== 'payment_status') {
            throw new \InvalidArgumentException("Unrecognized Tripay callback event: {$event}");
        }

        $data = json_decode($rawBody, true);
        if (!is_array($data)) {
            throw new \InvalidArgumentException('Invalid Tripay webhook JSON payload');
        }

        $ref = (string)($data['reference'] ?? '');
        $merchantRef = (string)($data['merchant_ref'] ?? '');
        $amount = (int)($data['total_amount'] ?? ($data['amount'] ?? 0));

        $status = strtolower((string)($data['status'] ?? 'UNPAID'));
        $eventType = match ($status) {
            'paid' => 'payment.paid',
            'expired' => 'payment.expired',
            'failed' => 'payment.failed',
            'refund' => 'payment.refunded',
            default => 'payment.pending',
        };

        $rawPaidAt = $data['paid_at'] ?? null;
        if (is_numeric($rawPaidAt) && (int)$rawPaidAt > 0) {
            $paidAtIso = \Carbon\Carbon::createFromTimestamp((int)$rawPaidAt)->toIso8601String();
        } elseif (is_string($rawPaidAt) && $rawPaidAt !== '') {
            $paidAtIso = $rawPaidAt;
        } else {
            $paidAtIso = now()->toIso8601String();
        }

        return new WebhookEvent(
            eventType: $eventType,
            gatewayOrderId: $ref,
            merchantOrderId: $merchantRef,
            amountIdr: $amount,
            paidAmountIdr: $amount,
            paymentMethod: (string)($data['payment_method'] ?? ''),
            paidAtIso: $paidAtIso,
            signatureVerifiedBy: 'tripay_hmac_sha256',
            rawBodyHash: hash('sha256', $rawBody),
            rawPayload: $data,
        );
    }

    private function mapMethod(?string $code): ?string
    {
        return match (strtolower((string)$code)) {
            'qris', 'qr' => 'QRIS',
            'gopay' => 'GOPAY',
            'ovo' => 'OVO',
            'dana' => 'DANA',
            'shopeepay' => 'SHOPEEPAY',
            'bca_va', 'bca', 'bcava' => 'BCAVA',
            'mandiri_va', 'mandiri', 'mandiriva' => 'MANDIRIVA',
            'bni_va', 'bni', 'bniva' => 'BNIVA',
            'bri_va', 'bri', 'briva' => 'BRIVA',
            'permata_va', 'permata', 'permatava' => 'PERMATAVA',
            'cimb_va', 'cimb', 'cimbva' => 'CIMBVA',
            'muamalat_va', 'muamalat', 'muamalatva' => 'MUAMALATVA',
            'indomaret' => 'INDOMARET',
            'alfamart' => 'ALFAMART',
            'alfamidi' => 'ALFAMIDI',
            'cc', 'credit_card' => 'CC',
            default => null,
        };
    }

    private function bankFromMethod(string $method): string
    {
        return match (strtolower($method)) {
            'bcava' => 'bca',
            'mandiriva' => 'mandiri',
            'bniva' => 'bni',
            'briva' => 'bri',
            'permatava' => 'permata',
            'cimbva' => 'cimb',
            'muamalatva' => 'muamalat',
            default => '',
        };
    }
}
