<?php

namespace App\Services\Keuangan;

use App\Models\Setting;
use App\Models\User;

/**
 * Single Source of Truth untuk perhitungan komisi SALES.
 *
 * Komisi sales = persen efektif × harga jual paket.
 * Persen efektif: override per-user (users.commission_percent) → setting global
 * `sales_commission_percent` → 0. Selaras dengan pola ResellerCommissionService.
 */
class SalesCommissionService
{
    public const GLOBAL_SETTING_KEY = 'sales_commission_percent';

    public function getGlobalCommissionPercent(): float
    {
        return $this->clampPercent((float) Setting::getValue(self::GLOBAL_SETTING_KEY, 0));
    }

    public function resolveEffectivePercent(?User $sales = null): float
    {
        if ($sales && $sales->commission_percent !== null) {
            return $this->clampPercent((float) $sales->commission_percent);
        }

        return $this->getGlobalCommissionPercent();
    }

    /**
     * Hitung komisi sales dari harga jual paket.
     *
     * Tanpa sales (tidak ada penerima komisi) => 0, meskipun setting global terisi.
     */
    public function calculateCommission(float $sellingPrice, ?User $sales = null): float
    {
        if ($sales === null || $sellingPrice <= 0) {
            return 0.0;
        }

        $pct = $this->resolveEffectivePercent($sales);

        return max(0.0, round($sellingPrice * ($pct / 100), 2));
    }

    /**
     * Helper: komisi untuk sebuah customer (mengikuti sales_id customer).
     */
    public function calculateForCustomer(float $sellingPrice, ?\App\Models\CRM\Customer $customer = null): float
    {
        return $this->calculateCommission($sellingPrice, $customer?->sales);
    }

    private function clampPercent(float $value): float
    {
        return max(0.0, min(100.0, round($value, 2)));
    }
}
