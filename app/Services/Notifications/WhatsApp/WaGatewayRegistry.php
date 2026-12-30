<?php

declare(strict_types=1);

namespace App\Services\Notifications\WhatsApp;

use App\Services\Notifications\WhatsApp\Contracts\WaGatewayDriverInterface;
use App\Services\Notifications\WhatsApp\Drivers\AlijayaWaDriver;
use App\Services\Notifications\WhatsApp\Drivers\BaileysRestWaDriver;
use App\Services\Notifications\WhatsApp\Drivers\FonnteWaDriver;
use App\Services\Notifications\WhatsApp\Drivers\MpwaWaDriver;
use App\Services\Notifications\WhatsApp\Drivers\QontakWaDriver;
use App\Services\Pengaturan\WhatsAppGatewaySettingsService;

/**
 * SSOT: WhatsApp Gateway Registry.
 *
 * Strategy Pattern: 4 Driver = Fonnte | MPWA | Baileys | Qontak.
 * Lazily instantiate + inject config via driver.withConfig().
 */
final class WaGatewayRegistry
{
    private const DRIVERS = [
        'fonnte' => FonnteWaDriver::class,
        'alijaya' => AlijayaWaDriver::class,
        'mpwa' => MpwaWaDriver::class,
        'baileys' => BaileysRestWaDriver::class,
        'qontak' => QontakWaDriver::class,
    ];

    /** @var array<string, WaGatewayDriverInterface> */
    private array $instances = [];

    public function __construct(
        private readonly WhatsAppGatewaySettingsService $settings,
    ) {}

    public function get(string $name): ?WaGatewayDriverInterface
    {
        if (!isset(self::DRIVERS[$name])) return null;
        if (isset($this->instances[$name])) return $this->instances[$name];

        /** @var class-string<WaGatewayDriverInterface> $class */
        $class = self::DRIVERS[$name];
        $instance = new $class();
        $cfg = $this->settings->get($name);
        if (count($cfg) > 0) $instance->withConfig($cfg);
        $this->instances[$name] = $instance;
        return $instance;
    }

    /**
     * Primary driver = provider aktif yang dipilih di menu Pengaturan WhatsApp
     * (setting 'whatsapp.connection.provider'), fallback ke fonnte.
     */
    public function primary(): ?WaGatewayDriverInterface
    {
        $provider = strtolower((string)($this->settings->all()['provider'] ?? ''));
        if ($provider === '') {
            $provider = (string)config('whatsapp.default_driver', 'fonnte');
        }

        $primary = $this->get($provider);
        if ($primary) return $primary;
        foreach (array_keys(self::DRIVERS) as $k) {
            $d = $this->get($k);
            if ($d) return $d;
        }
        return null;
    }

    public function all(): array
    {
        $out = [];
        foreach (array_keys(self::DRIVERS) as $k) {
            $out[$k] = $this->get($k);
        }
        return array_filter($out);
    }

    public function allDriverKeys(): array { return array_keys(self::DRIVERS); }
}
