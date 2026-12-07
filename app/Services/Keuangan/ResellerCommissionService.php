<?php

namespace App\Services\Keuangan;

use App\Models\Setting;
use App\Models\User;

/**
 * Single Source of Truth for reseller commission percentage resolution
 * and reseller settlement/buy price computation.
 */
class ResellerCommissionService
{
    public const GLOBAL_SETTING_KEY = 'reseller_commission_percent';

    public function getGlobalCommissionPercent(): float
    {
        return $this->clampPercent((float) Setting::getValue(self::GLOBAL_SETTING_KEY, 0));
    }

    public function resolveEffectivePercent(?User $reseller = null): float
    {
        if ($reseller && $reseller->commission_percent !== null) {
            return $this->clampPercent((float) $reseller->commission_percent);
        }

        return $this->getGlobalCommissionPercent();
    }

    /**
     * Resolve effective reseller buy/settlement price (setoran ke pusat).
     *
     * Precedence:
     * 1. Explicit per-reseller commission_percent override (when non-null on User)
     * 2. Explicit package reseller buy price (when > 0 and < unitPrice)
     * 3. Global Admin reseller_commission_percent setting (when > 0)
     * 4. Fallback to unitPrice (0% commission)
     */
    public function resolveResellerSettlementPrice(
        float $unitPrice,
        float $explicitResellerPrice = 0.0,
        ?User $reseller = null
    ): float {
        if ($unitPrice <= 0) {
            return 0.0;
        }

        if ($reseller && $reseller->commission_percent !== null) {
            return $this->calculateResellerBuyPriceFromPercent($unitPrice, (float) $reseller->commission_percent);
        }

        if ($explicitResellerPrice > 0 && $explicitResellerPrice < $unitPrice) {
            return round($explicitResellerPrice, 2);
        }

        $globalPercent = $this->getGlobalCommissionPercent();
        if ($globalPercent > 0) {
            return $this->calculateResellerBuyPriceFromPercent($unitPrice, $globalPercent);
        }

        return $explicitResellerPrice > 0 ? round($explicitResellerPrice, 2) : round($unitPrice, 2);
    }

    public function calculateCommission(
        float $unitPrice,
        float $explicitResellerPrice = 0.0,
        ?User $reseller = null
    ): float {
        if ($unitPrice <= 0) {
            return 0.0;
        }

        $settlementPrice = $this->resolveResellerSettlementPrice($unitPrice, $explicitResellerPrice, $reseller);

        return max(0.0, round($unitPrice - $settlementPrice, 2));
    }

    public function calculateResellerBuyPriceFromPercent(float $basePrice, float $commissionPercent): float
    {
        if ($basePrice <= 0) {
            return 0.0;
        }

        $pct = $this->clampPercent($commissionPercent);
        return max(0.0, round($basePrice * (1 - ($pct / 100)), 2));
    }

    public function inferPercentFromPrices(float $basePrice, float $resellerBuyPrice): float
    {
        if ($basePrice <= 0) {
            return 0.0;
        }

        $margin = max(0.0, $basePrice - max(0.0, $resellerBuyPrice));
        return $this->clampPercent(round(($margin / $basePrice) * 100, 2));
    }

    private function clampPercent(float $value): float
    {
        return max(0.0, min(100.0, round($value, 2)));
    }
}
