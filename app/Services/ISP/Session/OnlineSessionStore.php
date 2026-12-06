<?php

namespace App\Services\ISP\Session;

use App\Models\ISP\HotspotActiveSession;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\OnlineSession;
use App\Models\ISP\PppActiveSession;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\RadiusAccounting;
use App\Models\ISP\Router;
use App\Models\ISP\Voucher;
use App\Services\ISP\Accounting\RadiusTimestampNormalizer;
use App\Support\UptimeParser;
use Illuminate\Support\Facades\Log;
use Throwable;

class OnlineSessionStore
{
    public function __construct(
        private readonly RadiusTimestampNormalizer $timestampNormalizer,
    ) {}

    public function upsertPppoeFromRouter(Router $router, array $sessions, ?string $source = 'router_poller'): array
    {
        $stored = [];
        $keys = [];
        $now = now();
        foreach ($sessions as $s) {
            $service = strtolower((string)($s['service'] ?? 'pppoe'));
            if ($service !== '' && $service !== 'pppoe') {
                continue; // Jangan masukkan L2TP/PPTP/SSTP/OVPN ke store PPPoE
            }

            $name = (string)($s['name'] ?? '');
            $caller = (string)($s['caller_id'] ?? '');
            $address = (string)($s['address'] ?? '');
            if ($name === '' && $caller === '' && $address === '') {
                continue;
            }

            $key = OnlineSession::buildSessionKey('pppoe', $router->ip_address, $name, $caller, $address);
            $keys[] = $key;

            $startedAt = !empty($s['session_started_at'])
                ? $this->timestampNormalizer->parse($s['session_started_at'])
                : (!empty($s['uptime']) ? UptimeParser::toDateTime((string)$s['uptime']) : null);

            try {
                $pppoeId = null;
                $customerServiceId = null;
                if ($name !== '') {
                    $u = PPPoEUser::query()->where('username', $name)->first(['id', 'customer_service_id']);
                    if ($u) {
                        $pppoeId = $u->id;
                        $customerServiceId = $u->customer_service_id;
                    }
                }

                $stored[] = OnlineSession::query()->updateOrCreate(
                    ['session_key' => $key],
                    [
                        'protocol' => 'pppoe',
                        'username' => $name,
                        'router_id' => $router->id,
                        'nas_device_id' => $router->nas_device_id ?? null,
                        'pppoe_user_id' => $pppoeId,
                        'customer_service_id' => $customerServiceId,
                        'service' => $s['service'] ?? null,
                        'caller_id' => $caller,
                        'mac_address' => $caller,
                        'address' => $address,
                        'uptime' => $s['uptime'] ?? null,
                        'bytes_in' => (int)($s['bytes_in'] ?? 0),
                        'bytes_out' => (int)($s['bytes_out'] ?? 0),
                        'packets_in' => (int)($s['packets_in'] ?? 0),
                        'packets_out' => (int)($s['packets_out'] ?? 0),
                        'rate_up' => $s['rate_up'] ?? null,
                        'rate_down' => $s['rate_down'] ?? null,
                        'source' => $source,
                        'session_started_at' => $startedAt,
                        'last_seen_at' => $now,
                    ]
                );
            } catch (Throwable $e) {
                Log::warning('OnlineSession PPPoE upsert gagal', ['name' => $name, 'err' => $e->getMessage()]);
            }
        }

        $this->removeStale('pppoe', $router, $keys);

        return $stored;
    }

    public function upsertHotspotFromRouter(Router $router, array $sessions, ?string $source = 'router_poller'): array
    {
        $stored = [];
        $keys = [];
        $now = now();
        foreach ($sessions as $s) {
            $user = (string)($s['user'] ?? '');
            $mac = (string)($s['mac_address'] ?? '');
            $address = (string)($s['address'] ?? '');
            $server = (string)($s['server'] ?? '');
            if ($user === '' && $mac === '') {
                continue;
            }

            $key = OnlineSession::buildSessionKey('hotspot', $router->ip_address, $user, $mac, $address . '|' . $server);
            $keys[] = $key;

            $startedAt = !empty($s['session_started_at'])
                ? $this->timestampNormalizer->parse($s['session_started_at'])
                : (!empty($s['uptime']) ? UptimeParser::toDateTime((string)$s['uptime']) : null);

            try {
                $hotspotId = null;
                $customerServiceId = null;
                if ($user !== '') {
                    $u = HotspotUser::query()->where('username', $user)->first(['id', 'customer_service_id']);
                    if ($u) {
                        $hotspotId = $u->id;
                        $customerServiceId = $u->customer_service_id;
                    }
                }

                $stored[] = OnlineSession::query()->updateOrCreate(
                    ['session_key' => $key],
                    [
                        'protocol' => 'hotspot',
                        'username' => $user,
                        'router_id' => $router->id,
                        'nas_device_id' => $router->nas_device_id ?? null,
                        'hotspot_user_id' => $hotspotId,
                        'customer_service_id' => $customerServiceId,
                        'caller_id' => $mac,
                        'mac_address' => $mac,
                        'address' => $address,
                        'server' => $server,
                        'login_by' => $s['login_by'] ?? null,
                        'uptime' => $s['uptime'] ?? null,
                        'bytes_in' => (int)($s['bytes_in'] ?? 0),
                        'bytes_out' => (int)($s['bytes_out'] ?? 0),
                        'source' => $source,
                        'session_started_at' => $startedAt,
                        'last_seen_at' => $now,
                    ]
                );
            } catch (Throwable $e) {
                Log::warning('OnlineSession Hotspot upsert gagal', ['user' => $user, 'err' => $e->getMessage()]);
            }
        }

        $this->removeStale('hotspot', $router, $keys);

        return $stored;
    }

