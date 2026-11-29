<?php

declare(strict_types=1);

namespace App\Services\Workforce;

use App\Models\AuditLog;
use App\Models\CRM\Customer;
use App\Models\ISP\Onu;
use App\Models\User;
use App\Models\Workforce\WorkOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * SSOT: Auto-Close Rule Engine for dsBilling Unified Field Service (SPK).
 *
 * Menerapkan evaluasi otomatis terhadap kelayakan penyelesaian pekerjaan lapangan:
 * 1. Kategori Pekerjaan (Rutin vs Kritis/Wajib QC Manusia)
 * 2. Ambang Redaman Optik RX (GPON / EPON Device Profile)
 * 3. Status Perangkat ONT TR-069 via GenieACS / OLT
 * 4. Sesi Autentikasi PPPoE aktif pada MikroTik / FreeRADIUS
 * 5. Kelengkapan Dokumentasi Foto & Tanda Tangan Pelanggan
 * 6. Rekonsiliasi Material Bagasi Teknisi
 *
 * TAHAP 1: SHADOW MODE (Hanya evaluasi dan catat kelayakan, TIDAK mengubah status secara otomatis).
 */
class AutoCloseRuleEngine
{
    public const MODE_SHADOW = 'shadow';
    public const MODE_ACTIVE = 'active';

    public const RESULT_PASS = 'PASS';
    public const RESULT_FAIL = 'FAIL';
    public const RESULT_PENDING = 'PENDING';

    /**
     * Kategori kritis yang WAJIB selalu melalui QC manual supervisor.
     */
    protected const CRITICAL_CATEGORIES = [
        'backbone',
        'odc_splice',
        'odc',
        'olt',
        'olt_incident',
        'mass_outage',
        'gangguan_massal',
        'infrastructure',
        'server',
        'core',
    ];

    /**
     * Dapatkan mode operasional saat ini ('shadow' atau 'active').
     */
    public function getMode(): string
    {
        return (string) config('field_service.auto_close_mode', self::MODE_SHADOW);
    }

    /**
     * Evaluasi kelayakan auto-close untuk SPK tertentu.
     *
     * @param WorkOrder $workOrder
     * @param array $options
     * @return array
     */
    public function evaluate(WorkOrder $workOrder, array $options = []): array
    {
        $mode = $options['mode'] ?? $this->getMode();
        $checks = [];
        $overallPass = true;

        // 1. Evaluasi Kategori Pekerjaan
        $categoryCheck = $this->checkCategoryEligibility($workOrder);
        $checks['category'] = $categoryCheck;
        if (!$categoryCheck['passed']) {
            $overallPass = false;
        }

        // 2. Evaluasi Ambang Redaman Optik (RX Power)
        $opticalCheck = $this->checkOpticalPowerThreshold($workOrder);
        $checks['optical_power'] = $opticalCheck;
        if (!$opticalCheck['passed']) {
            $overallPass = false;
        }

        // 3. Evaluasi Status Perangkat TR-069 / GenieACS
        $tr069Check = $this->checkTr069Status($workOrder);
        $checks['tr069_connectivity'] = $tr069Check;
        if (!$tr069Check['passed']) {
            $overallPass = false;
        }

        // 4. Evaluasi Sesi PPPoE / FreeRADIUS
        $pppoeCheck = $this->checkPppoeSession($workOrder);
        $checks['pppoe_session'] = $pppoeCheck;
        if (!$pppoeCheck['passed']) {
            $overallPass = false;
        }

        // 5. Evaluasi Kelengkapan Dokumentasi Foto & Tanda Tangan
        $docCheck = $this->checkDocumentationCompleteness($workOrder);
        $checks['documentation'] = $docCheck;
        if (!$docCheck['passed']) {
            $overallPass = false;
        }

        // 6. Evaluasi Rekonsiliasi Material Bagasi
        $materialCheck = $this->checkMaterialReconciliation($workOrder);
        $checks['material_reconciliation'] = $materialCheck;
        if (!$materialCheck['passed']) {
            $overallPass = false;
        }

        $decision = $overallPass ? self::RESULT_PASS : self::RESULT_FAIL;
        $failedReasons = [];
        foreach ($checks as $key => $check) {
            if (!$check['passed']) {
                $failedReasons[] = "[{$key}]: {$check['reason']}";
            }
        }

        $summary = $overallPass
            ? 'Seluruh parameter teknis terpenuhi (Redaman Optik, ONT TR-069, Sesi PPPoE, Foto & Tanda Tangan Valid).'
            : 'Belum memenuhi syarat auto-close: ' . implode('; ', $failedReasons);

        $result = [
            'mode' => $mode,
            'decision' => $decision,
            'is_eligible' => $overallPass,
            'summary' => $summary,
            'checks' => $checks,
            'evaluated_at' => now()->toIso8601String(),
        ];

        // Simpan Hasil Evaluasi ke Database (Shadow Record)
        $this->recordEvaluationResult($workOrder, $result);

        return $result;
    }

