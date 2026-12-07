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
     * Resolve effective provisioning options with automatic VPN detection when router uses 10.200.x.x.
     */
    public function resolveOptions(Router $router, array $options = []): array
    {
        $resolved = $options;

        if (empty($resolved['connection_mode'])) {
            $isRouterVpn = str_starts_with((string) ($router->ip_address ?? ''), '10.200.')
                || !empty($router->vpn_ip);
            $resolved['connection_mode'] = $isRouterVpn ? 'vpn' : 'public';
        }

        if (empty($resolved['version']) && in_array($router->routeros_version, ['v6', 'v7'], true)) {
            $resolved['version'] = $router->routeros_version;
        }

        if ($resolved['connection_mode'] === 'vpn' && empty($resolved['vpn_protocol'])) {
            $resolved['vpn_protocol'] = 'openvpn';
        }

        if ($resolved['connection_mode'] === 'vpn' && empty($resolved['vpn_ip'])) {
            if (!empty($router->vpn_ip)) {
                $resolved['vpn_ip'] = $router->vpn_ip;
            } elseif (str_starts_with((string) ($router->ip_address ?? ''), '10.200.')) {
                $resolved['vpn_ip'] = $router->ip_address;
            }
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
