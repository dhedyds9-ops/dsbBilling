<?php

namespace App\Integration\MikroTik\Services;

use App\Integration\MikroTik\Contracts\RouterOSDriverInterface;
use App\Models\ISP\Router;
use Src\Domain\Integration\RetryEngine;

class RouterOSService
{
    public function __construct(
        private RetryEngine $retryEngine
    ) {}

    public function getDriver(Router $router): RouterOSDriverInterface
    {
        $configuredTimeout = (int) ($router->timeout ?? 5);
        $connectTimeout = ($configuredTimeout > 0) ? min(max($configuredTimeout, 2), 6) : 5;

        $config = [
            'host' => $router->ip_address,
            'username' => $router->username,
            'password' => $router->password,
            'port' => $router->api_port ?? 8728,
            'ssl' => $router->use_ssl ?? false,
            'timeout' => $connectTimeout,
        ];

        // Batasi retry agar router mati/terblokir gagal cepat (~5-10 detik) dan tidak membekukan request Livewire ~92 detik
        $fastRetryEngine = new RetryEngine(maxRetries: 2, delayMs: 200);

        return new \App\Integration\MikroTik\Drivers\RouterOSDriver($config, $fastRetryEngine);
    }
}