    /**
     * Aturan 1: Cek Kelayakan Kategori Pekerjaan.
     */
    protected function checkCategoryEligibility(WorkOrder $workOrder): array
    {
        $type = strtolower((string) ($workOrder->type ?? ''));
        $title = strtolower((string) ($workOrder->title ?? ''));
        $desc = strtolower((string) ($workOrder->description ?? ''));

        foreach (self::CRITICAL_CATEGORIES as $critical) {
            $pattern = '/\b' . preg_quote($critical, '/') . '\b/i';
            if (preg_match($pattern, $type) || preg_match($pattern, $title) || preg_match($pattern, $desc)) {
                return [
                    'passed' => false,
                    'reason' => "Kategori '{$critical}' merupakan pekerjaan kritis jaringan dan wajib melalui QC manual supervisor.",
                ];
            }
        }

        return [
            'passed' => true,
            'reason' => 'Kategori pekerjaan rutin memenuhi syarat evaluasi otomatis.',
        ];
    }

    /**
     * Aturan 2: Cek Ambang Redaman Optik (RX Power).
     * Ambang mengikuti profil teknologi (GPON vs EPON) atau konfigurasi service profile.
     */
    protected function checkOpticalPowerThreshold(WorkOrder $workOrder): array
    {
        $rx = $workOrder->optical_rx_power;

        // Fallback: cek pembacaan di tiket atau instalasi terkait
        if ($rx === null && $workOrder->ticket && $workOrder->ticket->optical_power) {
            $rx = (float) $workOrder->ticket->optical_power;
        }
        if ($rx === null && $workOrder->installation && $workOrder->installation->optical_power) {
            $rx = (float) $workOrder->installation->optical_power;
        }

        if ($rx === null) {
            // Hardware reading missing / timeout: Tidak boleh dianggap PASS!
            return [
                'passed' => false,
                'reason' => 'Pengukuran redaman optik RX tidak ditemukan atau pembacaan hardware timeout.',
            ];
        }

        $rxVal = (float) $rx;

        // Tentukan ambang batas berdasarkan tipe PON (GPON vs EPON)
        $isEpon = str_contains(strtolower((string) $workOrder->title), 'epon')
            || str_contains(strtolower((string) $workOrder->description), 'epon');

        $minThreshold = $isEpon ? -26.00 : -27.00;
        $maxThreshold = $isEpon ? -7.00 : -8.00;

        if ($rxVal < $minThreshold || $rxVal > $maxThreshold) {
            return [
                'passed' => false,
                'reason' => "Redaman RX {$rxVal} dBm di luar batas toleransi ({$minThreshold} s.d. {$maxThreshold} dBm).",
                'measured_rx' => $rxVal,
                'min_threshold' => $minThreshold,
                'max_threshold' => $maxThreshold,
            ];
        }

        return [
            'passed' => true,
            'reason' => "Redaman RX {$rxVal} dBm berada dalam rentang ideal ({$minThreshold} s.d. {$maxThreshold} dBm).",
            'measured_rx' => $rxVal,
        ];
    }

