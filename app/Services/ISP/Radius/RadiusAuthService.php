<?php

declare(strict_types=1);

namespace App\Services\ISP\Radius;

use App\Models\Customer\CustomerService;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\RadiusNas;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\Voucher;
use App\Services\ISP\Radius\ValueObjects\RadiusAccessContext;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * SSOT: Radius Authentication Service (Credential Verification).
 *
 * Tanggung jawab TUNGGAL: memverifikasi username + password cocok dengan record PPPoE / Hotspot / Voucher.
 * Tidak menjalankan business policy (itu job RadiusAuthorizationService).
 *
 * Alur:
 *   1. Resolve username -> PPPoEUser | HotspotUser | Voucher (cascade lookup)
 *   2. Verify password plaintext vs hash (bcrypt / argon2 / md5 radius)
 *   3. Hydrate RadiusAccessContext dengan semua relasi yang dibutuhkan policy
 *   4. Return Result: success + context, atau fail + reason
 */
final class RadiusAuthService
{
    public function __construct(
        private readonly PerformanceMetricsService $metrics,
    ) {}

    /**
     * @param  bool  $authorizeOnly  Jika true, skip verifikasi password (untuk authorize-only endpoint).
     *                                Gunakan flag ini — JANGAN gunakan password dummy string.
     * @return array{ok: bool, username: string, reason: string, context?: RadiusAccessContext, auth_method?: string}
     */
    public function authenticate(
        string $username,
        string $password,
        ?RadiusNas $nas = null,
        ?string $nasIp = null,
        ?string $callingStationId = null,
        ?string $calledStationId = null,
        ?string $framedIp = null,
        string $protocol = 'pppoe',
        bool $authorizeOnly = false,
        ?string $serviceType = null,
        ?string $framedProtocol = null,
        ?string $nasPortType = null,
    ): array {
        $t0 = microtime(true);
        $username = trim($username);
        $password = (string)$password;

        try {
            // Validasi username: wajib ada
            if ($username === '') {
                return $this->fail($username, 'Username tidak boleh kosong', $t0);
            }

            // Validasi password hanya jika bukan mode authorize-only
            if (!$authorizeOnly && $password === '') {
                return $this->fail($username, 'Password tidak boleh kosong', $t0);
            }

            // Cascade lookup: Voucher -> HotspotUser -> PPPoEUser
            // Jenis request diklasifikasi dari atribut RADIUS (bila dikirim FreeRADIUS)
            // agar kredensial Hotspot/Voucher/PPPoE tidak dipakai untuk sesi VPN/PPTP dan tidak saling silang.
            $requestKind = $this->classifyRequestKind($serviceType, $framedProtocol, $nasPortType);
            if ($requestKind === 'vpn') {
                return $this->fail($username, 'Akses VPN/PPTP tidak diizinkan melalui RADIUS', $t0);
            }

            $lookup = $this->lookupIdentity($username, $requestKind);

            if ($lookup === null) {
                return $this->fail($username, 'Username tidak terdaftar di sistem', $t0);
            }

            // Jika authorizeOnly=true, skip verifikasi password — context sudah cukup untuk policy evaluation
            if (!$authorizeOnly) {
                $authed = $this->verifyPassword($lookup['identity'], $password);
                if (!$authed) {
                    return $this->fail($username, 'Password salah', $t0, $lookup['method']);
                }
            }

            $ctx = $this->hydrateContext(
                username: $username,
                password: $password,
                nas: $nas,
                nasIp: $nasIp,
                callingStationId: $callingStationId,
                calledStationId: $calledStationId,
                framedIp: $framedIp,
                protocol: $protocol,
                lookup: $lookup,
            );

            $latMs = (microtime(true) - $t0) * 1000.0;
            $this->metrics->recordLatency(PerformanceMetricsService::OP_AUTH, $latMs, true);

            $cleartextPassword = $this->extractCleartextPassword($lookup['identity']);

            return [
                'ok' => true,
                'username' => $username,
                'reason' => '',
                'auth_method' => $lookup['method'],
                'cleartext_password' => $cleartextPassword,
                'context' => $ctx,
            ];
        } catch (\Throwable $e) {
            Log::warning('RadiusAuthService exception', ['u' => $username, 'err' => $e->getMessage()]);
            return $this->fail($username, 'Internal auth error: ' . $e->getMessage(), $t0);
        }
    }

