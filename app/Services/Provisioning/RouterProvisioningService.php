<?php

namespace App\Services\Provisioning;

use App\Models\ISP\Router;
use App\Models\Provisioning\RouterProvisioningSession;
use Illuminate\Support\Str;

class RouterProvisioningService
{
    private RouterProvisioningScriptGenerator $scriptGenerator;

    public function __construct(RouterProvisioningScriptGenerator $scriptGenerator)
    {
        $this->scriptGenerator = $scriptGenerator;
    }

    public function generateSession(Router $router, int $userId): RouterProvisioningSession
    {
        // Revoke all pending sessions for this router
        RouterProvisioningSession::where('router_id', $router->id)
            ->whereIn('status', ['PENDING', 'GENERATED'])
            ->update(['status' => 'REVOKED', 'revoked_at' => now()]);

        // Cryptographically secure token
        $rawToken = Str::random(40);
        $tokenHash = hash('sha256', $rawToken);

        $session = RouterProvisioningSession::create([
            'uuid' => (string) Str::uuid(),
            'router_id' => $router->id,
            'token_hash' => $tokenHash,
            'status' => 'GENERATED',
            'expires_at' => now()->addMinutes(15),
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);

        // Attach the raw token dynamically (not saved to DB) so the UI can display it ONCE
        $session->raw_token = $rawToken;

        return $session;
    }

    /**
     * Alokasikan IP VPN unik dari subnet 10.200.0.0/16 (mulai 10.200.0.10 ke atas, melewati .1 server).
     */
    public function allocateNextVpnIp(): string
    {
        $used = [];
        $rows = Router::withTrashed()->get(['ip_address', 'vpn_ip']);
        foreach ($rows as $r) {
            if (!empty($r->vpn_ip)) {
                $used[trim((string) $r->vpn_ip)] = true;
            }
            if (!empty($r->ip_address) && str_starts_with((string) $r->ip_address, '10.200.')) {
                $used[trim((string) $r->ip_address)] = true;
            }
        }

        for ($third = 0; $third <= 254; $third++) {
            $startFourth = ($third === 0) ? 10 : 2;
            for ($fourth = $startFourth; $fourth <= 254; $fourth++) {
                $candidate = "10.200.{$third}.{$fourth}";
                if (!isset($used[$candidate])) {
                    return $candidate;
                }
            }
        }

        return '10.200.0.' . random_int(100, 254);
    }

    /**
     * Pastikan router mode Auto-VPN memiliki VPN IP dan kredensial tunnel yang persisten.
     *
     * @return array{vpn_ip: string, vpn_protocol: string, vpn_username: string, vpn_password: string}
     */
    public function ensureVpnCredentials(Router $router, string $protocol = 'openvpn'): array
    {
        $normalizedProtocol = in_array(strtolower($protocol), ['openvpn', 'pptp'], true)
            ? strtolower($protocol)
            : 'openvpn';

        $vpnIp = trim((string) ($router->vpn_ip ?? ''));
        if ($vpnIp === '') {
            $vpnIp = str_starts_with((string) ($router->ip_address ?? ''), '10.200.')
                ? trim((string) $router->ip_address)
                : $this->allocateNextVpnIp();
        }

        $slug = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) ($router->name ?: 'router')) ?: 'router');
        $slug = substr($slug, 0, 18) ?: 'router';
        $vpnUser = trim((string) ($router->vpn_username ?? ''));
        if ($vpnUser === '') {
            $vpnUser = 'dsb-vpn-' . $slug . ($router->id ? ('-' . $router->id) : '');
        }

        $vpnPass = trim((string) ($router->vpn_password ?? ''));
        if ($vpnPass === '') {
            $vpnPass = Str::random(14);
        }

        $updates = [];
        if ($router->vpn_ip !== $vpnIp) $updates['vpn_ip'] = $vpnIp;
        if ($router->vpn_protocol !== $normalizedProtocol) $updates['vpn_protocol'] = $normalizedProtocol;
        if ($router->vpn_username !== $vpnUser) $updates['vpn_username'] = $vpnUser;
        if ($router->vpn_password !== $vpnPass) $updates['vpn_password'] = $vpnPass;
        if (empty($router->ip_address)) $updates['ip_address'] = $vpnIp;

        if ($router->exists && !empty($updates)) {
            $router->update($updates);
        }

        return [
            'vpn_ip' => $vpnIp,
            'vpn_protocol' => $normalizedProtocol,
            'vpn_username' => $vpnUser,
            'vpn_password' => $vpnPass,
        ];
    }

    public function generateCallbackSignature(Router $router): string
    {
        return hash_hmac('sha256', $router->id . '|' . $router->code, (string) config('app.key'));
    }

    public function verifyCallbackSignature(Router $router, string $signature): bool
    {
        if ($signature === '') {
            return false;
        }
        return hash_equals($this->generateCallbackSignature($router), $signature);
    }

    public function buildCallbackUrl(Router $router): string
    {
        return rtrim((string) config('app.url', url('/')), '/')
            . '/api/v1/provision/router/callback?router='
            . $router->id
            . '&sig='
            . $this->generateCallbackSignature($router);
    }

    /**
     * Resolve effective provisioning options with automatic VPN detection when router uses 10.200.x.x or auto_vpn.
     */
    public function resolveOptions(Router $router, array $options = []): array
    {
        $resolved = $options;

        if (empty($resolved['connection_mode'])) {
            $isRouterVpn = ($router->connection_mode === 'auto_vpn')
                || str_starts_with((string) ($router->ip_address ?? ''), '10.200.')
                || !empty($router->vpn_ip);
            $resolved['connection_mode'] = $isRouterVpn ? 'vpn' : 'public';
        }

        if (empty($resolved['version']) && in_array($router->routeros_version, ['v6', 'v7'], true)) {
            $resolved['version'] = $router->routeros_version;
        }

        if ($resolved['connection_mode'] === 'vpn') {
            $proto = $resolved['vpn_protocol'] ?? ($router->vpn_protocol ?: 'openvpn');
            $vpnCreds = $this->ensureVpnCredentials($router, $proto);
            $resolved['vpn_protocol'] = $vpnCreds['vpn_protocol'];
            $resolved['vpn_ip'] = $resolved['vpn_ip'] ?? $vpnCreds['vpn_ip'];
            $resolved['vpn_username'] = $resolved['vpn_username'] ?? $vpnCreds['vpn_username'];
            $resolved['vpn_password'] = $resolved['vpn_password'] ?? $vpnCreds['vpn_password'];
        }

        if ($router->exists && empty($resolved['callback_url'])) {
            $resolved['callback_url'] = $this->buildCallbackUrl($router);
        }

        return $resolved;
    }

    public function consumeTokenAndGenerateScript(string $rawToken, string $uplinkInterface = 'ether1', array $options = []): string
    {
        $tokenHash = hash('sha256', $rawToken);

        $session = RouterProvisioningSession::where('token_hash', $tokenHash)->first();

        if (!$session) {
            abort(404, 'PROVISIONING_TOKEN_INVALID');
        }

        if (!$session->isValid()) {
            abort(403, 'PROVISIONING_TOKEN_EXPIRED_OR_USED');
        }

        $session->update([
            'status' => 'BOOTSTRAPPED',
            'used_at' => now(),
        ]);

        $router = $session->router;
        $resolvedOptions = $this->resolveOptions($router, $options);

        return $this->scriptGenerator->generateScript($router, $uplinkInterface, $resolvedOptions);
    }

    public function prepareProvisioningModalData(Router $router, int $userId, string $bootstrapUrl, string $uplinkInterface = 'ether1', array $options = []): array
    {
        $session = $this->generateSession($router, $userId);
        $resolvedOptions = $this->resolveOptions($router, $options);

        return [
            'token' => $session->raw_token,
            'expires' => $session->expires_at->diffForHumans(),
            'options' => $resolvedOptions,
            'raw_script' => $this->scriptGenerator->generateScript($router, $uplinkInterface, $resolvedOptions),
            'one_liner' => RouterProvisioningScriptGenerator::buildOneLineFetchCommand($bootstrapUrl, $session->raw_token, $uplinkInterface, $resolvedOptions),
        ];
    }
}