    /**
     * Aturan 3: Cek Status Perangkat TR-069 via GenieACS.
     */
    protected function checkTr069Status(WorkOrder $workOrder): array
    {
        // Cari informasi ONU terkait pelanggan
        $customer = $workOrder->customer;
        $sn = null;

        if ($workOrder->installation && $workOrder->installation->onu_serial_number) {
            $sn = strtoupper(trim($workOrder->installation->onu_serial_number));
        } elseif ($customer) {
            $onu = Onu::withoutGlobalScopes()->where('customer_id', $customer->id)->first();
            if ($onu && $onu->serial_number) {
                $sn = strtoupper(trim($onu->serial_number));
            }
        }

        if (!$sn) {
            // Jika pekerjaan tidak berkaitan dengan modem fiber (misal kabel dropcore non-ONU), luluskan
            return [
                'passed' => true,
                'reason' => 'Tidak ada perangkat ONT fiber terikat pada SPK ini.',
            ];
        }

        // Cek data perangkat ACS di database lokal
        if (DB::getSchemaBuilder()->hasTable('acs_devices')) {
            $acsDevice = DB::table('acs_devices')
                ->where('serial_number', $sn)
                ->orWhere('device_id', 'like', "%{$sn}%")
                ->first();

            if ($acsDevice) {
                $isOnline = (bool) ($acsDevice->is_online ?? false);
                $lastInform = $acsDevice->last_inform ?? null;

                if ($isOnline || ($lastInform && \Carbon\Carbon::parse($lastInform)->diffInMinutes(now()) <= 15)) {
                    return [
                        'passed' => true,
                        'reason' => "Perangkat ONT ({$sn}) terverifikasi online via GenieACS TR-069.",
                        'serial_number' => $sn,
                    ];
                }

                return [
                    'passed' => false,
                    'reason' => "Perangkat ONT ({$sn}) terdaftar namun berstatus offline di GenieACS (Last inform: " . ($lastInform ?? 'N/A') . ').',
                    'serial_number' => $sn,
                ];
            }
        }

        // Jika tabel acs_devices tidak memiliki row untuk SN ini
        return [
            'passed' => false,
            'reason' => "Perangkat ONT ({$sn}) belum sinkron dengan GenieACS NBI.",
            'serial_number' => $sn,
        ];
    }

    /**
     * Aturan 4: Cek Sesi Autentikasi PPPoE / RADIUS.
     */
    protected function checkPppoeSession(WorkOrder $workOrder): array
    {
        $customer = $workOrder->customer;
        if (!$customer) {
            return [
                'passed' => true,
                'reason' => 'Tidak ada data pelanggan untuk verifikasi sesi PPPoE.',
            ];
        }

        $pppoeUsername = $customer->pppoe_username ?? null;
        if (!$pppoeUsername && DB::getSchemaBuilder()->hasTable('customer_services')) {
            $service = DB::table('customer_services')
                ->where('customer_id', $customer->id)
                ->whereNotNull('pppoe_username')
                ->latest('id')
                ->first();
            if ($service) {
                $pppoeUsername = $service->pppoe_username;
            }
        }

        if (!$pppoeUsername) {
            // Pelanggan non-PPPoE (misal IP Static atau Hotspot)
            return [
                'passed' => true,
                'reason' => 'Pelanggan tidak menggunakan metode autentikasi PPPoE.',
            ];
        }

        // Cek tabel radacct jika RADIUS aktif
        if (DB::getSchemaBuilder()->hasTable('radacct')) {
            $activeAcct = DB::table('radacct')
                ->where('username', $pppoeUsername)
                ->whereNull('acctstoptime')
                ->latest('acctstarttime')
                ->first();

            if ($activeAcct) {
                return [
                    'passed' => true,
                    'reason' => "Sesi PPPoE '{$pppoeUsername}' aktif pada RADIUS sejak {$activeAcct->acctstarttime}.",
                    'pppoe_username' => $pppoeUsername,
                ];
            }

            return [
                'passed' => false,
                'reason' => "Sesi PPPoE '{$pppoeUsername}' belum aktif di RADIUS (tidak ditemukan sesi online aktif).",
                'pppoe_username' => $pppoeUsername,
            ];
        }

        return [
            'passed' => true,
            'reason' => 'Tabel akuntansi RADIUS tidak aktif pada node ini.',
        ];
    }