    /**
     * Isolasi protokol: klasifikasi jenis request dari atribut RADIUS yang dikirim FreeRADIUS.
     *
     * - 'vpn'     : sesi tunnel VPN (PPTP/L2TP/SSTP/OVPN)
     *               sinyal -> NAS-Port-Type = Virtual (5)
     * - 'ppp'     : sesi PPPoE
     *               sinyal -> Framed-Protocol = PPP (1) atau Service-Type = Framed-User (2) (non-Virtual)
     * - 'hotspot' : login captive portal
     *               sinyal -> Service-Type = Login-User (1), NAS-Port-Type = Ethernet (15) / Wireless-802.11 (19)
     * - 'unknown' : atribut tidak tersedia/kosong -> perilaku lama (cascade penuh) dipertahankan
     *
     * Nilai numerik enum RADIUS ditangani karena `%{Attr}` FreeRADIUS dapat mengirim angka.
     */
    private function classifyRequestKind(?string $serviceType, ?string $framedProtocol, ?string $nasPortType): string
    {
        $fp = strtoupper(trim((string) $framedProtocol));
        $npt = strtoupper(trim((string) $nasPortType));
        $st = strtoupper(trim((string) $serviceType));

        // --- Sinyal VPN / Tunnel (PPTP, L2TP, SSTP, OVPN) — diperiksa lebih dulu ---
        if ($npt === '5' || str_contains($npt, 'VIRTUAL')) {
            return 'vpn';
        }

        // --- Sinyal PPPoE (diperiksa sebelum NAS-Port-Type Ethernet karena PPPoE MikroTik mengirim Ethernet/15) ---
        if ($fp === '1' || str_contains($fp, 'PPP')) {
            return 'ppp';
        }
        if ($st === '2' || str_contains($st, 'FRAMED')) {
            return 'ppp';
        }

        // --- Sinyal Hotspot ---
        if ($st === '1' || str_contains($st, 'LOGIN')) {
            return 'hotspot';
        }
        if ($npt === '15' || $npt === '19' || str_contains($npt, 'ETHERNET') || str_contains($npt, 'WIRELESS') || str_contains($npt, '802')) {
            return 'hotspot';
        }

        return 'unknown';
    }

    /**
     * @param  string  $kind  'vpn' | 'ppp' | 'hotspot' | 'unknown' (lihat classifyRequestKind)
     * @return ?array{identity: PPPoEUser|HotspotUser|Voucher, method: string, type: string}
     */
    private function lookupIdentity(string $username, string $kind = 'unknown'): ?array
    {
        if ($kind === 'vpn') {
            return null;
        }

        $usernames = array_unique(array_filter([
            $username,
            str_contains($username, '@') ? explode('@', $username)[0] : null,
            !str_contains($username, '@') ? $username . '@dsbilling' : null,
        ]));

        // Isolasi protokol: kredensial Hotspot/Voucher tidak boleh mengautentikasi sesi PPP/VPN, dan sebaliknya.
        // Bila jenis request tidak dapat diklasifikasi ('unknown'), perilaku lama (cascade penuh) dipertahankan.
        $allowHotspot = $kind === 'hotspot' || $kind === 'unknown';
        $allowPppoe = $kind === 'ppp' || $kind === 'unknown';

        // 1. Cek Voucher — hanya untuk request hotspot (atau voucher bertipe 'pppoe' bila ada)
        $v = Voucher::withoutGlobalScopes()
            ->whereIn('code', $usernames)
            ->whereIn('status', ['available', 'active', 'used', 'issued', 'unused'])
            ->first();
        if ($v) {
            $voucherIsPppoe = strtolower((string) ($v->type ?? '')) === 'pppoe';
            if (($voucherIsPppoe && $allowPppoe) || (!$voucherIsPppoe && $allowHotspot)) {
                return ['identity' => $v, 'method' => 'voucher_code', 'type' => $voucherIsPppoe ? 'pppoe' : 'voucher'];
            }
        }

        // 2. Cek Hotspot User — hanya untuk request hotspot
        if ($allowHotspot) {
            $hu = HotspotUser::withoutGlobalScopes()
                ->whereIn('username', $usernames)
                ->where('status', '!=', 'deleted')
                ->first();
            if ($hu) {
                return ['identity' => $hu, 'method' => 'hotspot_user', 'type' => 'hotspot'];
            }
        }

        // 3. Cek PPPoE User — hanya untuk request PPP
        if ($allowPppoe) {
            $pu = PPPoEUser::withoutGlobalScopes()
                ->where(function ($q) use ($usernames, $username) {
                    $q->whereIn('username', $usernames);
                    if (!str_contains($username, '@')) {
                        $q->orWhere('username', 'LIKE', $username . '@%');
                    }
                })
                ->where('status', '!=', 'deleted')
                ->first();
            if ($pu) {
                return ['identity' => $pu, 'method' => 'pppoe_user', 'type' => 'pppoe'];
            }
        }

        return null;
    }