    public function upsertFromAccounting(RadiusAccounting $acct): ?OnlineSession
    {
        $type = (string)$acct->acct_status_type;
        $proto = strtolower((string)($acct->framed_protocol ?? ''));
        $nasIp = (string)($acct->nas_ip_address ?? '');
        $username = (string)($acct->username ?? '');
        $caller = (string)($acct->calling_station_id ?? '');
        $address = (string)($acct->framed_ip_address ?? '');

        $isHotspot = false;
        $isPppoe = false;

        if ($proto === 'ppp' || $proto === '1' || $proto === 'pppoe') {
            $isPppoe = true;
        } elseif ($proto === 'hotspot' || $proto === 'hs') {
            $isHotspot = true;
        } elseif ((int)$acct->pppoe_user_id > 0) {
            $isPppoe = true;
        } elseif ((int)$acct->hotspot_user_id > 0) {
            $isHotspot = true;
        } else {
            // Check identity directly in database
            try {
                if (Voucher::query()->where('code', $username)->exists()) {
                    $isHotspot = true;
                } elseif (HotspotUser::query()->where('username', $username)->exists()) {
                    $isHotspot = true;
                } elseif (PPPoEUser::query()->where('username', $username)->exists()) {
                    $isPppoe = true;
                } else {
                    $isHotspot = !str_contains($username, '@');
                    $isPppoe = !$isHotspot;
                }
            } catch (Throwable $e) {
                $isHotspot = true;
            }
        }

        $protocol = $isHotspot ? 'hotspot' : 'pppoe';
        $key = OnlineSession::buildSessionKey($protocol, $nasIp, $username, $caller, $address);

        if ($type === 'stop' || $type === 'accounting_off' || $type === 'failed') {
            try {
                OnlineSession::query()
                    ->where('session_key', $key)
                    ->orWhere(function ($q) use ($username, $acct) {
                        $q->where('username', $username)->where('acct_session_id', $acct->acct_session_id);
                    })
                    ->delete();

                // Unconditionally remove from both active session tables so no ghost sessions remain
                HotspotActiveSession::query()->where('user', $username)->delete();
                PppActiveSession::query()->where('name', $username)->delete();
            } catch (Throwable $e) {
                Log::debug('Accounting remove online session', ['err' => $e->getMessage()]);
            }
            return null;
        }

        try {
            $startedAt = $acct->acct_start_time ?? now();

            // Sync legacy active session tables used by web UI
            $exactRouter = !empty($nasIp) ? Router::where('ip_address', $nasIp)->first() : null;
            try {
                $router = $exactRouter ?? Router::first();
                $routerId = $router?->id ?? 1;

                if ($isHotspot && (!empty($caller) || !empty($address))) {
                    HotspotActiveSession::query()->updateOrCreate(
                        ['user' => $username],
                        [
                            'router_id' => $routerId,
                            'mac_address' => $caller,
                            'address' => $address,
                            'uptime' => (string)($acct->acct_session_time ? $acct->acct_session_time . 's' : '0s'),
                            'bytes_in' => (int)($acct->acct_input_octets ?? 0),
                            'bytes_out' => (int)($acct->acct_output_octets ?? 0),
                            'session_started_at' => $startedAt,
                        ]
                    );
                } elseif ($isPppoe && (!empty($caller) || !empty($address))) {
                    PppActiveSession::query()->updateOrCreate(
                        ['name' => $username],
                        [
                            'router_id' => $routerId,
                            'service' => 'pppoe',
                            'caller_id' => $caller,
                            'address' => $address,
                            'uptime' => (string)($acct->acct_session_time ? $acct->acct_session_time . 's' : '0s'),
                            'bytes_in' => (int)($acct->acct_input_octets ?? 0),
                            'bytes_out' => (int)($acct->acct_output_octets ?? 0),
                            'session_started_at' => $startedAt,
                        ]
                    );
                }
            } catch (Throwable $e) {
                Log::debug('Legacy ActiveSession sync error: ' . $e->getMessage());
            }

            return OnlineSession::query()->updateOrCreate(
                ['session_key' => $key],
                [
                    'protocol' => $protocol,
                    'username' => $username,
                    'router_id' => $exactRouter?->id,
                    'nas_device_id' => $acct->nas_device_id,
                    'radius_nas_id' => $acct->radius_nas_id,
                    'pppoe_user_id' => $acct->pppoe_user_id,
                    'hotspot_user_id' => $acct->hotspot_user_id,
                    'customer_service_id' => $acct->customer_service_id,
                    'caller_id' => $caller,
                    'mac_address' => $caller,
                    'address' => $address,
                    'uptime' => (string)($acct->acct_session_time ?? ''),
                    'bytes_in' => (int)($acct->acct_input_octets ?? 0),
                    'bytes_out' => (int)($acct->acct_output_octets ?? 0),
                    'acct_session_id' => $acct->acct_session_id,
                    'source' => 'radius_accounting',
                    'session_started_at' => $startedAt,
                    'last_seen_at' => $acct->received_at ?? now(),
                ]
            );
        } catch (Throwable $e) {
            Log::warning('OnlineSession accounting upsert gagal', ['u' => $username, 'err' => $e->getMessage()]);
            return null;
        }
    }

