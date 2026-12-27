<?php

namespace App\Livewire\Isp\Router\Concerns;

use App\Models\ISP\Router;
use App\Services\Provisioning\RouterProvisioningScriptGenerator;
use App\Services\Provisioning\RouterProvisioningService;

trait HasProvisioningScriptModal
{
    public string $provisioningMode = 'public';
    public string $provisioningVersion = 'v7';
    public string $provisioningVpnProtocol = 'openvpn';
    public string $provisioningUplink = 'ether1';
    public string $provisioningHost = '';
    public string $provisioningVpnIp = '';
    public bool $provisioningVpnFailover = false;
    public string $provisioningFallbackHost = '';
    public string $provisioningFallbackIpsecSecret = '';

    abstract protected function resolveProvisioningRouter(): ?Router;

    protected function initProvisioningOptions(Router $router): void
    {
        $isVpn = str_starts_with((string) ($router->ip_address ?? ''), '10.200.') || !empty($router->vpn_ip);
        $this->provisioningMode = $isVpn ? 'vpn' : 'public';
        $this->provisioningVersion = in_array($router->routeros_version, ['v6', 'v7'], true) ? $router->routeros_version : 'v7';
        $this->provisioningVpnProtocol = in_array($router->vpn_protocol, ['openvpn', 'pptp'], true) ? $router->vpn_protocol : 'openvpn';
        $this->provisioningUplink = 'ether1';
        $host = request()->getHost();
        $this->provisioningHost = ($host === 'localhost' || empty($host)) ? '127.0.0.1' : $host;
        $this->provisioningVpnIp = !empty($router->vpn_ip)
            ? (string) $router->vpn_ip
            : (str_starts_with((string) ($router->ip_address ?? ''), '10.200.')
                ? (string) $router->ip_address
                : app(RouterProvisioningService::class)->allocateNextVpnIp());
    }

    protected function currentProvisioningOptions(): array
    {
        $router = $this->resolveProvisioningRouter();
        $provSvc = app(RouterProvisioningService::class);
        $opts = [
            'connection_mode' => $this->provisioningMode,
            'version' => $this->provisioningVersion,
            'vpn_protocol' => $this->provisioningMode === 'vpn' ? $this->provisioningVpnProtocol : null,
            'host' => trim($this->provisioningHost) ?: null,
            'vpn_ip' => $this->provisioningMode === 'vpn' ? (trim($this->provisioningVpnIp) ?: null) : null,
            'enable_vpn_failover' => ($this->provisioningMode === 'vpn' && $this->provisioningVpnFailover) ? true : null,
            'fallback_vpn_host' => ($this->provisioningMode === 'vpn' && $this->provisioningVpnFailover) ? (trim($this->provisioningFallbackHost) ?: null) : null,
            'fallback_vpn_ipsec_secret' => ($this->provisioningMode === 'vpn' && $this->provisioningVpnFailover) ? (trim($this->provisioningFallbackIpsecSecret) ?: null) : null,
        ];
        if ($router && $router->exists) {
            $opts['callback_url'] = $provSvc->buildCallbackUrl($router);
            if ($this->provisioningMode === 'vpn') {
                $vpnCreds = $provSvc->ensureVpnCredentials($router, $this->provisioningVpnProtocol);
                $opts['vpn_username'] = $vpnCreds['vpn_username'];
                $opts['vpn_password'] = $vpnCreds['vpn_password'];
            }
        }
        return array_filter($opts, static fn ($v) => $v !== null && $v !== '');
    }

    public function refreshProvisioningOutput(): void
    {
        $router = $this->resolveProvisioningRouter();
        if (!$router) {
            return;
        }

        $options = $this->currentProvisioningOptions();
        $uplink = trim($this->provisioningUplink) ?: 'ether1';
        $generator = app(RouterProvisioningScriptGenerator::class);

        $this->provisioningRawScript = $generator->generateScript($router, $uplink, $options);
        if (!empty($this->provisioningToken)) {
            $this->provisioningOneLiner = RouterProvisioningScriptGenerator::buildOneLineFetchCommand(
                url('/api/v1/provision/router'),
                (string) $this->provisioningToken,
                $uplink,
                $options
            );
        }
    }

    public function updatedProvisioningMode(): void
    {
        $this->refreshProvisioningOutput();
    }

    public function updatedProvisioningVersion(): void
    {
        $this->refreshProvisioningOutput();
    }

    public function updatedProvisioningVpnProtocol(): void
    {
        $this->refreshProvisioningOutput();
    }

    public function updatedProvisioningUplink(): void
    {
        $this->refreshProvisioningOutput();
    }

    public function updatedProvisioningHost(): void
    {
        $this->refreshProvisioningOutput();
    }

    public function updatedProvisioningVpnIp(): void
    {
        $this->refreshProvisioningOutput();
    }

    public function updatedProvisioningVpnFailover(): void
    {
        $this->refreshProvisioningOutput();
    }

    public function updatedProvisioningFallbackHost(): void
    {
        $this->refreshProvisioningOutput();
    }

    public function updatedProvisioningFallbackIpsecSecret(): void
    {
        $this->refreshProvisioningOutput();
    }

    public function regenerateProvisioningApiCredentials(): void
    {
        $router = $this->resolveProvisioningRouter();
        if (!$router) {
            return;
        }

        $creds = RouterProvisioningScriptGenerator::generateApiCredentials($router);
        $router->update([
            'username' => $creds['username'],
            'password' => $creds['password'],
        ]);

        $this->refreshProvisioningOutput();
        session()->flash('success', "Akun API baru ({$creds['username']}) berhasil dibuat untuk router {$router->name} tanpa mengubah user admin MikroTik lain.");
    }

    protected function openModalWithOptions(Router $router): void
    {
        $this->initProvisioningOptions($router);
        $service = app(RouterProvisioningService::class);
        $data = $service->prepareProvisioningModalData(
            $router,
            auth()->id() ?? 1,
            url('/api/v1/provision/router'),
            trim($this->provisioningUplink) ?: 'ether1',
            $this->currentProvisioningOptions()
        );

        $this->provisioningToken = $data['token'];
        $this->provisioningExpires = $data['expires'];
        $this->provisioningRawScript = $data['raw_script'];
        $this->provisioningOneLiner = $data['one_liner'];
        $this->modalTab = 'oneline';
        $this->showProvisioningModal = true;
    }
}
