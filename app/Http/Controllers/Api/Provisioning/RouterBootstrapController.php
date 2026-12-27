<?php

namespace App\Http\Controllers\Api\Provisioning;

use App\Http\Controllers\Controller;
use App\Models\ISP\RadiusNas;
use App\Models\ISP\Router;
use App\Services\ISP\MonitoringService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use App\Services\Provisioning\RouterProvisioningService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RouterBootstrapController extends Controller
{
    public function bootstrap(Request $request, RouterProvisioningService $service)
    {
        $token = $request->bearerToken() ?: $request->input('token') ?: $request->query('token');
        $uplink = $request->input('uplink') ?: $request->query('uplink', 'ether1');
        $options = array_filter([
            'connection_mode' => $request->input('mode') ?: $request->query('mode'),
            'version' => $request->input('version') ?: $request->query('version'),
            'vpn_protocol' => $request->input('vpn_protocol') ?: $request->query('vpn_protocol'),
            'host' => $request->input('host') ?: $request->query('host'),
            'vpn_ip' => $request->input('vpn_ip') ?: $request->query('vpn_ip'),
            'enable_vpn_failover' => filter_var($request->input('vpn_failover') ?: $request->query('vpn_failover'), FILTER_VALIDATE_BOOLEAN) ?: null,
            'fallback_vpn_host' => $request->input('fallback_host') ?: $request->query('fallback_host'),
            'fallback_vpn_ipsec_secret' => $request->input('fallback_ipsec') ?: $request->query('fallback_ipsec'),
        ], static fn ($v) => $v !== null && $v !== '');

        if (!$token) {
            return response('Missing token', 400);
        }

        try {
            Log::info('ROUTER_PROVISIONING_STARTED', ['ip' => $request->ip()]);
            
            $script = $service->consumeTokenAndGenerateScript($token, $uplink, $options);
            
            Log::info('ROUTER_CONFIGURATION_APPLIED', ['ip' => $request->ip()]);
            
            return response($script, 200)->header('Content-Type', 'text/plain');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            Log::warning('ROUTER_PROVISIONING_FAILED', ['ip' => $request->ip(), 'msg' => $e->getMessage()]);
            return response($e->getMessage(), $e->getStatusCode());
        } catch (\Throwable $e) {
            Log::warning('ROUTER_PROVISIONING_FAILED', ['ip' => $request->ip(), 'msg' => $e->getMessage()]);
            $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? $e->getCode() : 400;
            return response($e->getMessage(), $code);
        }
    }

    /**
     * Endpoint callback / heartbeat otomatis yang dipanggil oleh skrip MikroTik setelah eksekusi selesai.
     * Memperbarui IP, versi RouterOS, model board, hostname identity, last_seen_at, dan status online.
     */
    public function callback(Request $request, RouterProvisioningService $service)
    {
        $routerId = (int) ($request->input('router') ?? $request->query('router', 0));
        $sig = trim((string) ($request->input('sig') ?? $request->query('sig', '')));

        if ($routerId <= 0 || $sig === '') {
            return response()->json(['success' => false, 'message' => 'Missing router or signature'], 400);
        }

        $router = Router::withoutGlobalScopes()->find($routerId);
        if (!$router) {
            return response()->json(['success' => false, 'message' => 'Router not found'], 404);
        }

        if (!$service->verifyCallbackSignature($router, $sig)) {
            return response()->json(['success' => false, 'message' => 'Invalid signature'], 403);
        }

        $rosRaw = trim((string) ($request->input('ros') ?? $request->query('ros', '')));
        $boardRaw = trim((string) ($request->input('board') ?? $request->query('board', '')));
        $identityRaw = trim((string) ($request->input('identity') ?? $request->query('identity', '')));
        $callerIp = trim((string) $request->ip());

        $updates = [
            'last_seen_at' => now(),
            'provisioned_at' => now(),
            'status' => 'active',
        ];

        if ($rosRaw !== '') {
            if (str_starts_with($rosRaw, '6.')) {
                $updates['routeros_version'] = 'v6';
            } elseif (str_starts_with($rosRaw, '7.')) {
                $updates['routeros_version'] = 'v7';
            }
        }

        if ($boardRaw !== '' && empty($router->model)) {
            $updates['model'] = $boardRaw;
        }
        if ($identityRaw !== '' && \Illuminate\Support\Facades\Schema::hasColumn('routers', 'hostname')) {
            $updates['hostname'] = $identityRaw;
        }

        // Update IP address otomatis jika router mode manual belum punya IP / masih localhost,
        // atau jika callback datang dari IP VPN tunnel 10.200.x.x.
        if (filter_var($callerIp, FILTER_VALIDATE_IP)) {
            $isVpnCaller = str_starts_with($callerIp, '10.200.');
            if ($isVpnCaller) {
                $updates['vpn_ip'] = $callerIp;
                if ($router->connection_mode === 'auto_vpn' || empty($router->ip_address) || str_starts_with((string) $router->ip_address, '10.200.')) {
                    $updates['ip_address'] = $callerIp;
                }
            } elseif (empty($router->ip_address) || $router->ip_address === '127.0.0.1') {
                $updates['ip_address'] = $callerIp;
            }
        }

        $router->update($updates);
        $router->refresh();

        if (!empty($router->ip_address)) {
            try {
                $nas = RadiusNas::withoutGlobalScopes()->where('nas_ip_address', $router->ip_address)->first();
                if (!$nas) {
                    $nas = new RadiusNas();
                    $nas->uuid = (string) Str::uuid();
                    $nas->created_by = $router->created_by;
                }
                $nas->nas_name = $router->name;
                $nas->nas_ip_address = $router->ip_address;
                $nas->nas_secret = $router->radius_secret ?: \App\Services\Provisioning\RouterProvisioningScriptGenerator::resolveRadiusSecret();
                $nas->nas_type = 'mikrotik';
                $nas->status = 'active';
                $nas->updated_by = $router->updated_by ?? $router->created_by;
                $nas->save();
            } catch (\Throwable $e) {
                Log::warning('Router callback RadiusNas sync failed', ['router_id' => $router->id, 'err' => $e->getMessage()]);
            }
        }

        try {
            $cacheKey = MonitoringService::getCacheKey($router);
            $cached = Cache::get($cacheKey, []);
            $cached['is_online'] = true;
            $cached['last_updated'] = now()->timestamp;
            Cache::put($cacheKey, $cached, now()->addMinutes(15));
        } catch (\Throwable $e) {}

        Log::info('ROUTER_PROVISIONING_CALLBACK_OK', [
            'router_id' => $router->id,
            'ip' => $callerIp,
            'ros' => $rosRaw,
            'identity' => $identityRaw,
        ]);

        return response()->json([
            'success' => true,
            'router_id' => $router->id,
            'ip_address' => $router->ip_address,
            'routeros_version' => $router->routeros_version,
        ]);
    }
}
