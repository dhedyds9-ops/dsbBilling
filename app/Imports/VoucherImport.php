<?php

namespace App\Imports;

use App\Imports\Concerns\ResolvesImportEntities;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\Voucher;
use App\Models\ISP\VoucherPool;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class VoucherImport implements ToCollection, WithHeadingRow
{
    use ResolvesImportEntities;

    protected $user;
    /** @var array<string, VoucherPool> */
    protected array $poolCache = [];

    public function __construct($user)
    {
        $this->user = $user;
    }

    public function collection(Collection $rows)
    {
        $successCount = 0;
        $updatedCount = 0;
        $skippedCount = 0;
        $errorMessages = [];

        $enforcedResellerId = $this->getEffectiveResellerIdFromUser();
        $operatorUserId = $this->getOperatorUserId();

        foreach ($rows as $index => $row) {
            $norm = $this->normalizeRowKeys($row);

            $code = $norm['kodevoucher']
                ?? $norm['code']
                ?? $norm['voucher']
                ?? $norm['kode']
                ?? $norm['username']
                ?? $norm['user']
                ?? $norm['name']
                ?? null;

            $packageName = $norm['serviceprofile']
                ?? $norm['paketvoucher']
                ?? $norm['paket']
                ?? $norm['profile']
                ?? $norm['plan']
                ?? $norm['namapaket']
                ?? $norm['groupname']
                ?? $norm['group']
                ?? null;

            $poolName = $norm['voucherpool']
                ?? $norm['pool']
                ?? $norm['batchvoucher']
                ?? $norm['batch']
                ?? null;

            // Lewati baris kosong
            if (empty($code) && empty($packageName) && empty($poolName)) {
                $skippedCount++;
                continue;
            }

            if (empty($code)) {
                $errorMessages[] = 'Baris ' . ($index + 2) . ': Kode Voucher wajib diisi.';
                continue;
            }

            try {
                // 1. Cek duplikasi kode lintas global scope & soft-delete (karena kolom `code` unique di DB)
                $existingVoucher = Voucher::withoutGlobalScopes()
                    ->withTrashed()
                    ->where('code', $code)
                    ->first();

                if ($existingVoucher && !$existingVoucher->trashed()) {
                    $errorMessages[] = 'Baris ' . ($index + 2) . " ($code): Kode voucher sudah ada di sistem.";
                    continue;
                }

                // Jika voucher soft-deleted milik reseller lain saat diimpor oleh reseller -> tolak
                if ($existingVoucher && $enforcedResellerId && (int) ($existingVoucher->reseller_id ?? 0) !== (int) $enforcedResellerId) {
                    $errorMessages[] = 'Baris ' . ($index + 2) . " ($code): Kode voucher sudah terdaftar pada akun lain.";
                    continue;
                }

                // 2. Resolusi Service Profile (jika nama paket diisi wajib ketemu; jika kosong fallback ke paket voucher/hotspot pertama)
                $profileLookup = !empty($norm['serviceprofileid']) ? (string) $norm['serviceprofileid'] : $packageName;
                $hasExplicitPackage = !empty($profileLookup);
                $serviceProfile = $this->resolveServiceProfile(
                    $profileLookup,
                    ['voucher', 'hotspot', 'member_hotspot'],
                    !$hasExplicitPackage
                );

                if (!$serviceProfile) {
                    $msg = $hasExplicitPackage
                        ? "Paket '$packageName' tidak ditemukan di sistem."
                        : 'Belum ada Paket Layanan (ServiceProfile) yang terdaftar di sistem.';
                    throw new \Exception($msg);
                }

                // 3. Resolusi Voucher Pool (WAJIB NOT NULL karena FK `vouchers.voucher_pool_id`)
                $voucherPool = $this->resolveOrCreateVoucherPool(
                    $norm['voucherpoolid'] ?? null,
                    $poolName,
                    $serviceProfile,
                    $operatorUserId
                );

                // 4. Resolusi NAS Device secara aman (hindari FK mismatch antara `routers.id` dan `nas_devices.id`)
                $routerName = $norm['nasdevice']
                    ?? $norm['nasdeviceid']
                    ?? $norm['router']
                    ?? $norm['nas']
                    ?? null;
                $nasDeviceId = $this->resolveNasDeviceId($routerName);

                // 5. Resolusi Reseller
                $resellerName = $norm['reseller']
                    ?? $norm['owner']
                    ?? $norm['mitra']
                    ?? $norm['resellerid']
                    ?? null;
                $resellerId = $this->resolveResellerId($resellerName, $enforcedResellerId);

                $validityDays = $norm['validitydays'] ?? $norm['masaaktif'] ?? $norm['durasi'] ?? null;
                $statusRaw = strtolower((string) ($norm['status'] ?? 'available'));
                $status = in_array($statusRaw, ['available', 'used', 'expired', 'void'], true) ? $statusRaw : 'available';
                $notes = $norm['notes'] ?? $norm['catatan'] ?? $norm['keterangan'] ?? null;

                DB::transaction(function () use (
                    $existingVoucher,
                    $code,
                    $voucherPool,
                    $serviceProfile,
                    $nasDeviceId,
                    $resellerId,
                    $status,
                    $validityDays,
                    $notes,
                    $operatorUserId,
                    &$updatedCount
                ) {
                    if ($existingVoucher) {
                        $existingVoucher->restore();
                        $existingVoucher->update([
                            'voucher_pool_id' => $voucherPool->id,
                            'service_profile_id' => $serviceProfile->id,
                            'nas_device_id' => $nasDeviceId,
                            'reseller_id' => $resellerId ?? $existingVoucher->reseller_id,
                            'status' => $status,
                            'validity_days' => is_numeric($validityDays) ? (int) $validityDays : $existingVoucher->validity_days,
                            'notes' => $notes ?? $existingVoucher->notes,
                            'updated_by' => $operatorUserId,
                        ]);
                        $updatedCount++;
                    } else {
                        Voucher::create([
                            'uuid' => (string) Str::uuid(),
                            'code' => $code,
                            'voucher_pool_id' => $voucherPool->id,
                            'service_profile_id' => $serviceProfile->id,
                            'nas_device_id' => $nasDeviceId,
                            'reseller_id' => $resellerId,
                            'status' => $status,
                            'validity_days' => is_numeric($validityDays) ? (int) $validityDays : null,
                            'notes' => $notes,
                            'created_by' => $operatorUserId,
                            'updated_by' => $operatorUserId,
                        ]);

                        $voucherPool->increment('total_vouchers');
                    }
                });

                $successCount++;
            } catch (\Throwable $e) {
                $this->safeLogError('Import failed for voucher row', [
                    'code' => $code,
                    'error' => $e->getMessage(),
                ]);
                $errorMessages[] = 'Baris ' . ($index + 2) . " ($code): " . $e->getMessage();
            }
        }

        if ($successCount === 0) {
            $msg = 'Gagal mengimpor data Voucher! Tidak ada baris yang valid.';
            if ($skippedCount > 0) {
                $msg .= " Sistem melewatkan $skippedCount baris kosong.";
            }
            if (count($errorMessages) > 0) {
                $msg .= ' Error: ' . implode('; ', array_slice($errorMessages, 0, 3));
            }
            throw new \Exception($msg);
        }

        $infoMsg = "$successCount Voucher berhasil diproses" . ($updatedCount > 0 ? " ($updatedCount dipulihkan)" : '') . '.';
        if (count($errorMessages) > 0) {
            $infoMsg .= ' Beberapa baris dilewati: ' . implode('; ', array_slice($errorMessages, 0, 3));
        }

        session()->flash('import_result', $infoMsg);
    }

    protected function resolveOrCreateVoucherPool(
        ?string $poolIdRaw,
        ?string $poolName,
        ServiceProfile $serviceProfile,
        ?int $operatorUserId
    ): VoucherPool {
        if ($poolIdRaw !== null && is_numeric($poolIdRaw)) {
            $byId = VoucherPool::find((int) $poolIdRaw);
            if ($byId) {
                return $byId;
            }
        }

        $targetPoolName = ($poolName !== null && trim($poolName) !== '')
            ? trim($poolName)
            : ('Import Voucher - ' . $serviceProfile->name);

        $cacheKey = mb_strtolower($targetPoolName) . ':' . $serviceProfile->id;
        if (isset($this->poolCache[$cacheKey])) {
            return $this->poolCache[$cacheKey];
        }

        $pool = VoucherPool::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($targetPoolName)])->first();
        if (!$pool) {
            $pool = VoucherPool::create([
                'uuid' => (string) Str::uuid(),
                'name' => $targetPoolName,
                'service_profile_id' => $serviceProfile->id,
                'total_vouchers' => 0,
                'used_vouchers' => 0,
                'active_vouchers' => 0,
                'status' => 'active',
                'created_by' => $operatorUserId,
                'updated_by' => $operatorUserId,
            ]);
        }

        return $this->poolCache[$cacheKey] = $pool;
    }
}