    /**
     * Aturan 5: Cek Kelengkapan Dokumentasi Foto & Tanda Tangan.
     */
    protected function checkDocumentationCompleteness(WorkOrder $workOrder): array
    {
        $isInstallation = in_array(strtolower((string) $workOrder->type), ['installation', 'psb', 'install'], true)
            || str_contains(strtolower((string) $workOrder->title), 'psb');

        $photos = (array) ($workOrder->evidence_photos ?? []);
        if (empty($photos) && !empty($workOrder->photos)) {
            $photos = (array) $workOrder->photos;
        }

        $photoCount = count($photos);
        $minPhotos = $isInstallation ? 2 : 1;

        if ($photoCount < $minPhotos) {
            return [
                'passed' => false,
                'reason' => "Dokumentasi foto bukti belum lengkap (Dibutuhkan minimal {$minPhotos} foto, terunggah: {$photoCount}).",
                'photos_count' => $photoCount,
            ];
        }

        // Validasi Tanda Tangan Digital
        $hasSignature = !empty($workOrder->customer_signature);
        if (!$hasSignature && $isInstallation) {
            return [
                'passed' => false,
                'reason' => 'Tanda tangan digital penerimaan pelanggan wajib ada untuk instalasi pasang baru.',
            ];
        }

        return [
            'passed' => true,
            'reason' => "Dokumentasi lengkap ({$photoCount} foto terlampir" . ($hasSignature ? ', tanda tangan digital ada' : '') . ').',
            'photos_count' => $photoCount,
        ];
    }

    /**
     * Aturan 6: Cek Rekonsiliasi Material Bagasi.
     */
    protected function checkMaterialReconciliation(WorkOrder $workOrder): array
    {
        $usages = $workOrder->materialUsages;
        if ($usages->isEmpty()) {
            return [
                'passed' => true,
                'reason' => 'Tidak ada pemakaian material yang dilaporkan pada SPK ini.',
            ];
        }

        // Pastikan kuantitas material positif dan tercatat dengan baik
        foreach ($usages as $usage) {
            if ((float) $usage->quantity <= 0) {
                return [
                    'passed' => false,
                    'reason' => "Kuantitas material '{$usage->material_name}' tidak valid ({$usage->quantity}).",
                ];
            }
        }

        return [
            'passed' => true,
            'reason' => 'Seluruh mutasi material tercatat dengan kuantitas valid.',
            'items_count' => $usages->count(),
        ];
    }

    /**
     * Simpan Hasil Evaluasi ke Database secara Non-Destruktif.
     */
    protected function recordEvaluationResult(WorkOrder $workOrder, array $result): void
    {
        try {
            $statusCol = $result['mode'] === self::MODE_SHADOW
                ? ($result['decision'] === self::RESULT_PASS ? 'shadow_pass' : 'shadow_fail')
                : ($result['decision'] === self::RESULT_PASS ? 'auto_closed' : 'failed');

            $workOrder->update([
                'auto_close_status' => $statusCol,
                'auto_close_notes' => $result['summary'],
                'auto_close_evaluated_at' => now(),
            ]);

            $actor = auth()->user() ?? $workOrder->technician ?? User::first();
            if ($actor) {
                AuditLog::record(
                    $actor,
                    $result['mode'] === self::MODE_SHADOW ? 'auto_close_shadow_eval' : 'auto_close_executed',
                    "Evaluasi Auto-Close SPK #{$workOrder->id} [{$result['decision']}]: {$result['summary']}",
                    $result,
                    $workOrder
                );
            }
        } catch (\Throwable $e) {
            Log::warning("[AutoCloseRuleEngine] Gagal menyimpan log evaluasi SPK #{$workOrder->id}: {$e->getMessage()}");
        }
    }
}
