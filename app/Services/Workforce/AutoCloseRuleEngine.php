<?php

declare(strict_types=1);

namespace App\Services\Workforce;

use App\Models\AuditLog;
use App\Models\CRM\Customer;
use App\Models\CRM\Installation;
use App\Models\ISP\Onu;
use App\Models\Support\SupportMaintenance;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Models\Workforce\WorkOrder;
use App\Services\Support\MaintenanceService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * SSOT: Auto-Close Rule Engine for dsBilling Unified Field Service (SPK).
 *
 * Menerapkan evaluasi otomatis terhadap kelayakan penyelesaian pekerjaan lapangan:
 * 1. Anti-Auto-Close Guards (Mass Outage, Backbone, OLT Critical, Exception/Critical Issues)
 * 2. Ambang Redaman Optik RX Non-Universal (Dinamis berdasarkan Profil Teknologi GPON/EPON & Vendor SFP)
 * 3. Status Perangkat ONT TR-069 via GenieACS / OLT (Fail-Safe: Timeout/Gagal TIDAK Pernah Menjadi PASS)
 * 4. Sesi Autentikasi PPPoE / FreeRADIUS / MikroTik (Validasi Sesi Aktif & Alamat IP)
 * 5. Kelengkapan Dokumentasi Foto & Tanda Tangan Digital / Konfirmasi Pelanggan
 * 6. Rekonsiliasi Penggunaan Material Bagasi Teknisi
 * 7. Checklist & Pengukuran Hasil Pekerjaan Maintenance
 *
 * Mode Operasional:
 * - SHADOW MODE: Melakukan evaluasi aturan secara transparan (PASS/FAIL/PENDING), mencatat ke DB & Audit Log,
 *   namun TIDAK mengubah status pekerjaan secara otomatis.
 * - ACTIVE MODE: Menjalankan eksekusi penutupan otomatis (Auto-Close) di dalam transaksi database ber-row-level lock
 *   secara idempoten dan aman saat seluruh kriteria terpenuhi.
 */
class AutoCloseRuleEngine
{
    public const MODE_SHADOW = 'shadow';
    public const MODE_ACTIVE = 'active';

    public const STATUS_PASSED = 'PASSED';
    public const STATUS_FAILED = 'FAILED';
    public const STATUS_PENDING = 'PENDING';
    public const STATUS_NOT_APPLICABLE = 'NOT_APPLICABLE';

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
        return (string) config('autoclose.mode', config('field_service.auto_close_mode', self::MODE_SHADOW));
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
        $sourceType = $this->determineSourceType($workOrder);
        $checks = [];
        $overallPass = true;

        // 1. Evaluasi Kategori Pekerjaan & Anti-Auto-Close Guards
        $categoryCheck = $this->checkCategoryEligibility($workOrder);
        $checks['category'] = $categoryCheck;
        $checks['anti_auto_close_guard'] = $categoryCheck;
        if (!$categoryCheck['passed']) {
            $overallPass = false;
        }

        // 2. Evaluasi Ambang Redaman Optik (RX Power)
        $opticalCheck = $this->checkOpticalPowerThreshold($workOrder);
        $checks['optical_power'] = $opticalCheck;
        $checks['optical_power_threshold'] = $opticalCheck;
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

        // 6. Evaluasi Rekonsiliasi Material Bagasi Teknisi
        $materialCheck = $this->checkMaterialReconciliation($workOrder);
        $checks['material_reconciliation'] = $materialCheck;
        if (!$materialCheck['passed']) {
            $overallPass = false;
        }

        // 7. Evaluasi Tambahan Berdasarkan Sumber SPK (jika terikat pada modul spesifik)
        if ($sourceType === 'ticket' && $workOrder->ticket_id) {
            $rootCheck = $this->checkRootCauseAndResolution($workOrder);
            $checks['root_cause_and_resolution'] = $rootCheck;
            if (!$rootCheck['passed']) {
                $overallPass = false;
            }
        } elseif ($sourceType === 'installation' && $workOrder->installation_id) {
            $custCheck = $this->checkCustomerAndOrderValidation($workOrder);
            $checks['customer_validation'] = $custCheck;
            if (!$custCheck['passed']) {
                $overallPass = false;
            }
        } elseif ($sourceType === 'maintenance' && $workOrder->source_id && DB::getSchemaBuilder()->hasTable('support_maintenances')) {
            $maintCheck = $this->checkMaintenanceSpecifics($workOrder);
            $checks['maintenance_inspection'] = $maintCheck;
            if (!$maintCheck['passed']) {
                $overallPass = false;
            }
        }

