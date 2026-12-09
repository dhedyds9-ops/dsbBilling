<?php

namespace App\Imports\Concerns;

use App\Models\ISP\NasDevice;
use App\Models\ISP\Router;
use App\Models\ISP\ServiceProfile;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

trait ResolvesImportEntities
{
    protected ?Collection $cachedServiceProfiles = null;
    protected ?Collection $cachedRouters = null;
    protected ?Collection $cachedNasDevices = null;
    protected ?Collection $cachedUsers = null;

    protected function cleanCellValue(mixed $val): ?string
    {
        if ($val === null) {
            return null;
        }
        $trimmed = trim((string) $val);
        if ($trimmed === '') {
            return null;
        }
        $cleaned = ltrim($trimmed, "`'");
        return ($cleaned === '' || $cleaned === '-') ? null : $cleaned;
    }

    protected function normalizeRowKeys(iterable $row): array
    {
        $norm = [];
        foreach ($row as $k => $v) {
            $cleanK = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $k));
            if ($cleanK !== '') {
                $norm[$cleanK] = $this->cleanCellValue($v);
            }
        }
        return $norm;
    }

    protected function getEffectiveResellerIdFromUser(): ?int
    {
        if ($this->user && method_exists($this->user, 'getEffectiveResellerId')) {
            return $this->user->getEffectiveResellerId();
        }
        return null;
    }

    protected function getOperatorUserId(): ?int
    {
        return $this->user?->id ?? Auth::id();
    }

    protected function getOperatorBranchId(): ?int
    {
        return $this->user?->branch_id ?? Auth::user()?->branch_id ?? null;
    }

    protected function getCachedServiceProfiles(): Collection
    {
        if ($this->cachedServiceProfiles === null) {
            $this->cachedServiceProfiles = ServiceProfile::withoutGlobalScopes()->get();
        }
        return $this->cachedServiceProfiles;
    }

    protected function resolveServiceProfile(
        ?string $rawName,
        array $preferredTypes = [],
        bool $allowFallback = true
    ): ?ServiceProfile {
        $profiles = $this->getCachedServiceProfiles();
        if ($profiles->isEmpty()) {
            return null;
        }

        if ($rawName !== null && trim($rawName) !== '') {
            if (is_numeric(trim($rawName))) {
                $byId = $profiles->firstWhere('id', (int) trim($rawName));
                if ($byId) {
                    return $byId;
                }
            }

            $exact = $profiles->firstWhere('name', $rawName);
            if ($exact) {
                return $exact;
            }

            $lowerTrim = mb_strtolower(trim($rawName));
            $ci = $profiles->first(fn ($sp) => mb_strtolower(trim((string) $sp->name)) === $lowerTrim);
            if ($ci) {
                return $ci;
            }

            $strippedSearch = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $rawName));
            if ($strippedSearch !== '') {
                $strippedExact = $profiles->first(
                    fn ($sp) => strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $sp->name)) === $strippedSearch
                );
                if ($strippedExact) {
                    return $strippedExact;
                }

                $strippedContains = $profiles->first(
                    fn ($sp) => str_contains(
                        strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $sp->name)),
                        $strippedSearch
                    )
                );
                if ($strippedContains) {
                    return $strippedContains;
                }
            }

            if (!$allowFallback) {
                return null;
            }
        } elseif (!$allowFallback) {
            return null;
        }

        if (!empty($preferredTypes)) {
            $lowerTypes = array_map('strtolower', $preferredTypes);
            $byType = $profiles->first(
                fn ($sp) => in_array(strtolower((string) ($sp->service_type ?? '')), $lowerTypes, true)
            );
            if ($byType) {
                return $byType;
            }
        }

        return $profiles->first();
    }

    protected function getCachedRouters(): Collection
    {
        if ($this->cachedRouters === null) {
            $this->cachedRouters = Router::withoutGlobalScopes()->get();
        }
        return $this->cachedRouters;
    }

    protected function resolveRouter(?string $rawName): ?Router
    {
        if ($rawName === null || trim($rawName) === '') {
            return null;
        }

        $routers = $this->getCachedRouters();
        $trimmed = trim($rawName);

        if (is_numeric($trimmed)) {
            $byId = $routers->firstWhere('id', (int) $trimmed);
            if ($byId) {
                return $byId;
            }
        }

        $lower = mb_strtolower($trimmed);
        return $routers->firstWhere('name', $trimmed)
            ?? $routers->first(fn ($r) => mb_strtolower(trim((string) $r->name)) === $lower)
            ?? $routers->firstWhere('ip_address', $trimmed);
    }

    protected function getCachedNasDevices(): Collection
    {
        if ($this->cachedNasDevices === null) {
            $this->cachedNasDevices = NasDevice::withoutGlobalScopes()->get();
        }
        return $this->cachedNasDevices;
    }

    /**
     * Resolve nas_device_id safely against nas_devices table (avoid FK violation with routers.id).
     */
    protected function resolveNasDeviceId(?string $rawName): ?int
    {
        if ($rawName === null || trim($rawName) === '') {
            return null;
        }

        $nasDevices = $this->getCachedNasDevices();
        $trimmed = trim($rawName);

        if (is_numeric($trimmed)) {
            $byId = $nasDevices->firstWhere('id', (int) $trimmed);
            if ($byId) {
                return $byId->id;
            }
        }

        $lower = mb_strtolower($trimmed);
        $nas = $nasDevices->firstWhere('name', $trimmed)
            ?? $nasDevices->first(fn ($n) => mb_strtolower(trim((string) $n->name)) === $lower)
            ?? $nasDevices->firstWhere('ip_address', $trimmed);

        if ($nas) {
            return $nas->id;
        }

        // Fallback: if Excel contains a Router name, map via Router IP -> NasDevice IP
        $router = $this->resolveRouter($trimmed);
        if ($router && !empty($router->ip_address)) {
            $nasByIp = $nasDevices->firstWhere('ip_address', $router->ip_address);
            if ($nasByIp) {
                return $nasByIp->id;
            }
        }

        return null;
    }

    protected function resolveResellerId(?string $rawName, ?int $enforcedResellerId = null): ?int
    {
        if ($enforcedResellerId) {
            return $enforcedResellerId;
        }
        if ($rawName === null || trim($rawName) === '' || trim($rawName) === '-') {
            return null;
        }

        if ($this->cachedUsers === null) {
            $this->cachedUsers = User::withoutGlobalScopes()->get(['id', 'name', 'email', 'username']);
        }

        $trimmed = trim($rawName);
        if (is_numeric($trimmed)) {
            $byId = $this->cachedUsers->firstWhere('id', (int) $trimmed);
            if ($byId) {
                return $byId->id;
            }
        }

        $lower = mb_strtolower($trimmed);
        $matched = $this->cachedUsers->first(
            fn ($u) => mb_strtolower(trim((string) $u->name)) === $lower
                || mb_strtolower(trim((string) ($u->email ?? ''))) === $lower
                || mb_strtolower(trim((string) ($u->username ?? ''))) === $lower
        );

        return $matched?->id;
    }

    protected function safeLogError(string $message, array $context = []): void
    {
        try {
            Log::error($message, $context);
        } catch (\Throwable) {
            // Jangan biarkan error izin file log menutupi pesan error validasi/import asli
        }
    }
}