    private function removeStale(string $protocol, Router $router, array $freshKeys): void
    {
        try {
            $activeUsernames = [];
            if ($protocol === 'pppoe') {
                $activeUsernames = PppActiveSession::withoutGlobalScopes()->where('router_id', $router->id)->pluck('name')->filter()->all();
            } elseif ($protocol === 'hotspot') {
                $activeUsernames = HotspotActiveSession::withoutGlobalScopes()->where('router_id', $router->id)->pluck('user')->filter()->all();
            }

            $query = OnlineSession::withoutGlobalScopes()
                ->where('protocol', $protocol)
                ->where(function ($q) use ($protocol, $router) {
                    $q->where('router_id', $router->id);
                    if (!empty($router->ip_address)) {
                        $q->orWhere('session_key', 'like', "{$protocol}|{$router->ip_address}|%");
                    }
                });

            if (count($freshKeys) > 0) {
                $query->whereNotIn('session_key', $freshKeys);
            }

            // Hapus sesi router_poller yang hilang, maupun radius_accounting yang tidak ada di MikroTik (> 30 detik agar tidak balapan handshake)
            $query->where(function ($q) {
                $q->where('source', 'router_poller')
                    ->orWhere('last_seen_at', '<=', now()->subSeconds(30))
                    ->orWhereNull('last_seen_at');
            })->delete();

            // Tutup juga ghost rows di radius_accounting untuk NAS/router ini yang sudah tidak aktif di MikroTik
            if (!empty($router->ip_address)) {
                $raQuery = RadiusAccounting::withoutGlobalScopes()
                    ->whereNull('acct_stop_time')
                    ->where('nas_ip_address', $router->ip_address)
                    ->where(function ($q) {
                        $cut = now()->subSeconds(60);
                        $q->where('received_at', '<=', $cut)
                            ->orWhere(function ($sq) use ($cut) {
                                $sq->whereNull('received_at')->where('updated_at', '<=', $cut);
                            });
                    });

                if (!empty($activeUsernames)) {
                    $raQuery->whereNotIn('username', $activeUsernames);
                }

                $raQuery->update([
                    'acct_stop_time' => now(),
                    'acct_terminate_cause' => 'Lost-Carrier',
                    'updated_at' => now(),
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('OnlineSession removeStale gagal', ['err' => $e->getMessage()]);
        }
    }

    public function cleanupGhostSessions(): int
    {
        $deleted = 0;
        
        // Poller ghost sessions: no update for 30 mins
        $deleted += OnlineSession::query()
            ->where('source', 'router_poller')
            ->where('last_seen_at', '<', now()->subMinutes(30))
            ->delete();
            
        // Radius accounting ghost sessions: no update for 24 hours
        $deleted += OnlineSession::query()
            ->where('source', 'radius_accounting')
            ->where('last_seen_at', '<', now()->subHours(24))
            ->delete();
            
        return $deleted;
    }
}