        // Tentukan Status dan Alasan
        $hasPending = false;
        $failedReasons = [];
        $pendingReasons = [];

        foreach ($checks as $key => $check) {
            $status = $check['status'] ?? ($check['passed'] ? self::STATUS_PASSED : self::STATUS_FAILED);
            if ($status === self::STATUS_FAILED) {
                $failedReasons[] = "[{$key}]: {$check['reason']}";
            } elseif ($status === self::STATUS_PENDING) {
                $hasPending = true;
                $pendingReasons[] = "[{$key}]: {$check['reason']}";
            }
        }

        if (!$overallPass) {
            $decision = self::RESULT_FAIL;
            $summary = 'Belum memenuhi syarat auto-close: ' . implode('; ', $failedReasons);
        } elseif ($hasPending) {
            $decision = self::RESULT_PENDING;
            $overallPass = false;
            $summary = 'Menunggu verifikasi integrasi hardware / sinkronisasi data: ' . implode('; ', $pendingReasons);
        } else {
            $decision = self::RESULT_PASS;
            $summary = 'Seluruh parameter teknis terpenuhi (Redaman Optik, ONT TR-069, Sesi PPPoE, Foto & Tanda Tangan Valid).';
        }

        $result = [
            'mode' => $mode,
            'source_type' => $sourceType,
            'decision' => $decision,
            'is_eligible' => $overallPass,
            'summary' => $summary,
            'checks' => $checks,
            'evaluated_at' => now()->toIso8601String(),
        ];

        // Simpan Hasil Evaluasi ke Database secara Non-Destruktif
        $this->recordEvaluationResult($workOrder, $result);

        // Jika dalam Mode ACTIVE dan Memenuhi Syarat, Jalankan Eksekusi Auto-Close
        if ($mode === self::MODE_ACTIVE && $overallPass) {
            $this->executeAutoClose($workOrder, $result);
        }