    private function verifyPassword(object $identity, string $plain): bool
    {
        if ($identity instanceof Voucher) {
            // Voucher: jika password kosong atau sama dengan code (login mode voucher di MikroTik), langsung accept
            $storedRaw = (string)($identity->password ?? '');
            try {
                $stored = str_starts_with($storedRaw, 'eyJ') ? \Illuminate\Support\Facades\Crypt::decryptString($storedRaw) : $storedRaw;
            } catch (\Exception $e) {
                $stored = $storedRaw;
            }
            if ($stored === '' || $plain === '' || $plain === (string)$identity->code) {
                return true;
            }
            return Hash::check($plain, $stored) || $plain === $stored;
        }

        /** @var PPPoEUser|HotspotUser $identity */
        $storedRaw = (string)($identity->password ?? '');
        try {
            $stored = str_starts_with($storedRaw, 'eyJ') ? \Illuminate\Support\Facades\Crypt::decryptString($storedRaw) : $storedRaw;
        } catch (\Exception $e) {
            $stored = $storedRaw;
        }
        if ($stored === '') return false;

        // Hash Laravel
        if (Hash::isHashed($stored)) {
            return Hash::check($plain, $stored);
        }

        // Radius MD5-PAP / CHAP-MD5 compatibility: raw compare
        if (str_starts_with($stored, 'md5:') && strlen($stored) === 36) {
            return hash_equals(substr($stored, 4), md5($plain));
        }

        // Plaintext fallback (legacy)
        return hash_equals($stored, $plain);
    }

    public function extractCleartextPassword(object $identity): string
    {
        if ($identity instanceof Voucher) {
            $storedRaw = (string)($identity->password ?? '');
            try {
                $stored = str_starts_with($storedRaw, 'eyJ') ? \Illuminate\Support\Facades\Crypt::decryptString($storedRaw) : $storedRaw;
            } catch (\Exception $e) {
                $stored = $storedRaw;
            }
            if ($stored !== '') {
                return $stored;
            }
            return (string)($identity->code ?? '');
        }

        /** @var PPPoEUser|HotspotUser $identity */
        $storedRaw = (string)($identity->password ?? '');
        try {
            $stored = str_starts_with($storedRaw, 'eyJ') ? \Illuminate\Support\Facades\Crypt::decryptString($storedRaw) : $storedRaw;
        } catch (\Exception $e) {
            $stored = $storedRaw;
        }
        return $stored;
    }

    /**
     * @param array{identity: PPPoEUser|HotspotUser|Voucher, method: string, type: string} $lookup
     */
    private function hydrateContext(
        string $username,
        string $password,
        ?RadiusNas $nas,
        ?string $nasIp,
        ?string $callingStationId,
        ?string $calledStationId,
        ?string $framedIp,
        string $protocol,
        array $lookup,
    ): RadiusAccessContext {
        $identity = $lookup['identity'];

        $pppoeUser = null;
        $hotspotUser = null;
        $voucher = null;
        $customerService = null;
        $serviceProfile = null;

        if ($identity instanceof PPPoEUser) {
            $pppoeUser = $identity->loadMissing(['serviceProfile', 'customerService', 'customerService.customer', 'customerService.serviceProfile']);
            $customerService = $pppoeUser->customerService;
            $serviceProfile = $pppoeUser->serviceProfile ?? $customerService?->serviceProfile;
        } elseif ($identity instanceof HotspotUser) {
            $hotspotUser = $identity->loadMissing(['serviceProfile', 'customerService', 'customerService.customer', 'customerService.serviceProfile']);
            $customerService = $hotspotUser->customerService;
            $serviceProfile = $hotspotUser->serviceProfile ?? $customerService?->serviceProfile;
        } elseif ($identity instanceof Voucher) {
            $voucher = $identity->loadMissing(['serviceProfile', 'voucherPool.serviceProfile']);
            $serviceProfile = $voucher->serviceProfile ?? $voucher->voucherPool?->serviceProfile;
            if (!$serviceProfile && !empty($voucher->internet_package_id)) {
                $serviceProfile = ServiceProfile::query()
                    ->where('internet_package_id', $voucher->internet_package_id)
                    ->first();
            }
            if (!empty($voucher->customer_service_id)) {
                $customerService = CustomerService::query()->find($voucher->customer_service_id);
            }
        }

        $resolvedProtocol = match (true) {
            $identity instanceof PPPoEUser => 'pppoe',
            $identity instanceof HotspotUser || $identity instanceof Voucher => 'hotspot',
            default => $protocol,
        };

        return new RadiusAccessContext(
            username: $username,
            password: $password,
            nas: $nas,
            nasIp: $nasIp,
            callingStationId: $callingStationId,
            calledStationId: $calledStationId,
            framedIp: $framedIp,
            pppoeUser: $pppoeUser,
            hotspotUser: $hotspotUser,
            voucher: $voucher,
            customerService: $customerService,
            serviceProfile: $serviceProfile,
            protocol: $resolvedProtocol,
            extras: [
                'auth_method' => $lookup['method'],
                'identity_type' => $lookup['type'],
                'nas_id' => $nas?->id,
            ],
        );
    }

    /**
     * @return array{ok: false, username: string, reason: string}
     */
    private function fail(string $username, string $reason, float $t0, ?string $method = null): array
    {
        $latMs = (microtime(true) - $t0) * 1000.0;
        $this->metrics->recordLatency(PerformanceMetricsService::OP_AUTH, $latMs, false);
        return [
            'ok' => false,
            'username' => $username,
            'reason' => $reason,
            'auth_method' => $method,
        ];
    }
}