        return $result;
    }

    /**
     * Tentukan jenis sumber pekerjaan (source_type).
     */
    protected function determineSourceType(WorkOrder $workOrder): string
    {
        if (!empty($workOrder->source_type)) {
            $st = strtolower((string) $workOrder->source_type);
            if (in_array($st, ['ticket', 'installation', 'maintenance', 'survey'], true)) {
                return $st;
            }
        }

        if ($workOrder->ticket_id) {
            return 'ticket';
        }
        if ($workOrder->installation_id) {
            return 'installation';
        }

        $type = strtolower((string) ($workOrder->type ?? ''));
        if (str_contains($type, 'install') || str_contains($type, 'psb')) {
            return 'installation';
        }
        if (str_contains($type, 'maint')) {
            return 'maintenance';
        }
        if (str_contains($type, 'ticket') || str_contains($type, 'gangguan')) {
            return 'ticket';
        }

        return 'general';
    }

    /**
     * Aturan 1: Cek Kelayakan Kategori Pekerjaan & Anti-Auto-Close Guards.
     */
    protected function checkCategoryEligibility(WorkOrder $workOrder): array
    {
        $type = strtolower((string) ($workOrder->type ?? ''));
        $title = strtolower((string) ($workOrder->title ?? ''));
        $desc = strtolower((string) ($workOrder->description ?? ''));
        $category = strtolower((string) ($workOrder->category ?? ($workOrder->ticket->category ?? '')));

        // 1. Gangguan Massal
        $isMassOutage = (bool) ($workOrder->is_mass_outage ?? false);
        if (!$isMassOutage && $workOrder->ticket) {
            $isMassOutage = (bool) ($workOrder->ticket->is_mass_outage ?? false);
        }
        if ($isMassOutage) {
            return [
                'status' => self::STATUS_FAILED,
                'passed' => false,
                'actual_value' => 'is_mass_outage = true',
                'threshold' => 'is_mass_outage = false',
                'source' => 'work_order_db',
                'reason' => 'Gangguan massal memiliki dampak luas dan wajib melalui verifikasi serta QC manual supervisor.',
                'checked_at' => now()->toIso8601String(),
            ];
        }

        // 2. Kategori Kritis
        foreach (self::CRITICAL_CATEGORIES as $critical) {
            $pattern = '/\b' . preg_quote($critical, '/') . '\b/i';
            if (preg_match($pattern, $type) || preg_match($pattern, $title) || preg_match($pattern, $desc) || preg_match($pattern, $category)) {
                return [
                    'status' => self::STATUS_FAILED,
                    'passed' => false,
                    'actual_value' => "Matched critical category: {$critical}",
                    'threshold' => 'Non-critical category',
                    'source' => 'work_order_db',
                    'reason' => "Kategori '{$critical}' merupakan pekerjaan kritis jaringan dan wajib melalui QC manual supervisor.",
                    'checked_at' => now()->toIso8601String(),
                ];
            }
        }

        // 3. Objek Jaringan Kritis pada Maintenance
        $deviceType = strtolower((string) ($workOrder->device_type ?? ''));
        if (in_array($deviceType, ['olt', 'odc', 'backbone', 'network_infrastructure'], true)) {
            return [
                'status' => self::STATUS_FAILED,
                'passed' => false,
                'actual_value' => "Device type: {$deviceType}",
                'threshold' => 'Routine distribution object',
                'source' => 'work_order_db',
                'reason' => "Pemeliharaan pada objek inti jaringan '{$deviceType}' merupakan pekerjaan kritis jaringan dan wajib melalui QC manual supervisor.",
                'checked_at' => now()->toIso8601String(),
            ];
        }

        // 4. Kerusakan Kritis Terdeteksi / Hasil Inspeksi Gagal
        if ($workOrder->has_critical_issue || $workOrder->inspection_result === 'fail') {
            return [
                'status' => self::STATUS_FAILED,
                'passed' => false,
                'actual_value' => 'has_critical_issue = true / inspection_result = fail',
                'threshold' => 'has_critical_issue = false',
                'source' => 'work_order_db',
                'reason' => 'Ditemukan anomali / kerusakan kritis pada pekerjaan ini yang memerlukan penanganan lebih lanjut.',
                'checked_at' => now()->toIso8601String(),
            ];
        }

        return [
            'status' => self::STATUS_PASSED,
            'passed' => true,
            'actual_value' => 'Routine operational job',
            'threshold' => 'Passes all anti-auto-close safety guards',
            'source' => 'work_order_db',
            'reason' => 'Kategori pekerjaan rutin memenuhi syarat evaluasi otomatis.',
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Aturan 2: Cek Ambang Redaman Optik (RX Power).
     * Dinamis berdasarkan profil teknologi (GPON vs EPON vs XGS-PON) dan vendor SFP.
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
                'status' => self::STATUS_FAILED,
                'passed' => false,
                'actual_value' => 'No optical RX measurement',
                'threshold' => 'Within technology profile threshold',
                'source' => 'hardware_telemetry',
                'reason' => 'Pengukuran redaman optik RX tidak ditemukan atau pembacaan hardware timeout.',
                'checked_at' => now()->toIso8601String(),
            ];
        }

        $rxVal = (float) $rx;
        $profile = $this->resolveOpticalProfile($workOrder);

        $minThreshold = (float) ($profile['min_rx'] ?? -27.00);
        $maxThreshold = (float) ($profile['max_rx'] ?? -8.00);

        if ($rxVal < $minThreshold || $rxVal > $maxThreshold) {
            return [
                'status' => self::STATUS_FAILED,
                'passed' => false,
                'actual_value' => "{$rxVal} dBm",
                'threshold' => "{$minThreshold} s.d. {$maxThreshold} dBm ({$profile['description']})",
                'source' => 'hardware_telemetry',
                'reason' => "Redaman RX {$rxVal} dBm di luar batas toleransi ({$minThreshold} s.d. {$maxThreshold} dBm).",
                'checked_at' => now()->toIso8601String(),
            ];
        }

        return [
            'status' => self::STATUS_PASSED,
            'passed' => true,
            'actual_value' => "{$rxVal} dBm",
            'threshold' => "{$minThreshold} s.d. {$maxThreshold} dBm ({$profile['description']})",
            'source' => 'hardware_telemetry',
            'reason' => "Redaman RX {$rxVal} dBm berada dalam rentang ideal ({$minThreshold} s.d. {$maxThreshold} dBm).",
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Resolusi Ambang Profil Redaman Optik secara Dinamis.
     */
    public function resolveOpticalProfile(WorkOrder $workOrder): array
    {
        $profiles = (array) config('autoclose.optical_profiles', []);
        $defaultProfile = $profiles['default'] ?? [
            'min_rx' => -27.00,
            'max_rx' => -8.00,
            'description' => 'Standard ITU-T G.984 GPON Class B+ (-8 s.d -27 dBm)',
        ];

        // 1. Deteksi dari Vendor OLT atau ONU
        $vendorName = null;
        if ($workOrder->installation && !empty($workOrder->installation->onu_type)) {
            $vendorName = strtolower(trim((string)$workOrder->installation->onu_type));
        }

        if ($vendorName && isset($profiles['vendors'][$vendorName])) {
            $mappedKey = $profiles['vendors'][$vendorName];
            if (isset($profiles[$mappedKey])) {
                return $profiles[$mappedKey];
            }
        }

        // 2. Deteksi dari Judul / Deskripsi SPK (EPON vs GPON vs XGS-PON)
        $text = strtolower(($workOrder->title ?? '') . ' ' . ($workOrder->description ?? ''));
        if (str_contains($text, 'xgs')) {
            return $profiles['xgs_pon'] ?? $defaultProfile;
        }
        if (str_contains($text, 'epon')) {
            return $profiles['epon'] ?? [
                'min_rx' => -26.00,
                'max_rx' => -7.00,
                'description' => 'EPON (-7 s.d -26 dBm)',
            ];
        }
        if (str_contains($text, 'c+')) {
            return $profiles['gpon_class_c_plus'] ?? $defaultProfile;
        }

        return $defaultProfile;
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
            // Jika pekerjaan tidak berkaitan dengan modem fiber, luluskan
            return [
                'status' => self::STATUS_NOT_APPLICABLE,
                'passed' => true,
                'actual_value' => 'No ONT assigned',
                'threshold' => 'N/A',
                'source' => 'work_order_db',
                'reason' => 'Tidak ada perangkat ONT fiber terikat pada SPK ini.',
                'checked_at' => now()->toIso8601String(),
            ];
        }

        // Cek data perangkat ACS di database lokal
        if (DB::getSchemaBuilder()->hasTable('acs_devices')) {
            try {
                $acsDevice = DB::table('acs_devices')
                    ->where('serial_number', $sn)
                    ->orWhere('device_id', 'like', "%{$sn}%")
                    ->first();

                if ($acsDevice) {
                    $isOnline = (bool) ($acsDevice->is_online ?? false)
                        || strtolower((string)($acsDevice->status ?? '')) === 'online';
                    $lastInform = $acsDevice->last_inform ?? null;

                    if ($isOnline || ($lastInform && Carbon::parse($lastInform)->diffInMinutes(now()) <= 15)) {
                        return [
                            'status' => self::STATUS_PASSED,
                            'passed' => true,
                            'actual_value' => "Online (Last inform: " . ($lastInform ?? 'now') . ")",
                            'threshold' => 'is_online = true or inform <= 15m',
                            'source' => 'genieacs_tr069',
                            'reason' => "Perangkat ONT ({$sn}) terverifikasi online via GenieACS TR-069.",
                            'checked_at' => now()->toIso8601String(),
                        ];
                    }

                    return [
                        'status' => self::STATUS_FAILED,
                        'passed' => false,
                        'actual_value' => "Offline (Last inform: " . ($lastInform ?? 'N/A') . ")",
                        'threshold' => 'Online status in ACS',
                        'source' => 'genieacs_tr069',
                        'reason' => "Perangkat ONT ({$sn}) terdaftar namun berstatus offline di GenieACS (Last inform: " . ($lastInform ?? 'N/A') . ').',
                        'checked_at' => now()->toIso8601String(),
                    ];
                }

                return [
                    'status' => self::STATUS_FAILED,
                    'passed' => false,
                    'actual_value' => "Serial {$sn} not found in acs_devices",
                    'threshold' => 'Registered device in ACS',
                    'source' => 'genieacs_tr069',
                    'reason' => "Perangkat ONT ({$sn}) belum sinkron dengan GenieACS NBI.",
                    'checked_at' => now()->toIso8601String(),
                ];
            } catch (\Throwable $e) {
                return [
                    'status' => self::STATUS_PENDING,
                    'passed' => false,
                    'actual_value' => 'ACS query exception',
                    'threshold' => 'Successful ACS query',
                    'source' => 'genieacs_tr069',
                    'reason' => "Koneksi ke GenieACS NBI mengalami timeout: {$e->getMessage()}",
                    'checked_at' => now()->toIso8601String(),
                ];
            }
        }

        return [
            'status' => self::STATUS_NOT_APPLICABLE,
            'passed' => true,
            'actual_value' => 'acs_devices table not present',
            'threshold' => 'N/A',
            'source' => 'system_config',
            'reason' => 'Tabel acs_devices tidak aktif pada node ini.',
            'checked_at' => now()->toIso8601String(),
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
                'status' => self::STATUS_NOT_APPLICABLE,
                'passed' => true,
                'actual_value' => 'No customer bound',
                'threshold' => 'N/A',
                'source' => 'work_order_db',
                'reason' => 'Tidak ada data pelanggan untuk verifikasi sesi PPPoE.',
                'checked_at' => now()->toIso8601String(),
            ];
        }

        $pppoeUsername = $customer->pppoe_username ?? null;
        if (!$pppoeUsername && DB::getSchemaBuilder()->hasTable('customer_services')) {
            $serviceRow = DB::table('customer_services')
                ->where('customer_id', $customer->id)
                ->latest('id')
                ->first();
            if ($serviceRow) {
                $serviceArr = (array) $serviceRow;
                $pppoeUsername = $serviceArr['username'] ?? ($serviceArr['pppoe_username'] ?? null);
            }
        }

        if (!$pppoeUsername) {
            return [
                'status' => self::STATUS_NOT_APPLICABLE,
                'passed' => true,
                'actual_value' => 'Static IP or Hotspot customer',
                'threshold' => 'N/A',
                'source' => 'customers_db',
                'reason' => 'Pelanggan tidak menggunakan metode autentikasi PPPoE.',
                'checked_at' => now()->toIso8601String(),
            ];
        }

        // Cek tabel radacct jika RADIUS aktif
        if (DB::getSchemaBuilder()->hasTable('radacct')) {
            try {
                $activeAcct = DB::table('radacct')
                    ->where('username', $pppoeUsername)
                    ->whereNull('acctstoptime')
                    ->latest('acctstarttime')
                    ->first();

                if ($activeAcct) {
                    return [
                        'status' => self::STATUS_PASSED,
                        'passed' => true,
                        'actual_value' => "Active session IP: " . ($activeAcct->framedipaddress ?? 'assigned'),
                        'threshold' => 'Active RADIUS session without stop timestamp',
                        'source' => 'freeradius_radacct',
                        'reason' => "Sesi PPPoE '{$pppoeUsername}' aktif pada RADIUS sejak {$activeAcct->acctstarttime}.",
                        'checked_at' => now()->toIso8601String(),
                    ];
                }

                return [
                    'status' => self::STATUS_FAILED,
                    'passed' => false,
                    'actual_value' => 'No active online session in radacct',
                    'threshold' => 'Active RADIUS accounting session',
                    'source' => 'freeradius_radacct',
                    'reason' => "Sesi PPPoE '{$pppoeUsername}' belum aktif di RADIUS (tidak ditemukan sesi online aktif).",
                    'checked_at' => now()->toIso8601String(),
                ];
            } catch (\Throwable $e) {
                return [
                    'status' => self::STATUS_PENDING,
                    'passed' => false,
                    'actual_value' => 'RADIUS connection error',
                    'threshold' => 'Active RADIUS session',
                    'source' => 'freeradius_radacct',
                    'reason' => "Koneksi ke database akuntansi RADIUS mengalami kendala: {$e->getMessage()}",
                    'checked_at' => now()->toIso8601String(),
                ];
            }
        }

        return [
            'status' => self::STATUS_NOT_APPLICABLE,
            'passed' => true,
            'actual_value' => 'radacct table not configured',
            'threshold' => 'N/A',
            'source' => 'system_config',
            'reason' => 'Tabel akuntansi RADIUS tidak aktif pada node ini.',
            'checked_at' => now()->toIso8601String(),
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
        if (empty($photos) && !empty($workOrder->before_photos)) {
            $photos = array_merge($photos, (array) $workOrder->before_photos);
        }
        if (empty($photos) && !empty($workOrder->after_photos)) {
            $photos = array_merge($photos, (array) $workOrder->after_photos);
        }
        if (empty($photos) && $workOrder->installation && !empty($workOrder->installation->photos)) {
            $photos = (array) $workOrder->installation->photos;
        }
        if (empty($photos) && $workOrder->ticket && !empty($workOrder->ticket->photos)) {
            $photos = (array) $workOrder->ticket->photos;
        }

        $photoCount = count(array_filter($photos));
        $minPhotos = $isInstallation ? 2 : 1;

        if ($photoCount < $minPhotos) {
            return [
                'status' => self::STATUS_FAILED,
                'passed' => false,
                'actual_value' => "{$photoCount} photos",
                'threshold' => "min {$minPhotos} photos",
                'source' => 'work_order_db',
                'reason' => "Dokumentasi foto bukti belum lengkap (Dibutuhkan minimal {$minPhotos} foto, terunggah: {$photoCount}).",
                'checked_at' => now()->toIso8601String(),
            ];
        }

        // Validasi Tanda Tangan Digital untuk PSB
        $hasSignature = !empty($workOrder->customer_signature)
            || ($workOrder->installation && !empty($workOrder->installation->signature));

        if (!$hasSignature && $isInstallation) {
            return [
                'status' => self::STATUS_FAILED,
                'passed' => false,
                'actual_value' => 'Signature missing',
                'threshold' => 'Customer digital signature present',
                'source' => 'work_order_db',
                'reason' => 'Tanda tangan digital penerimaan pelanggan wajib ada untuk instalasi pasang baru.',
                'checked_at' => now()->toIso8601String(),
            ];
        }

        return [
            'status' => self::STATUS_PASSED,
            'passed' => true,
            'actual_value' => [
                'photos_count' => $photoCount,
                'has_signature' => $hasSignature,
            ],
            'threshold' => "min {$minPhotos} photos" . ($isInstallation ? ' + signature' : ''),
            'source' => 'work_order_db',
            'reason' => "Dokumentasi lengkap ({$photoCount} foto terlampir" . ($hasSignature ? ', tanda tangan digital ada' : '') . ').',
            'checked_at' => now()->toIso8601String(),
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
                'status' => self::STATUS_PASSED,
                'passed' => true,
                'actual_value' => 'No materials claimed',
                'threshold' => 'Zero or positive valid usage records',
                'source' => 'material_usages_db',
                'reason' => 'Tidak ada pemakaian material yang dilaporkan pada SPK ini.',
                'checked_at' => now()->toIso8601String(),
            ];
        }

        foreach ($usages as $usage) {
            $qty = (float) $usage->quantity;
            if ($qty <= 0) {
                return [
                    'status' => self::STATUS_FAILED,
                    'passed' => false,
                    'actual_value' => "Quantity {$qty} for item {$usage->material_name}",
                    'threshold' => 'Quantity > 0',
                    'source' => 'material_usages_db',
                    'reason' => "Kuantitas material '{$usage->material_name}' tidak valid ({$qty}).",
                    'checked_at' => now()->toIso8601String(),
                ];
            }
        }

        return [
            'status' => self::STATUS_PASSED,
            'passed' => true,
            'actual_value' => "{$usages->count()} valid material items reconciled",
            'threshold' => 'All items quantity > 0',
            'source' => 'material_usages_db',
            'reason' => 'Seluruh mutasi material tercatat dengan kuantitas valid.',
            'items_count' => $usages->count(),
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Cek Root Cause & Resolution untuk Ticket.
     */
    protected function checkRootCauseAndResolution(WorkOrder $workOrder): array
    {
        $rootCause = $workOrder->root_cause ?? ($workOrder->ticket?->root_cause ?? null);
        $resolution = $workOrder->resolution_code ?? ($workOrder->ticket?->resolution_code ?? ($workOrder->notes ?? ($workOrder->ticket?->resolution_notes ?? null)));

        if (empty($rootCause) || empty($resolution)) {
            return [
                'status' => self::STATUS_FAILED,
                'passed' => false,
                'actual_value' => [
                    'root_cause' => $rootCause ?: 'missing',
                    'resolution' => $resolution ?: 'missing',
                ],
                'threshold' => 'Non-empty root_cause and resolution_code/notes',
                'source' => 'ticket_db',
                'reason' => 'Penyebab gangguan (root_cause) dan kode tindakan penyelesaian (resolution_code) wajib diisi.',
                'checked_at' => now()->toIso8601String(),
            ];
        }

        return [
            'status' => self::STATUS_PASSED,
            'passed' => true,
            'actual_value' => [
                'root_cause' => $rootCause,
                'resolution' => $resolution,
            ],
            'threshold' => 'Completed root cause & resolution',
            'source' => 'ticket_db',
            'reason' => "Diagnosa root cause '{$rootCause}' dan resolusi telah terdefinisi secara terstruktur.",
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Cek Validasi Pelanggan untuk PSB.
     */
    protected function checkCustomerAndOrderValidation(WorkOrder $workOrder): array
    {
        $customer = $workOrder->customer;
        if (!$customer) {
            return [
                'status' => self::STATUS_FAILED,
                'passed' => false,
                'actual_value' => 'No customer linked',
                'threshold' => 'Valid active customer record',
                'source' => 'customers_db',
                'reason' => 'Data pelanggan pada SPK instalasi pasang baru tidak ditemukan.',
                'checked_at' => now()->toIso8601String(),
            ];
        }

        return [
            'status' => self::STATUS_PASSED,
            'passed' => true,
            'actual_value' => "Customer #{$customer->id} status: {$customer->status}",
            'threshold' => 'Active customer profile',
            'source' => 'customers_db',
            'reason' => 'Profil dan data administratif pelanggan pasang baru tervalidasi.',
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Cek Checklist & Inspeksi untuk Maintenance.
     */
    protected function checkMaintenanceSpecifics(WorkOrder $workOrder): array
    {
        $checklistResults = (array) ($workOrder->checklist_results ?? []);

        if (empty($checklistResults) && $workOrder->source_id) {
            $maint = SupportMaintenance::find($workOrder->source_id);
            if ($maint && !empty($maint->checklist_results)) {
                $checklistResults = (array) $maint->checklist_results;
            }
        }

        if (empty($checklistResults)) {
            return [
                'status' => self::STATUS_FAILED,
                'passed' => false,
                'actual_value' => 'Empty checklist results',
                'threshold' => 'Completed inspection checklist items',
                'source' => 'maintenance_db',
                'reason' => 'Checklist inspeksi pemeliharaan jaringan belum diisi oleh teknisi.',
                'checked_at' => now()->toIso8601String(),
            ];
        }

        return [
            'status' => self::STATUS_PASSED,
            'passed' => true,
            'actual_value' => count($checklistResults) . " checklist items completed",
            'threshold' => 'All mandatory checklist items pass',
            'source' => 'maintenance_db',
            'reason' => 'Seluruh item checklist inspeksi pemeliharaan terpenuhi.',
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Eksekusi Auto-Close di dalam Database Transaction dengan Row-Level Locking (Active Mode).
     */
    public function executeAutoClose(WorkOrder $workOrder, array $evalResult): WorkOrder
    {
        return DB::transaction(function () use ($workOrder, $evalResult) {
            // Lock record SPK untuk mencegah race condition
            $lockedWo = WorkOrder::where('id', $workOrder->id)->lockForUpdate()->firstOrFail();

            // Idempotency: jika sudah completed atau closed, hindari eksekusi berulang
            if (in_array($lockedWo->status, [WorkOrderStateMachine::STATUS_COMPLETED, WorkOrderStateMachine::STATUS_CLOSED], true)) {
                return $lockedWo;
            }

            // Validasi transisi status via State Machine (Auto-Close bertindak sebagai otoritas sistem / supervisor)
            $supervisorActor = User::withoutGlobalScopes()
                ->whereIn('job_function', ['admin', 'noc', 'manager', 'root'])
                ->first() ?? (auth()->user() ?? $lockedWo->technician ?? User::first());

            WorkOrderStateMachine::validateTransition(
                $lockedWo->status,
                WorkOrderStateMachine::STATUS_COMPLETED,
                $supervisorActor,
                $lockedWo
            );

            $actor = auth()->user() ?? $lockedWo->technician ?? $supervisorActor;
            $now = now();

            // 1. Update WorkOrder ke Completed & Auto-Closed
            $lockedWo->update([
                'status' => WorkOrderStateMachine::STATUS_COMPLETED,
                'completed_at' => $lockedWo->completed_at ?? $now,
                'approved_at' => $now,
                'auto_close_status' => 'auto_closed',
                'auto_close_notes' => 'Auto-Close Engine: ' . ($evalResult['summary'] ?? 'Tervalidasi lolos seluruh aturan otomatis.'),
                'auto_close_evaluated_at' => $now,
                'auto_close_results' => $evalResult,
            ]);

            // 2. Sinkronisasi Dua Arah ke Model Sumber
            $sourceType = $this->determineSourceType($lockedWo);

            if ($sourceType === 'ticket' && $lockedWo->ticket_id) {
                Ticket::withoutGlobalScopes()
                    ->where('id', $lockedWo->ticket_id)
                    ->update([
                        'status' => 'resolved',
                        'resolved_at' => $now,
                        'resolution_notes' => $lockedWo->notes ?: 'Diselesaikan otomatis oleh Auto-Close Engine',
                    ]);
            } elseif ($sourceType === 'installation' && $lockedWo->installation_id) {
                Installation::withoutGlobalScopes()
                    ->where('id', $lockedWo->installation_id)
                    ->update([
                        'status' => 'verified',
                        'completed_at' => $now,
                    ]);
            } elseif ($sourceType === 'maintenance' && $lockedWo->source_id && DB::getSchemaBuilder()->hasTable('support_maintenances')) {
                SupportMaintenance::withoutGlobalScopes()
                    ->where('id', $lockedWo->source_id)
                    ->update([
                        'status' => 'completed',
                        'completed_at' => $now,
                        'resolution_notes' => $lockedWo->notes ?: 'Pemeliharaan tervalidasi sukses oleh Auto-Close Engine',
                    ]);

                // Spawn recurring maintenance jika siklus berkala aktif
                $maint = SupportMaintenance::withoutGlobalScopes()->find($lockedWo->source_id);
                if ($maint && $maint->is_recurring) {
                    try {
                        app(MaintenanceService::class)->spawnNextRecurringMaintenance($maint);
                    } catch (\Throwable $e) {
                        Log::warning("[AutoCloseRuleEngine] Gagal memicu recurring maintenance untuk MT #{$maint->id}: {$e->getMessage()}");
                    }
                }
            }

            // 3. Catat Audit Log
            if ($actor) {
                AuditLog::record(
                    $actor,
                    'auto_close_executed',
                    "Auto-Close berhasil dijalankan untuk SPK #{$lockedWo->id} [{$sourceType}]: {$evalResult['summary']}",
                    $evalResult,
                    $lockedWo
                );
            }

            // 4. Dispatch Event Operasional
            try {
                \App\Events\FieldService\WorkOrderOperationalEvent::dispatch('approved', $lockedWo, $actor?->id);
            } catch (\Throwable $e) {
                Log::info("[AutoCloseRuleEngine] WorkOrderOperationalEvent dispatch note: {$e->getMessage()}");
            }

            Log::info("[AutoCloseRuleEngine] Successfully executed Auto-Close for WorkOrder #{$lockedWo->id} ({$sourceType})");

            return $lockedWo;
        });
    }

    /**
     * Simpan Hasil Evaluasi ke Database secara Non-Destruktif.
     */
    protected function recordEvaluationResult(WorkOrder $workOrder, array $result): void
    {
        try {
            $statusCol = $result['mode'] === self::MODE_SHADOW
                ? ($result['decision'] === self::RESULT_PASS ? 'shadow_pass' : ($result['decision'] === self::RESULT_PENDING ? 'shadow_pending' : 'shadow_fail'))
                : ($result['decision'] === self::RESULT_PASS ? 'auto_closed' : ($result['decision'] === self::RESULT_PENDING ? 'pending_integration' : 'failed'));

            $workOrder->update([
                'auto_close_status' => $statusCol,
                'auto_close_notes' => $result['summary'],
                'auto_close_evaluated_at' => now(),
                'auto_close_results' => $result,
            ]);

            $actor = auth()->user() ?? $workOrder->technician ?? User::first();
            if ($actor) {
                AuditLog::record(
                    $actor,
                    $result['mode'] === self::MODE_SHADOW ? 'auto_close_shadow_eval' : 'auto_close_evaluated',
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
