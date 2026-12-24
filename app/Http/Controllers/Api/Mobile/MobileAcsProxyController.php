<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Adapters\Monitoring\GenieACSDriver;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MobileAcsProxyController extends Controller
{
    public function __construct(
        protected GenieACSDriver $driver,
        protected \App\Services\ACS\AcsWanManagerService $wanService,
        protected \App\Services\ACS\AcsVerificationEngine $verificationEngine
    ) {}

    /**
     * Check if authenticated staff has permission to access ACS operations.
     */
    protected function authorizeAcsAccess(Request $request): ?JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        // Option A: Akun customer diblokir total dari antarmuka GenieACS TR-069
        if ($user->hasRole('customer') || (method_exists($user, 'isCustomer') && $user->isCustomer())) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: Akun pelanggan tidak memiliki izin untuk mengelola jaringan TR-069.',
            ], 403);
        }

        // Warehouse staff has zero access to network CPE/ONT operations
        if ($user->hasRole('admin_gudang') || str_contains(strtolower($user->job_title ?? ''), 'gudang')) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: Staf gudang tidak memiliki izin untuk mengelola jaringan TR-069.',
            ], 403);
        }

        $hasAcsPerm = false;
        foreach (['onu.view', 'onu.manage', 'onu.configure.wifi', 'onu.configure.wan', 'noc.onu.view', 'noc.onu.manage', 'technician.portal', 'acs.view', 'acs.manage', 'network.view', 'network.manage'] as $perm) {
            if ($user->hasPermission($perm) || $user->can($perm)) {
                $hasAcsPerm = true;
                break;
            }
        }

        $isAuthorized = $user->isSuperAdmin()
            || $hasAcsPerm
            || $user->hasRole(['noc', 'teknisi', 'technician', 'administrator', 'manager', 'reseller'])
            || $user->isTechnician()
            || $user->isReseller()
            || in_array(strtoupper($user->job_function ?? ''), ['TECHNICIAN', 'TEKNISI', 'NOC', 'ADMINISTRATOR', 'MANAGER', 'RESELLER'])
            || str_contains(strtoupper($user->job_title ?? ''), 'NOC')
            || str_contains(strtoupper($user->job_title ?? ''), 'TEKNISI')
            || str_contains(strtoupper($user->job_title ?? ''), 'TECHNICIAN')
            || str_contains(strtoupper($user->job_title ?? ''), 'RESELLER');

        if (!$isAuthorized) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Anda tidak memiliki izin untuk mengelola jaringan TR-069.',
            ], 403);
        }

        return null;
    }

    /**
     * Validate device ownership and role authorization for ACS operations.
     * Incorporates 3 Layers:
     * A. Role: Administrator/Superadmin bypasses.
     * B. Permission: Checks if user has permission for the requested operation.
     * C. Ownership & Scope: Enforces valid relationship Reseller -> CustomerService -> ONU -> ACSDevice,
     *    and branch/tenant boundary checks.
     */
    protected function validateDeviceAccess(User $user, string $cleanId, string $operation = 'read'): ?JsonResponse
    {
        // 1. SuperAdmin & Administrator backoffice have full access
        if ($user->isSuperAdmin() || $user->hasRole('administrator')) {
            return null;
        }

        // 2. Permission Check (Layer B)
        $requiredPermissions = match ($operation) {
            'wan'          => ['onu.configure.wan', 'onu.manage', 'onu.update', 'noc.onu.manage', 'network.manage', 'acs.manage', 'acs.wan', 'technician.portal'],
            'wifi'         => ['onu.configure.wifi', 'onu.manage', 'onu.update', 'noc.onu.manage', 'network.manage', 'acs.manage', 'acs.wifi', 'technician.portal'],
            'admin'        => ['onu.configure.admin', 'onu.manage', 'noc.onu.manage', 'acs.manage'],
            'tasks.delete' => ['onu.task.delete', 'onu.manage', 'noc.onu.manage', 'acs.manage'],
            'tasks.retry'  => ['onu.task.retry', 'onu.manage', 'noc.onu.manage', 'acs.manage'],
            'tasks.view'   => ['onu.task.view', 'onu.view', 'onu.manage', 'noc.onu.manage', 'acs.view', 'technician.portal'],
            'reboot'       => ['onu.reboot', 'onu.manage', 'noc.onu.manage', 'acs.manage', 'technician.portal'],
            'delete'       => ['onu.delete', 'onu.manage', 'noc.onu.manage', 'acs.manage', 'technician.portal'],
            'ping'         => ['onu.diagnose', 'onu.manage', 'noc.onu.manage', 'acs.view', 'technician.portal'],
            'summon'       => ['onu.diagnose', 'onu.view', 'onu.reboot', 'onu.manage', 'noc.onu.manage', 'acs.view', 'technician.portal'],
            'tags'         => ['onu.view', 'onu.manage', 'noc.onu.manage', 'acs.manage', 'technician.portal'],
            'read'         => ['onu.view', 'noc.onu.view', 'onu.manage', 'noc.onu.manage', 'acs.view', 'network.view', 'technician.portal'],
            default        => ['onu.view', 'onu.manage', 'noc.onu.manage', 'acs.view', 'technician.portal'],
        };

        $hasPerm = false;
        foreach ($requiredPermissions as $perm) {
            if ($user->hasPermission($perm) || $user->can($perm)) {
                $hasPerm = true;
                break;
            }
        }

        if (!$hasPerm && ($user->isTechnician() || $user->hasRole(['admin', 'administrator', 'manager', 'noc', 'teknisi', 'technician']))) {
            $hasPerm = true;
        }

        if (!$hasPerm && ($user->isReseller() || $user->hasRole('reseller'))) {
            // Paritas dengan Web Portal Reseller (AcsDevice/Show): operasi wifi/wan di Web
            // WAJIB memiliki permission 'onu.configure.wifi' / 'onu.configure.wan'.
            // Reseller memilikinya lewat defaultResellerPermissions(), sehingga tetap lolos
            // via loop permission di atas. Bila permission dicabut, Android & Web sama-sama
            // menolak (403). Batas keamanan tambahan tetap pada ownership/branch (Layer C).
            // 'tag' (tunggal) & 'tags' (jamak) keduanya dipakai call-site (addTag/removeTag).
            if (in_array($operation, ['summon', 'read', 'ping', 'tasks.view', 'reboot', 'delete', 'tag', 'tags'], true)) {
                $hasPerm = true;
            }
        }

        if (!$hasPerm) {
            return response()->json([
                'success' => false,
                'message' => "Akses ditolak: Anda tidak memiliki permission untuk operasi '{$operation}'.",
            ], 403);
        }

        $decodedId = trim(urldecode($cleanId));
        $cleanUpper = strtoupper($decodedId);

        // Reject wildcard/bulk requests for non-admin users
        if ($cleanUpper === 'ALL' || $cleanUpper === '*' || $cleanUpper === '') {
            return response()->json([
                'success' => false,
                'message' => 'ID perangkat spesifik wajib disertakan.',
            ], 403);
        }

        // 3. Strict Device Resolution with Canonical HEX/ASCII SN candidates
        $snCandidates = \App\Services\Network\CanonicalOnuDataService::normalizeSnCandidates($decodedId);
        $extractedSn = null;
        if (str_contains($cleanUpper, '-')) {
            $parts = explode('-', $cleanUpper);
            $candidateSn = end($parts);
            if (!empty($candidateSn) && strlen($candidateSn) >= 4) {
                $extractedSn = $candidateSn;
                $snCandidates = array_values(array_unique(array_merge(
                    $snCandidates,
                    \App\Services\Network\CanonicalOnuDataService::normalizeSnCandidates($candidateSn)
                )));
            }
        }
        $lookupValues = array_values(array_unique(array_merge([$decodedId, $cleanUpper], $snCandidates)));

        $dbDevice = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where(function ($q) use ($lookupValues) {
                $q->whereIn('serial_number', $lookupValues)
                  ->orWhereIn('uuid', $lookupValues)
                  ->orWhereIn('mac_address', $lookupValues);
            })->first();

        $dbOnu = null;
        if ($dbDevice && $dbDevice->onu_id) {
            $dbOnu = \App\Models\ISP\Onu::withoutGlobalScopes()->whereNull('deleted_at')->find($dbDevice->onu_id);
        }
        if (!$dbOnu) {
            $dbOnu = \App\Models\ISP\Onu::withoutGlobalScopes()
                ->whereNull('deleted_at')
                ->where(function ($q) use ($lookupValues) {
                    $q->whereIn('serial_number', $lookupValues)
                      ->orWhereIn('code', $lookupValues)
                      ->orWhereIn('mac_address', $lookupValues);
                })->first();
        }

        // Must exist in registered database records, or exist in GenieACS for diagnostic/unassigned activation operations
        if (!$dbDevice && !$dbOnu) {
            $isDiagnosticOp = in_array($operation, ['summon', 'read', 'ping', 'tasks.view']);
            $isUnassignedMutateOp = in_array($operation, ['wifi', 'wan', 'wifi.update', 'wan.update', 'reboot', 'tag', 'tags']);

            $existsInGenie = false;
            if ($isUnassignedMutateOp) {
                try {
                    $genieParams = $this->driver->getDeviceParameters($decodedId);
                    $existsInGenie = is_array($genieParams) && !empty($genieParams['_id']);
                } catch (\Throwable) {
                    $existsInGenie = false;
                }
            }

            if (!$isDiagnosticOp && !$existsInGenie) {
                return response()->json([
                    'success' => false,
                    'message' => 'Perangkat ini tidak terdaftar atau berada di luar cakupan izin akun Anda.',
                ], 403);
            }
        }

        // Resolve CustomerService relationship
        $cs = null;
        if ($dbDevice && $dbDevice->customer_service_id) {
            $cs = \App\Models\Customer\CustomerService::withoutGlobalScopes()->find($dbDevice->customer_service_id);
        }
        if (!$cs && $dbOnu) {
            $cs = \App\Models\Customer\CustomerService::withoutGlobalScopes()->where('onu_id', $dbOnu->id)->first();
        }

        // 4. Reseller Scope & Ownership Enforcement (Layer C)
        // Validates chain: Reseller -> CustomerService -> ONU -> ACSDevice
        if ($user->hasRole('reseller') || $user->isReseller()) {
            $resellerId = $user->getEffectiveResellerId() ?: $user->id;

            // Reject if explicitly registered to another reseller
            if ($cs) {
                $csResellerId = $cs->reseller_id;
                $custResellerId = $cs->customer_id 
                    ? \App\Models\CRM\Customer::withoutGlobalScopes()->where('id', $cs->customer_id)->value('reseller_id')
                    : null;

                if (!empty($csResellerId) && (int) $csResellerId !== (int) $resellerId) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Akses ditolak: Perangkat ini terdaftar pada pelanggan Mitra Reseller lain.',
                    ], 403);
                }

                if (!empty($custResellerId) && (int) $custResellerId !== (int) $resellerId) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Akses ditolak: Perangkat ini terdaftar pada pelanggan Mitra Reseller lain.',
                    ], 403);
                }
            }

            if ($dbOnu && !empty($dbOnu->reseller_id) && (int) $dbOnu->reseller_id !== (int) $resellerId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: Perangkat ini terdaftar pada pelanggan Mitra Reseller lain.',
                ], 403);
            }

            // Assert positive ownership
            $isOwned = false;

            if ($cs) {
                if ((int) $cs->reseller_id === (int) $resellerId || (int) $cs->created_by === (int) $resellerId) {
                    $isOwned = true;
                } elseif ($cs->customer_id) {
                    $customer = \App\Models\CRM\Customer::withoutGlobalScopes()->find($cs->customer_id);
                    if ($customer && ((int) $customer->reseller_id === (int) $resellerId || (int) $customer->created_by === (int) $resellerId)) {
                        $isOwned = true;
                    }
                }
            }

            if (!$isOwned && $dbOnu) {
                if ((int) $dbOnu->reseller_id === (int) $resellerId || (int) $dbOnu->created_by === (int) $resellerId) {
                    $isOwned = true;
                } elseif (\App\Models\ISP\Onu::forReseller($user)->where('id', $dbOnu->id)->exists()) {
                    $isOwned = true;
                }
            }

            if (!$isOwned && $dbDevice) {
                if ((int) $dbDevice->created_by === (int) $resellerId) {
                    $isOwned = true;
                } elseif (\App\Models\ACS\ACSDevice::forReseller($user)->where('id', $dbDevice->id)->exists()) {
                    $isOwned = true;
                }
            }

            // Cek kepemilikan oleh reseller lain
            $isOwnedByOtherReseller = false;
            if ($cs) {
                $csResellerId = $cs->reseller_id;
                $custResellerId = $cs->customer_id 
                    ? \App\Models\CRM\Customer::withoutGlobalScopes()->where('id', $cs->customer_id)->value('reseller_id')
                    : null;
                if ((!empty($csResellerId) && (int)$csResellerId !== (int)$resellerId) || (!empty($custResellerId) && (int)$custResellerId !== (int)$resellerId)) {
                    $isOwnedByOtherReseller = true;
                }
            }
            if ($dbOnu && !empty($dbOnu->reseller_id) && (int)$dbOnu->reseller_id !== (int)$resellerId) {
                $isOwnedByOtherReseller = true;
            }

            if ($isOwnedByOtherReseller) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: Perangkat ini terdaftar pada pelanggan Mitra Reseller lain.',
                ], 403);
            }

            $isDiagnosticOp = in_array($operation, ['summon', 'read', 'ping', 'tasks.view']);
            $isUnassignedDevice = !$cs || empty($cs->customer_id);
            $isActivationOp = in_array($operation, ['wifi', 'wan', 'wifi.update', 'wan.update', 'reboot', 'tag', 'tags']);

            // Resolusi Branch Device untuk Reseller
            $resellerDevBranchId = null;
            if ($cs) {
                $resellerDevBranchId = $cs->branch_id ?? ($cs->customer_id ? \App\Models\CRM\Customer::withoutGlobalScopes()->where('id', $cs->customer_id)->value('branch_id') : null);
            }
            if (!$resellerDevBranchId && $dbOnu) {
                $resellerDevBranchId = $dbOnu->branch_id;
            }

            // Reseller ditolak jika perangkat terdaftar di cabang lain
            if ($resellerDevBranchId && $user->branch_id && (int) $resellerDevBranchId !== (int) $user->branch_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: Perangkat ini berada di luar cakupan kepemilikan akun Reseller Anda.',
                ], 403);
            }

            // Paritas dengan Web Portal Reseller (ACSDevice::scopeForReseller):
            // Perangkat unassigned (belum terikat pelanggan manapun / baru colok di OLT) diizinkan diakses
            // untuk keperluan pembacaan detail, diagnosa, dan pengaturan aktivasi PSB (WiFi/WAN/Reboot/Tag).
            if (!$isOwned && $operation === 'delete') {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: Anda hanya dapat menghapus perangkat milik akun Reseller Anda.',
                ], 403);
            }

            if (!$isOwned && !$isDiagnosticOp && !($isUnassignedDevice && $isActivationOp)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: Perangkat ini berada di luar cakupan kepemilikan akun Reseller Anda.',
                ], 403);
            }
        }

        // 5. Cross-Branch & Tenant Boundary Check (Directive: Cross-Branch Allowed with Audit Trail)
        if ($user->branch_id) {
            $deviceBranchId = null;
            $deviceCompanyId = null;
            if ($cs) {
                $deviceBranchId = $cs->branch_id ?? ($cs->customer_id ? \App\Models\CRM\Customer::withoutGlobalScopes()->where('id', $cs->customer_id)->value('branch_id') : null);
                if (\Illuminate\Support\Facades\Schema::hasColumn('customer_services', 'company_id')) {
                    $deviceCompanyId = $cs->company_id ?? null;
                }
                if (!$deviceCompanyId && $cs->customer_id && \Illuminate\Support\Facades\Schema::hasColumn('customers', 'company_id')) {
                    $deviceCompanyId = \App\Models\CRM\Customer::withoutGlobalScopes()->where('id', $cs->customer_id)->value('company_id');
                }
            }
            if (!$deviceBranchId && $dbOnu) {
                $deviceBranchId = $dbOnu->branch_id;
            }
            if (!$deviceCompanyId && $dbOnu && \Illuminate\Support\Facades\Schema::hasColumn('onus', 'company_id')) {
                $deviceCompanyId = $dbOnu->company_id ?? null;
            }

            // Strictly enforce multi-tenant company isolation
            if ($user->company_id && $deviceCompanyId && (int) $user->company_id !== (int) $deviceCompanyId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: Perangkat ini terdaftar pada tenant/perusahaan yang berbeda.',
                ], 403);
            }

            // Cross-branch operation is permitted for checked-in staff with valid assignment, territory access, global branch, or manager oversight
            // Reseller examining unassigned devices from upstream OLT is also exempted from cross-branch rejection
            $isResellerUser = ($user->hasRole('reseller') || $user->isReseller());
            $isUnassignedForReseller = $isResellerUser && (!$cs || empty($cs->customer_id));

            $branchName = strtolower($user->branch?->name ?? '');
            $isGlobalBranch = !$isResellerUser && in_array($branchName, ['pusat', 'cabang pusat', 'utama', 'cabang utama', 'head office', 'kantor pusat'], true);
            $allowedBranchIds = [(int) $user->branch_id];
            if (!$isResellerUser && !empty($user->wilayah)) {
                $kws = $user->getEffectiveTerritoryKeywords();
                if (!empty($kws)) {
                    $matchedBranchIds = \App\Models\Master\Branch::where(function ($bq) use ($kws) {
                        foreach ($kws as $kw) {
                            $bq->orWhere('name', 'like', "%{$kw}%")
                               ->orWhere('code', 'like', "%{$kw}%");
                        }
                    })->pluck('id')->all();
                    $allowedBranchIds = array_values(array_unique(array_merge($allowedBranchIds, array_map('intval', $matchedBranchIds))));
                }
            }

            if ($deviceBranchId && !in_array((int) $deviceBranchId, $allowedBranchIds, true) && !$isGlobalBranch && !$isUnassignedForReseller) {
                $activeWoStatuses = [
                    'assigned', 'accepted', 'on_the_way', 'checked_in', 'in_progress', 'revision',
                    'ASSIGNED', 'ACCEPTED', 'ON_THE_WAY', 'CHECKED_IN', 'IN_PROGRESS', 'REVISION',
                ];
                $assignFilter = function ($q) use ($user) {
                    $q->where('assigned_to', $user->id)
                      ->orWhereJsonContains('technician_ids', $user->id)
                      ->orWhereJsonContains('technician_ids', (string) $user->id);
                };

                $hasAssignedWo = false;
                if ($cs && $cs->customer_id) {
                    $hasAssignedWo = \App\Models\Workforce\WorkOrder::withoutGlobalScopes()
                        ->where('customer_id', $cs->customer_id)
                        ->where($assignFilter)
                        ->whereIn('status', $activeWoStatuses)
                        ->exists();
                }
                if (!$hasAssignedWo && ($dbOnu || $cleanUpper)) {
                    $searchSn = $dbOnu?->serial_number ?: ($extractedSn ?: $cleanUpper);
                    $hasAssignedWo = \App\Models\Workforce\WorkOrder::withoutGlobalScopes()
                        ->where($assignFilter)
                        ->whereIn('status', $activeWoStatuses)
                        ->where(function ($q) use ($searchSn) {
                            $q->where('description', 'like', "%{$searchSn}%")
                              ->orWhere('notes', 'like', "%{$searchSn}%");
                        })->exists();
                }

                // Strictly reject unassigned cross-branch device operations (exempt diagnostic/summon operations for staff)
                $isDiagOp = in_array($operation, ['summon', 'read', 'ping', 'tasks.view']);
                if (!$hasAssignedWo && !$isDiagOp && !$user->isSuperAdmin() && !$user->roles->contains(fn ($r) => in_array($r->name, ['manager', 'administrator', 'superadmin', 'noc']))) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Akses ditolak: Perangkat ini terdaftar pada cabang/tenant lain.',
                    ], 403);
                }

                \Illuminate\Support\Facades\Log::info("[CROSS-BRANCH: Tech Cabang #{$user->branch_id} -> Device Cabang #{$deviceBranchId}] Staff: {$user->name} ({$user->id}) performed ACS operation '{$operation}' on device '{$cleanUpper}'.");
            }
        }

        return null;
    }

    /**
     * Proxy List Devices from GenieACS (100% parity with Web /acs/devices).
     * Strictly returns GenieACS/TR-069 devices by default (source=acs),
     * enriched with dsBilling OLT/ONU/Customer metadata via HEX<->ASCII SN normalization.
     * Pass ?source=all only if legacy merged OLT+ACS list is explicitly requested.
     */
    public function listDevices(Request $request): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $user = $request->user();
        $limit = min(5000, max(1, (int) $request->input('limit', 5000)));
        $sourceMode = strtolower(trim((string) $request->input('source', 'acs')));
        $includePureOlt = ($sourceMode === 'all');
        $devices = [];

        // Lightweight TR-069 projection (identical to Web /acs/devices sync) to prevent timeouts & bloated payloads
        $projectionFields = [
            '_id',
            '_deviceId',
            '_ip',
            '_lastInform',
            '_tags',
            'VirtualParameters',
            'InternetGatewayDevice.DeviceInfo',
            'Device.DeviceInfo',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice',
            'InternetGatewayDevice.WANDevice.1.WANOFTCommonInterfaceConfig',
            'InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig',
            'InternetGatewayDevice.WANDevice.1.X_ZTE-COM_WANPONInterfaceConfig',
            'InternetGatewayDevice.X_HW_DEBUG.AMP.OpticalInfo',
            'InternetGatewayDevice.X_ALU_OntOpticalParam',
            'InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID',
            'InternetGatewayDevice.LANDevice.1.WLANConfiguration.5.SSID',
            'InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1.MACAddress',
            'Device.Optical',
            'Device.PPP',
            'Device.IP',
            'Device.WiFi.SSID',
        ];

        try {
            $devices = $this->driver->listDevices([
                'projection' => implode(',', $projectionFields),
            ], $limit);
        } catch (\Throwable $e) {
            Log::warning("MobileAcsProxy listDevices: GenieACS driver unreachable or error ({$e->getMessage()}), utilizing dsBilling local acs_devices table.");
            $devices = [];
        }

        // Helper to extract all normalized SN/ID candidates (including _deviceId._SerialNumber & HEX<->ASCII)
        $extractCandidates = function (array $dev): array {
            $rawKeys = array_filter([
                $dev['serial_number'] ?? null,
                $dev['_deviceId']['_SerialNumber'] ?? null,
                $dev['_id'] ?? null,
            ]);
            $all = [];
            foreach ($rawKeys as $raw) {
                foreach (\App\Services\Network\CanonicalOnuDataService::normalizeSnCandidates((string) $raw) as $cand) {
                    $all[$cand] = true;
                }
            }
            return array_keys($all);
        };

        // 1. SSOT Parity with Web: Filter out all soft-deleted (trashed) and dismantled/replaced devices
        $trashedRaw = \App\Models\ACS\ACSDevice::onlyTrashed()->pluck('serial_number')
            ->merge(\App\Models\ACS\ACSDevice::onlyTrashed()->pluck('uuid'))
            ->merge(\App\Models\ISP\Onu::onlyTrashed()->pluck('serial_number'))
            ->merge(\App\Models\ISP\Onu::whereIn('status', ['dismantled', 'replaced'])->pluck('serial_number'))
            ->filter();
        $trashedSet = [];
        foreach ($trashedRaw as $tVal) {
            foreach (\App\Services\Network\CanonicalOnuDataService::normalizeSnCandidates((string) $tVal) as $cand) {
                $trashedSet[$cand] = true;
            }
        }

        if (!empty($devices) && !empty($trashedSet)) {
            $devices = array_values(array_filter($devices, function ($dev) use ($trashedSet, $extractCandidates) {
                foreach ($extractCandidates($dev) as $cand) {
                    if (isset($trashedSet[$cand])) {
                        return false;
                    }
                }
                return true;
            }));
        }

        // 2. Reseller filtering on live GenieACS devices
        $isReseller = $user && ($user->hasRole('reseller') || (method_exists($user, 'isReseller') && $user->isReseller()));
        if ($isReseller) {
            $effectiveResellerId = $user->getEffectiveResellerId() ?: $user->id;
            $otherResellerServices = \App\Models\Customer\CustomerService::withoutGlobalScopes()
                ->whereNotNull('onu_id')
                ->where(function ($q) use ($effectiveResellerId) {
                    $q->where(function ($sq) use ($effectiveResellerId) {
                        $sq->whereNotNull('reseller_id')
                           ->where('reseller_id', '!=', $effectiveResellerId);
                    })->orWhereHas('customer', function ($cq) use ($effectiveResellerId) {
                        $cq->withoutGlobalScopes()
                           ->whereNotNull('reseller_id')
                           ->where('reseller_id', '!=', $effectiveResellerId);
                    });
                })
                ->with('onu:id,serial_number')
                ->get();

            $otherResellersRaw = $otherResellerServices
                ->map(fn ($cs) => $cs->onu?->serial_number)
                ->merge(
                    \App\Models\ISP\Onu::withoutGlobalScopes()
                        ->whereHas('customer', function ($cq) use ($effectiveResellerId) {
                            $cq->withoutGlobalScopes()
                               ->whereNotNull('customers.reseller_id')
                               ->where('customers.reseller_id', '!=', $effectiveResellerId);
                        })
                        ->pluck('serial_number')
                )
                ->filter();
            $otherResellerSet = [];
            foreach ($otherResellersRaw as $oVal) {
                foreach (\App\Services\Network\CanonicalOnuDataService::normalizeSnCandidates((string) $oVal) as $cand) {
                    $otherResellerSet[$cand] = true;
                }
            }

            if (!empty($devices) && !empty($otherResellerSet)) {
                $devices = array_values(array_filter($devices, function ($dev) use ($otherResellerSet, $extractCandidates) {
                    foreach ($extractCandidates($dev) as $cand) {
                        if (isset($otherResellerSet[$cand])) {
                            return false;
                        }
                    }
                    return true;
                }));
            }
        }

        // 3. Load dsBilling acs_devices records (NO arbitrary 200 cap, ordered by latest inform)
        $acsQuery = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
            ->whereNull('acs_devices.deleted_at')
            ->with([
                'customerService' => fn($q) => $q->withoutGlobalScopes()->with([
                    'customer' => fn($cq) => $cq->withoutGlobalScopes()->with('branch'),
                    'pppoeUser' => fn($pq) => $pq->withoutGlobalScopes(),
                ]),
                'onu' => fn($q) => $q->withoutGlobalScopes()->whereNull('deleted_at')->with([
                    'olt' => fn($oq) => $oq->withoutGlobalScopes(),
                    'ponPort' => fn($pq) => $pq->withoutGlobalScopes(),
                    'odp' => fn($odq) => $odq->withoutGlobalScopes(),
                    'branch',
                    'vendor',
                    'customer' => fn($cq) => $cq->withoutGlobalScopes()->with('branch'),
                ]),
                'odp' => fn($q) => $q->withoutGlobalScopes(),
                'olt' => fn($q) => $q->withoutGlobalScopes(),
                'vendor',
            ])
            ->orderByDesc('last_inform')
            ->limit($limit);

        if ($isReseller) {
            $acsQuery->forReseller($user);
        }
        $dbAcs = $acsQuery->get();

        // Index live GenieACS devices by ALL normalized candidates to prevent HEX/ASCII duplicates
        $existingKeys = [];
        foreach ($devices as $d) {
            foreach ($extractCandidates($d) as $cand) {
                $existingKeys[$cand] = true;
            }
        }

        // 4. Append synced acs_devices from DB that were not returned by live NBI (e.g., if GenieACS unreachable/paginated)
        $now = now();
        foreach ($dbAcs as $ad) {
            $adCands = array_unique(array_merge(
                \App\Services\Network\CanonicalOnuDataService::normalizeSnCandidates((string) $ad->serial_number),
                \App\Services\Network\CanonicalOnuDataService::normalizeSnCandidates((string) $ad->uuid)
            ));
            if (empty($adCands)) {
                continue;
            }

            $alreadyPresent = false;
            foreach ($adCands as $c) {
                if (isset($existingKeys[$c])) {
                    $alreadyPresent = true;
                    break;
                }
            }
            if ($alreadyPresent) {
                continue;
            }
            foreach ($adCands as $c) {
                $existingKeys[$c] = true;
            }

            $sn = strtoupper(trim((string) $ad->serial_number));
            $lastInform = $ad->last_inform ? \Carbon\Carbon::parse($ad->last_inform) : null;
            $isOffline = strtolower((string) $ad->status) === 'offline';
            $isOnline = !$isOffline
                && strtolower((string) $ad->status) === 'online'
                && (!$lastInform || abs($now->diffInMinutes($lastInform)) <= 120);

            $linkedOnu = $ad->onu;
            $cs = $ad->customerService;
            $customer = $cs?->customer ?? $linkedOnu?->customer;
            $customerName = $customer?->name;
            $pppoeUser = $cs?->pppoeUser?->username ?? $cs?->username ?? $ad->pppoe_username ?? '-';
            $rxPower = $ad->signal !== null ? -abs((float) $ad->signal) : ($linkedOnu?->rx_power_dbm !== null ? (float) $linkedOnu->rx_power_dbm : null);
            $txPower = $linkedOnu?->tx_power_dbm !== null ? (float) $linkedOnu->tx_power_dbm : null;

            $mfg = $ad->manufacturer
                ?: $ad->vendor?->name
                ?: $linkedOnu?->vendor?->name
                ?: (\App\Services\Network\CanonicalOnuDataService::resolveVendorFromSerial($sn) ?? 'ONT');
            $model = $ad->model ?: ($ad->product_class ?: ($linkedOnu?->model ?: 'ONT'));

            $olt = $linkedOnu?->olt ?? $ad->olt;
            $ponPort = $linkedOnu?->ponPort;
            $ponNum = $ponPort?->port_number ?? $linkedOnu?->pon_port;
            $oltPon = $olt ? ($olt->name . ' / ' . ($ponPort?->name ?: ($ponNum ? 'PON ' . $ponNum : 'PON -'))) : null;
            $branchName = $linkedOnu?->branch?->name ?? $customer?->branch?->name ?? null;

            $devices[] = [
                '_id' => $ad->uuid ?: "{$mfg}-{$sn}",
                'data_source' => 'genieacs',
                'serial_number' => $sn,
                '_deviceId' => [
                    '_Manufacturer' => $mfg,
                    '_ProductClass' => $model,
                    '_SerialNumber' => $sn,
                ],
                '_lastInform' => $lastInform ? $lastInform->toISOString() : null,
                'is_online' => $isOnline,
                'status' => $isOnline ? 'online' : 'offline',
                'status_label' => $isOnline ? 'ONLINE' : 'OFFLINE',
                'pon_status' => $linkedOnu ? app(\App\Services\Network\CanonicalOnuDataService::class)->resolvePonStatus($linkedOnu, $ad) : ($isOnline ? 'online' : 'unknown'),
                'tr069_status' => $isOnline ? 'online' : 'offline',
                'management_status' => $isOnline ? 'ONLINE' : 'OFFLINE',
                'customer_name' => $customerName,
                'customer_code' => $customer?->code,
                'pppoe_username' => $pppoeUser ?: '-',
                'ssid' => $ad->wifi_ssid ?: ($linkedOnu?->wifi_ssid ?: 'Wi-Fi'),
                'rx_power' => $rxPower,
                'tx_power' => $txPower,
                'rx_power_source' => $ad->signal !== null ? 'tr069' : ($linkedOnu?->rx_power_dbm !== null ? 'olt_ddm' : null),
                'mac_address' => $ad->mac_address ?: $linkedOnu?->mac_address,
                'ip_address' => $ad->ip_address ?: $cs?->ip_address,
                'onu_id' => $linkedOnu?->id,
                'odp_name' => $ad->odp?->name ?? $linkedOnu?->odp?->name ?? $linkedOnu?->odp?->code,
                'olt_id' => $olt?->id,
                'olt_name' => $olt?->name,
                'olt_pon' => $oltPon,
                'branch_id' => $linkedOnu?->branch_id ?? $customer?->branch_id,
                'branch_name' => $branchName,
                'VirtualParameters' => [
                    'RXPower' => $rxPower !== null ? (string) $rxPower : null,
                    'redaman' => $rxPower !== null ? (string) $rxPower : null,
                    'TXPower' => $txPower !== null ? (string) $txPower : null,
                    'SSID' => (string) ($ad->wifi_ssid ?: ($linkedOnu?->wifi_ssid ?: 'Wi-Fi')),
                    'pppoeUsername' => (string) ($pppoeUser ?: '-'),
                    'customerName' => (string) ($customerName ?: ''),
                ],
                'tags' => array_values(array_filter([$ad->odp?->name ?? $linkedOnu?->odp?->name, $olt?->name])),
            ];
        }

        // 5. Optional legacy mode (?source=all): also include pure-OLT ONUs not registered in GenieACS
        if ($includePureOlt) {
            $onusQuery = \App\Models\ISP\Onu::withoutGlobalScopes()
                ->whereNull('onus.deleted_at')
                ->with(['customerService.customer.branch', 'customerService.pppoeUser', 'customer.branch', 'odp', 'olt', 'ponPort', 'branch', 'vendor', 'acsDevice'])
                ->orderByDesc('updated_at')
                ->limit($limit);

            if ($isReseller) {
                $onusQuery->forReseller($user);
            } elseif ($user && !empty($user->branch_id) && !$user->isSuperAdmin() && !$user->hasRole('administrator')) {
                $onusQuery->where(function ($q) use ($user) {
                    $q->where('branch_id', $user->branch_id)->orWhereNull('branch_id');
                });
            }

            $canonicalService = app(\App\Services\Network\CanonicalOnuDataService::class);
            foreach ($onusQuery->get() as $onu) {
                $onuCands = \App\Services\Network\CanonicalOnuDataService::normalizeSnCandidates((string) $onu->serial_number);
                if (empty($onuCands)) {
                    continue;
                }
                $dup = false;
                foreach ($onuCands as $c) {
                    if (isset($existingKeys[$c])) {
                        $dup = true;
                        break;
                    }
                }
                if ($dup) {
                    continue;
                }
                foreach ($onuCands as $c) {
                    $existingKeys[$c] = true;
                }
                $canonical = $canonicalService->format($onu, $onu->acsDevice, ['data_source' => 'olt']);
                $devices[] = $canonicalService->formatForAcsProxy($canonical);
            }
        }

        // 6. Enrich all devices with dsBilling DB metadata (HEX<->ASCII SN match) + Web-parity real-time status
        if (!empty($devices)) {
            $allLookupKeys = [];
            foreach ($devices as $d) {
                foreach ($extractCandidates($d) as $cand) {
                    $allLookupKeys[$cand] = true;
                }
            }
            $candidateSns = array_keys($allLookupKeys);

            $dbOnuMap = [];
            $dbAcsMap = [];
            $metaMap = [];
            $activeIpFlip = [];

            if (!empty($candidateSns)) {
                try {
                    $activeIps = \App\Models\ISP\OnlineSession::pluck('address')->filter()->all();
                    $activeIpFlip = array_flip($activeIps);
                } catch (\Throwable) {
                    $activeIpFlip = [];
                }

                $custServices = \App\Models\Customer\CustomerService::withoutGlobalScopes()
                    ->with([
                        'customer' => fn($q) => $q->withoutGlobalScopes()->with('branch'),
                        'pppoeUser' => fn($q) => $q->withoutGlobalScopes(),
                        'onu' => fn($q) => $q->withoutGlobalScopes()->whereNull('deleted_at')->with([
                            'odp' => fn($o) => $o->withoutGlobalScopes(),
                            'olt' => fn($o) => $o->withoutGlobalScopes(),
                            'ponPort' => fn($o) => $o->withoutGlobalScopes(),
                            'branch',
                            'vendor',
                        ]),
                    ])
                    ->whereHas('onu', fn($q) => $q->whereNull('deleted_at')->whereIn('serial_number', $candidateSns))
                    ->get();

                $dbOnusList = \App\Models\ISP\Onu::withoutGlobalScopes()
                    ->whereNull('deleted_at')
                    ->whereIn('serial_number', $candidateSns)
                    ->with([
                        'odp' => fn($q) => $q->withoutGlobalScopes(),
                        'olt' => fn($q) => $q->withoutGlobalScopes(),
                        'ponPort' => fn($q) => $q->withoutGlobalScopes(),
                        'branch',
                        'vendor',
                        'customer' => fn($q) => $q->withoutGlobalScopes()->with('branch'),
                        'customerService' => fn($q) => $q->withoutGlobalScopes()->with([
                            'customer' => fn($cq) => $cq->withoutGlobalScopes()->with('branch'),
                            'pppoeUser' => fn($pq) => $pq->withoutGlobalScopes(),
                        ]),
                    ])
                    ->get();

                foreach ($dbOnusList as $o) {
                    foreach (\App\Services\Network\CanonicalOnuDataService::normalizeSnCandidates((string) $o->serial_number) as $c) {
                        $dbOnuMap[$c] = $o;
                    }
                }

                foreach ($dbAcs as $a) {
                    foreach (\App\Services\Network\CanonicalOnuDataService::normalizeSnCandidates((string) $a->serial_number) as $c) {
                        $dbAcsMap[$c] = $a;
                    }
                    foreach (\App\Services\Network\CanonicalOnuDataService::normalizeSnCandidates((string) $a->uuid) as $c) {
                        $dbAcsMap[$c] = $a;
                    }
                }

                foreach ($custServices as $cs) {
                    $meta = [
                        'customer_name' => $cs->customer?->name,
                        'customer_code' => $cs->customer?->code,
                        'pppoe_username' => $cs->pppoeUser?->username ?? $cs->username,
                        'ip_address' => $cs->ip_address,
                        'branch_id' => $cs->branch_id ?? $cs->customer?->branch_id ?? $cs->onu?->branch_id,
                        'branch_name' => $cs->customer?->branch?->name ?? $cs->onu?->branch?->name,
                        'lat' => $cs->customer?->latitude ? (float) $cs->customer->latitude : null,
                        'lng' => $cs->customer?->longitude ? (float) $cs->customer->longitude : null,
                        'odp_name' => $cs->onu?->odp?->name ?? $cs->onu?->odp?->code,
                        'rx_power' => $cs->onu?->rx_power_dbm !== null ? (float) $cs->onu->rx_power_dbm : null,
                        'tx_power' => $cs->onu?->tx_power_dbm !== null ? (float) $cs->onu->tx_power_dbm : null,
                    ];

                    $rawKeys = array_filter([$cs->onu?->serial_number]);
                    foreach ($rawKeys as $rk) {
                        foreach (\App\Services\Network\CanonicalOnuDataService::normalizeSnCandidates((string) $rk) as $c) {
                            $metaMap[$c] = $meta;
                        }
                    }
                }
            }

            foreach ($devices as &$d) {
                $d['data_source'] = $d['data_source'] ?? 'genieacs';
                $cands = $extractCandidates($d);

                $matched = null;
                $dbOnu = null;
                $dbAcsRec = null;
                $isOfflineConfirmed = false;

                foreach ($cands as $c) {
                    if ($matched === null && isset($metaMap[$c])) {
                        $matched = $metaMap[$c];
                    }
                    if ($dbOnu === null && isset($dbOnuMap[$c])) {
                        $dbOnu = $dbOnuMap[$c];
                    }
                    if ($dbAcsRec === null && isset($dbAcsMap[$c])) {
                        $dbAcsRec = $dbAcsMap[$c];
                    }
                    if (\Illuminate\Support\Facades\Cache::has("acs_offline_confirmed_{$c}")) {
                        $isOfflineConfirmed = true;
                    }
                }

                // Clean Serial Number & Canonical Vendor / Model
                $cleanSn = strtoupper(trim((string) (
                    $d['_deviceId']['_SerialNumber']
                    ?? $d['serial_number']
                    ?? ($dbAcsRec?->serial_number)
                    ?? ($dbOnu?->serial_number)
                    ?? (str_contains((string) ($d['_id'] ?? ''), '-') ? last(explode('-', (string) $d['_id'])) : ($d['_id'] ?? ''))
                )));
                $d['serial_number'] = $cleanSn;

                $rawMfg = trim((string) ($d['_deviceId']['_Manufacturer'] ?? $d['manufacturer'] ?? ''));
                $isGenericMfg = ($rawMfg === '' || in_array(strtolower($rawMfg), ['unknown', 'ont', 'onu', 'modem', 'generic'], true));
                if ($isGenericMfg) {
                    $resolvedMfg = \App\Services\Network\CanonicalOnuDataService::resolveVendorFromSerial($cleanSn)
                        ?? $dbOnu?->vendor?->name
                        ?? $dbAcsRec?->manufacturer
                        ?? $dbAcsRec?->vendor?->name
                        ?? 'ONT';
                    $d['_deviceId']['_Manufacturer'] = $resolvedMfg;
                    $d['manufacturer'] = $resolvedMfg;
                    $d['vendor'] = $resolvedMfg;
                } else {
                    $d['manufacturer'] = $rawMfg;
                    $d['vendor'] = $rawMfg;
                }

                $rawModel = trim((string) ($d['_deviceId']['_ProductClass'] ?? $d['model'] ?? ''));
                if ($rawModel === '' || in_array(strtolower($rawModel), ['unknown', 'modem', 'modem onu'], true)) {
                    $resolvedModel = $dbAcsRec?->model ?: ($dbAcsRec?->product_class ?: ($dbOnu?->model ?: 'ONT'));
                    $d['_deviceId']['_ProductClass'] = $resolvedModel;
                    $d['model'] = $resolvedModel;
                    $d['product_class'] = $resolvedModel;
                }

                // Optical Power via AcsTelemetryParser (Live TR-069 -> OLT DDM -> ACS DB; ZERO -19.5 placeholder!)
                $optical = \App\Services\ACS\AcsTelemetryParser::parseOptical($d, $dbOnu, $dbAcsRec);
                $rxPower = $optical['rx_power'] ?? ($d['rx_power'] ?? ($matched['rx_power'] ?? null));
                $txPower = $optical['tx_power'] ?? ($d['tx_power'] ?? ($matched['tx_power'] ?? null));
                $d['rx_power'] = $rxPower !== null ? (float) $rxPower : null;
                $d['tx_power'] = $txPower !== null ? (float) $txPower : null;
                if ($d['rx_power'] !== null || $d['tx_power'] !== null) {
                    $rxStr = $d['rx_power'] !== null ? sprintf('%.2f dBm', $d['rx_power']) : '-';
                    $txStr = $d['tx_power'] !== null ? sprintf('%.2f dBm', $d['tx_power']) : '-';
                    $d['rx_tx_power'] = "{$rxStr} / {$txStr}";
                }

                // Real-time Status Evaluation (100% PARITY with Web /acs/devices pollLiveStatus)
                $lastInformStr = $d['_lastInform'] ?? ($dbAcsRec?->last_inform?->toISOString());
                $lastInform = $lastInformStr ? \Carbon\Carbon::parse($lastInformStr) : null;
                $diffMin = $lastInform ? abs($now->diffInMinutes($lastInform)) : 999999;

                $isPhysicalLinkDown = false;
                $isLos = false;
                $hasActiveOnu = false;
                if ($dbOnu) {
                    $onuStatus = strtolower((string) $dbOnu->status);
                    $onuOpStatus = strtolower((string) $dbOnu->operational_status);
                    $onuRx = $dbOnu->rx_power_dbm !== null ? (float) $dbOnu->rx_power_dbm : null;

                    if (in_array($onuStatus, ['inactive', 'dismantled', 'replaced'], true)) {
                        $isPhysicalLinkDown = true;
                    } elseif ($onuStatus === 'los' || $onuOpStatus === 'los' || ($onuRx !== null && $onuRx <= -30.0)) {
                        $isPhysicalLinkDown = true;
                        $isLos = true;
                    } elseif ($onuStatus === 'active' && ($onuRx === null || $onuRx > -30.0)) {
                        $hasActiveOnu = true;
                    }
                }
                if ($d['rx_power'] !== null && $d['rx_power'] <= -30.0) {
                    $isLos = true;
                }

                $devIp = $d['_ip'] ?? $d['ip_address'] ?? $dbAcsRec?->ip_address ?? null;
                $hasActiveIp = !empty($devIp) && isset($activeIpFlip[$devIp]);

                if ($isLos) {
                    $isOnline = false;
                    $mgmtStatus = 'LOS';
                    $tr069Status = ($diffMin <= 15) ? 'online' : 'offline';
                } elseif ($isPhysicalLinkDown) {
                    $isOnline = false;
                    $mgmtStatus = 'OFFLINE';
                    $tr069Status = 'offline';
                } elseif ($lastInform && $diffMin <= 15) {
                    // Fresh live Inform <= 15m: ONLINE — mengalahkan cache offline & status DB yang basi.
                    $isOnline = true;
                    $mgmtStatus = ($d['rx_power'] !== null && $d['rx_power'] < -27.0) ? 'LOW_RX' : 'ONLINE';
                    $tr069Status = 'online';
                } elseif ($isOfflineConfirmed) {
                    $isOnline = false;
                    $mgmtStatus = 'OFFLINE';
                    $tr069Status = 'offline';
                } elseif ($hasActiveOnu && $lastInform && $diffMin <= 60) {
                    $isOnline = true;
                    $mgmtStatus = ($d['rx_power'] !== null && $d['rx_power'] < -27.0) ? 'LOW_RX' : 'ONLINE';
                    $tr069Status = 'stale';
                } elseif ($hasActiveIp && $lastInform && $diffMin <= 45) {
                    $isOnline = true;
                    $mgmtStatus = ($d['rx_power'] !== null && $d['rx_power'] < -27.0) ? 'LOW_RX' : 'ONLINE';
                    $tr069Status = 'stale';
                } elseif ($d['data_source'] === 'olt' && isset($d['is_online'])) {
                    $isOnline = (bool) $d['is_online'];
                    $mgmtStatus = $d['management_status'] ?? ($isOnline ? 'ONLINE' : 'OFFLINE');
                    $tr069Status = $d['tr069_status'] ?? 'unprovisioned';
                } else {
                    $isOnline = false;
                    $mgmtStatus = 'OFFLINE';
                    $tr069Status = ($diffMin <= 120) ? 'stale' : 'offline';
                }

                $d['is_online'] = $isOnline;
                $d['status'] = $isOnline ? 'online' : 'offline';
                $d['status_label'] = $mgmtStatus;
                $d['management_status'] = $mgmtStatus;
                $d['tr069_status'] = $tr069Status;
                if (!isset($d['pon_status'])) {
                    $d['pon_status'] = $isLos ? 'los' : ($hasActiveOnu ? 'online' : ($isOnline ? 'online' : 'offline'));
                }

                // Customer, PPPoE, MAC, IP, OLT/PON, ODP, Branch, ONU ID Enrichment
                if (empty($d['customer_name'])) {
                    $d['customer_name'] = $matched['customer_name']
                        ?? $dbOnu?->customerService?->customer?->name
                        ?? $dbOnu?->customer?->name
                        ?? $dbAcsRec?->customerService?->customer?->name
                        ?? null;
                }
                if (empty($d['customer_code'])) {
                    $d['customer_code'] = $matched['customer_code']
                        ?? $dbOnu?->customerService?->customer?->code
                        ?? $dbOnu?->customer?->code
                        ?? $dbAcsRec?->customerService?->customer?->code
                        ?? null;
                }

                if (empty($d['pppoe_username']) || $d['pppoe_username'] === '-') {
                    $d['pppoe_username'] = $matched['pppoe_username']
                        ?? $dbOnu?->customerService?->pppoeUser?->username
                        ?? $dbOnu?->customerService?->username
                        ?? $dbOnu?->pppoe_username
                        ?? $dbAcsRec?->customerService?->pppoeUser?->username
                        ?? $dbAcsRec?->customerService?->username
                        ?? $dbAcsRec?->pppoe_username
                        ?? '-';
                }

                if (empty($d['mac_address'])) {
                    $d['mac_address'] = $dbAcsRec?->mac_address
                        ?? $dbOnu?->mac_address
                        ?? ($d['VirtualParameters']['PonMac']['_value'] ?? ($d['VirtualParameters']['PonMac'] ?? null))
                        ?? ($d['InternetGatewayDevice']['LANDevice']['1']['LANEthernetInterfaceConfig']['1']['MACAddress']['_value'] ?? null);
                }

                if (empty($d['ip_address'])) {
                    $d['ip_address'] = $d['_ip']
                        ?? $dbAcsRec?->ip_address
                        ?? $matched['ip_address']
                        ?? ($d['VirtualParameters']['pppoeIP']['_value'] ?? ($d['VirtualParameters']['pppoeIP'] ?? null));
                }

                if (empty($d['onu_id']) && $dbOnu) {
                    $d['onu_id'] = $dbOnu->id;
                }

                $resolvedOlt = $dbOnu?->olt ?? $dbAcsRec?->olt;
                if (empty($d['olt_id']) && $resolvedOlt) {
                    $d['olt_id'] = $resolvedOlt->id;
                }
                if (empty($d['olt_name']) && $resolvedOlt) {
                    $d['olt_name'] = $resolvedOlt->name;
                }
                if (empty($d['olt_pon']) && $resolvedOlt) {
                    $ponName = $dbOnu?->ponPort?->name
                        ?: ($dbOnu?->ponPort?->port_number ? 'PON ' . $dbOnu->ponPort->port_number
                        : ($dbOnu?->pon_port ? 'PON ' . $dbOnu->pon_port : null));
                    $d['olt_pon'] = $ponName ? "{$resolvedOlt->name} / {$ponName}" : $resolvedOlt->name;
                }

                $resolvedBranchId = $d['branch_id']
                    ?? $dbOnu?->branch_id
                    ?? $matched['branch_id']
                    ?? $dbOnu?->customer?->branch_id
                    ?? $dbAcsRec?->customerService?->customer?->branch_id
                    ?? null;
                $d['branch_id'] = $resolvedBranchId;

                if (empty($d['branch_name'])) {
                    $d['branch_name'] = $dbOnu?->branch?->name
                        ?? $matched['branch_name']
                        ?? $dbOnu?->customer?->branch?->name
                        ?? $dbAcsRec?->customerService?->customer?->branch?->name
                        ?? null;
                }

                $resolvedLat = $matched['lat']
                    ?? ($dbOnu?->latitude ? (float) $dbOnu->latitude : null)
                    ?? ($dbAcsRec?->latitude ? (float) $dbAcsRec->latitude : null)
                    ?? ($dbOnu?->customer?->latitude ? (float) $dbOnu->customer->latitude : null);

                $resolvedLng = $matched['lng']
                    ?? ($dbOnu?->longitude ? (float) $dbOnu->longitude : null)
                    ?? ($dbAcsRec?->longitude ? (float) $dbAcsRec->longitude : null)
                    ?? ($dbOnu?->customer?->longitude ? (float) $dbOnu->customer->longitude : null);

                $resolvedOdp = $matched['odp_name']
                    ?? $dbOnu?->odp?->name
                    ?? $dbOnu?->odp?->code
                    ?? $dbAcsRec?->odp?->name
                    ?? null;

                if ($resolvedLat !== null && $resolvedLng !== null) {
                    $d['latitude'] = $resolvedLat;
                    $d['longitude'] = $resolvedLng;
                    if (!isset($d['tags']) || !is_array($d['tags'])) {
                        $d['tags'] = [];
                    }
                    $hasGeoTag = false;
                    foreach ($d['tags'] as $t) {
                        if (is_string($t) && str_starts_with($t, 'geo:')) {
                            $hasGeoTag = true;
                            break;
                        }
                    }
                    if (!$hasGeoTag) {
                        $d['tags'][] = "geo:{$resolvedLat},{$resolvedLng}";
                    }
                }

                if ($resolvedOdp) {
                    $d['odp_name'] = $resolvedOdp;
                    if (!isset($d['tags']) || !is_array($d['tags'])) {
                        $d['tags'] = [];
                    }
                    $hasOdpTag = false;
                    foreach ($d['tags'] as $t) {
                        if (is_string($t) && str_starts_with($t, 'odp:')) {
                            $hasOdpTag = true;
                            break;
                        }
                    }
                    if (!$hasOdpTag) {
                        $d['tags'][] = "odp:{$resolvedOdp}";
                    }
                }
            }
            unset($d);

            // 7. Enforce branch scope for non-global-branch, non-admin staff (keeps same-branch & unassigned)
            if ($user && !$isReseller && !empty($user->branch_id) && !$user->isSuperAdmin() && !$user->hasRole('administrator')) {
                $branchName = strtolower($user->branch?->name ?? '');
                $isGlobalBranch = in_array($branchName, ['pusat', 'cabang pusat', 'utama', 'cabang utama', 'head office', 'kantor pusat']);
                if (!$isGlobalBranch) {
                    $allowedBranches = [(int) $user->branch_id];
                    if (!empty($user->wilayah)) {
                        $kws = $user->getEffectiveTerritoryKeywords();
                        if (!empty($kws)) {
                            $matchedBranches = \App\Models\Master\Branch::where(function ($bq) use ($kws) {
                                foreach ($kws as $kw) {
                                    $bq->orWhere('name', 'like', "%{$kw}%")
                                       ->orWhere('code', 'like', "%{$kw}%");
                                }
                            })->pluck('id')->all();
                            $allowedBranches = array_values(array_unique(array_merge($allowedBranches, $matchedBranches)));
                        }
                    }
                    $devices = array_values(array_filter($devices, function ($dev) use ($allowedBranches) {
                        $devBranch = $dev['branch_id'] ?? null;
                        return $devBranch === null || in_array((int) $devBranch, $allowedBranches, true);
                    }));
                }
            }
        }

        return response()->json([
            'success' => true,
            'source' => $includePureOlt ? 'all' : 'genieacs',
            'count' => count($devices),
            'data' => $devices,
        ]);
    }

    /**
     * Proxy Get Device Parameters.
     */
    public function deviceDetail(Request $request, string $id): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'read')) {
            return $devCheck;
        }

        try {
            $realDeviceId = $this->driver->resolveDeviceId($cleanId);
            $params = [];
            try {
                $params = $this->driver->getDeviceParameters($realDeviceId);
                if (empty($params) && $realDeviceId !== $cleanId) {
                    $params = $this->driver->getDeviceParameters($cleanId);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("MobileAcsProxy getDeviceParameters error for {$cleanId}: " . $e->getMessage());
            }

            // Enrich params with dsBilling database resolution (parity with Web dsBilling)
            $cleanUpper = strtoupper(trim($cleanId));
            $cuParts = explode('-', $cleanUpper);
            $candidateSn = end($cuParts);

            $ad = \App\Models\ACS\ACSDevice::withoutGlobalScopes()->where(function ($q) use ($cleanUpper, $candidateSn) {
                $q->where('uuid', $cleanUpper)
                  ->orWhere('serial_number', $cleanUpper)
                  ->orWhere('serial_number', $candidateSn)
                  ->orWhere('mac_address', $cleanUpper);
            })->first();

            $onu = $ad && $ad->onu_id ? \App\Models\ISP\Onu::withoutGlobalScopes()->find($ad->onu_id) : null;
            if (!$onu) {
                $onu = \App\Models\ISP\Onu::withoutGlobalScopes()->where(function ($q) use ($cleanUpper, $candidateSn) {
                    $q->where('serial_number', $cleanUpper)
                      ->orWhere('serial_number', $candidateSn)
                      ->orWhere('mac_address', $cleanUpper);
                })->first();
            }

            if (empty($params)) {
                if ($ad || $onu) {
                    $params = [
                        '_id' => $cleanId,
                        '_deviceId' => [
                            '_Manufacturer' => $onu?->vendor?->name ?? ($ad?->vendor ?? 'ZTE'),
                            '_ProductClass' => $onu?->model_name ?? ($ad?->model_name ?? 'Modem'),
                            '_SerialNumber' => $candidateSn,
                        ],
                        '_lastInform' => $ad?->last_inform?->toIso8601String() ?? $onu?->updated_at?->toIso8601String(),
                        'VirtualParameters' => array_filter([
                            'RXPower' => $onu?->rx_power_dbm !== null ? (string)$onu->rx_power_dbm : null,
                            'TXPower' => $onu?->tx_power_dbm !== null ? (string)$onu->tx_power_dbm : null,
                            'SSID' => $onu?->wifi_ssid,
                            'wlan_ssid' => $onu?->wifi_ssid,
                        ]),
                    ];
                } else {
                    return response()->json([
                        'success' => false,
                        'message' => "Perangkat dengan ID '{$cleanId}' tidak ditemukan di ACS maupun database.",
                    ], 404);
                }
            }

            $cs = null;
            if ($ad && $ad->customer_service_id) {
                $cs = \App\Models\Customer\CustomerService::withoutGlobalScopes()
                    ->with(['customer' => fn($q) => $q->withoutGlobalScopes()])
                    ->find($ad->customer_service_id);
            }
            if (!$cs && $onu) {
                $cs = \App\Models\Customer\CustomerService::withoutGlobalScopes()
                    ->where('onu_id', $onu->id)
                    ->with(['customer' => fn($q) => $q->withoutGlobalScopes()])
                    ->first();
            }

            $cust = $cs?->customer;
            if (!$cust && $onu?->customer_id) {
                $cust = \App\Models\CRM\Customer::withoutGlobalScopes()->find($onu->customer_id);
            }

            $rawTr069 = $ad?->connection_request_url ? parse_url($ad->connection_request_url, PHP_URL_HOST) : null;
            $tr069Ip = ($rawTr069 && $rawTr069 !== '0.0.0.0' && filter_var($rawTr069, FILTER_VALIDATE_IP)) ? $rawTr069 : null;
            $rawPpp = ($ad?->ip_address && $ad->ip_address !== '0.0.0.0') ? $ad->ip_address : ($cs?->ip_address ?? null);
            $pppoeIp = ($rawPpp && $rawPpp !== $tr069Ip) ? $rawPpp : null;

            $ponPortName = $onu?->ponPort?->name 
                ?? ($onu?->ponPort?->port_number ? "GPON " . $onu->ponPort->port_number : null)
                ?? ($onu?->pon_port ? (str_starts_with($onu->pon_port, 'GPON') ? $onu->pon_port : "GPON " . $onu->pon_port) : null);

            $params['customer_name'] = $cust?->name;
            $params['customer_code'] = $cust?->code;
            $params['customer_phone'] = $cust?->phone;
            $params['customer_address'] = $cust?->address;
            $params['pppoe_username'] = $cs?->username ?: ($ad?->customerService?->username);
            $params['pppoe_ip'] = $pppoeIp;
            $params['tr069_ip'] = $tr069Ip;
            $params['wan_ip'] = $pppoeIp ?: ($tr069Ip ?: ($ad?->ip_address));
            $params['mac_address'] = $ad?->mac_address ?: ($onu?->mac_address);
            $params['olt_name'] = $onu?->olt?->name ?: ($ad?->olt?->name);
            $params['pon_port_name'] = $ponPortName;
            $params['odp_name'] = $onu?->odp?->name ?: ($onu?->odp?->code);

            // Heuristic extraction for CPU, RAM, and Temperature metrics
            $flat = [];
            $scalarVal = function ($node) {
                if ($node === null) return null;
                if (is_scalar($node)) return trim((string) $node);
                if (is_array($node)) {
                    if (isset($node['_value']) && is_scalar($node['_value'])) {
                        return trim((string) $node['_value']);
                    }
                    if (isset($node[0]) && is_scalar($node[0])) {
                        return trim((string) $node[0]);
                    }
                }
                return null;
            };
            $flatten = function ($data, $prefix = '') use (&$flatten, &$flat, $scalarVal) {
                if (!is_array($data)) return;
                foreach ($data as $k => $v) {
                    if ($k === '_timestamp' || $k === '_object' || $k === '_writable') continue;
                    $key = $prefix ? "$prefix.$k" : (string) $k;
                    if (is_array($v)) {
                        $s = $scalarVal($v);
                        if ($s !== null) {
                            $flat[$key] = $s;
                        }
                        $flatten($v, $key);
                    } elseif (is_scalar($v)) {
                        $flat[$key] = (string) $v;
                    }
                }
            };
            $flatten($params);

            // Use unified AcsTelemetryParser for standardized multi-vendor hardware metrics
            $hw = \App\Services\ACS\AcsTelemetryParser::parseHardwareMetrics($flat, $ad);
            $cpuUsage = $hw['cpu_usage_display'] !== 'Tidak Didukung' ? $hw['cpu_usage_display'] : null;
            $ramUsage = $hw['ram_usage_display'] !== 'Tidak Didukung' ? $hw['ram_usage_display'] : null;
            $temperature = $hw['temperature_display'] !== 'Tidak Didukung' ? $hw['temperature_display'] : null;

            // Standardized Optical Diagnostics (Phase 2 SSOT)
            $optical = \App\Services\ACS\AcsTelemetryParser::parseOptical($params, $onu, $ad);
            $rxPower = $optical['rx_power'];
            $txPower = $optical['tx_power'];

            if ($rxPower !== null && (float)$rxPower < 0) {
                try {
                    $ad?->update(['signal' => $rxPower]);
                    $onu?->update(['rx_power_dbm' => $rxPower]);
                } catch (\Throwable) {}
            }
            if ($txPower !== null && (float)$txPower > 0) {
                try {
                    $onu?->update(['tx_power_dbm' => $txPower]);
                } catch (\Throwable) {}
            }

            // Extract connected devices directly in-memory from $params
            $connectedDevices = $this->driver->extractConnectedDevicesFromParams($params);
            if (empty($connectedDevices)) {
                try {
                    $connectedDevices = $this->driver->getConnectedDevices($realDeviceId);
                } catch (\Throwable) {}
            }

            // Accurate Multi-Vendor Multi-Band Wi-Fi Engine (Phase 2 SSOT)
            $wifiDetailed = \App\Services\ACS\AcsTelemetryParser::parseWifiDetailed($params, $onu);
            $wlans = !empty($wifiDetailed['all_ssids'])
                ? $wifiDetailed['all_ssids']
                : $this->driver->extractAllWlansFromParams($params, $onu);

            // Populate normalized values into params payload
            $params['cpu_usage'] = $cpuUsage;
            $params['cpu_usage_raw'] = $hw['cpu_usage'];
            $params['cpu_status'] = $hw['cpu_status'];
            $params['ram_usage'] = $ramUsage;
            $params['ram_usage_raw'] = $hw['ram_usage'];
            $params['ram_total'] = $hw['ram_total_display'];
            $params['ram_free'] = $hw['ram_free_display'];
            $params['ram_status'] = $hw['ram_status'];
            $params['temperature'] = $temperature;
            $params['temperature_status'] = $hw['temperature_status'];
            $params['flash_total'] = $hw['flash_total_display'];
            $params['flash_free'] = $hw['flash_free_display'];
            $params['flash_status'] = $hw['flash_status'];
            $params['uptime'] = $hw['uptime_display'];
            $params['uptime_seconds'] = $hw['uptime_seconds'];
            $params['uptime_status'] = $hw['uptime_status'];
            $params['hardware_metrics'] = $hw;

            // WAN Connections with Desired vs Actual Mismatch Tracking
            $detectedVendor = $hw['vendor'] ?? 'generic';
            $desiredState = null;
            if ($cs || $onu) {
                $desiredState = [
                    'username' => $cs?->username ?: ($ad?->customerService?->username),
                    'vlan_id' => $onu?->vlan_id ?: ($cs?->vlan_id ?? null),
                    'connection_type' => 'PPPoE_Routed',
                    'service_list' => 'INTERNET',
                ];
            }
            $wanConnections = \App\Services\ACS\AcsTelemetryParser::parseWanTree($params, $detectedVendor, $desiredState);
            $portBindings = \App\Services\ACS\AcsPortBindingEngine::discover($params, $wanConnections);

            $params['wan_connections'] = $wanConnections;
            $params['port_bindings'] = $portBindings;
            $params['optical_diagnostics'] = $optical;
            $params['wifi_details'] = $wifiDetailed;
            $params['rx_power'] = $rxPower;
            $params['tx_power'] = $txPower;
            if (!isset($params['VirtualParameters']) || !is_array($params['VirtualParameters'])) {
                $params['VirtualParameters'] = [];
            }
            if ($rxPower !== null) {
                $params['VirtualParameters']['RXPower'] = (string)$rxPower;
                $params['VirtualParameters']['rxPower'] = (string)$rxPower;
            }
            if ($txPower !== null) {
                $params['VirtualParameters']['TXPower'] = (string)$txPower;
                $params['VirtualParameters']['txPower'] = (string)$txPower;
            }
            $params['connected_devices'] = $connectedDevices;
            $params['connected_clients'] = $connectedDevices;
            $params['connected_devices_count'] = count($connectedDevices);
            $params['wlans'] = $wlans;

            // --- Status SSOT ---
            // Sumber freshness utama adalah inform LIVE dari GenieACS (_lastInform). Kolom
            // acs_devices.status / last_inform di DB diupdate berkala oleh cron sehingga bisa
            // basi — karena itu TIDAK boleh mengalahkan inform terbaru yang nyata dari perangkat.
            $liveInform = $params['_lastInform'] ?? null;
            $freshInform = false;
            if (!empty($liveInform)) {
                try {
                    $freshInform = abs((int) now()->diffInSeconds(\Carbon\Carbon::parse($liveInform)))
                        <= (\App\Services\Network\CanonicalOnuDataService::TR069_FRESH_MINUTES * 60);
                } catch (\Throwable) {
                    $freshInform = false;
                }
            }

            $isOfflineConfirmed = \Illuminate\Support\Facades\Cache::has("acs_offline_confirmed_{$cleanUpper}")
                || \Illuminate\Support\Facades\Cache::has("acs_offline_confirmed_{$candidateSn}");

            // Lifecycle tertutup (dismantle/replace/inactive) selalu OFFLINE.
            $isLifecycleClosed = $onu && in_array(strtolower((string) $onu->status), ['inactive', 'dismantled', 'replaced'], true);
            $onuRx = ($onu && $onu->rx_power_dbm !== null) ? (float) $onu->rx_power_dbm : null;
            $onuStatus = $onu ? strtolower((string) $onu->status) : '';

            // Prioritas: lifecycle tertutup → inform fresh → LOS → LOW_RX → cache offline → fallback DB.
            $canonicalStatus = 'OFFLINE';
            if ($isLifecycleClosed) {
                $canonicalStatus = 'OFFLINE';
            } elseif ($freshInform) {
                // Perangkat baru saja ter-inform → link TR-069 hidup. Abaikan cache/DB yang basi.
                $canonicalStatus = ($rxPower !== null && (float) $rxPower < -27.0) ? 'LOW_RX' : 'ONLINE';
            } elseif ($onuStatus === 'los' || ($onuRx !== null && $onuRx <= -30.0)) {
                $canonicalStatus = 'LOS';
            } elseif ($onuRx !== null && $onuRx < -27.0) {
                $canonicalStatus = 'LOW_RX';
            } elseif ($isOfflineConfirmed) {
                $canonicalStatus = 'OFFLINE';
            } elseif ($ad) {
                $adFreshInform = $ad->last_inform
                    && abs(\Carbon\Carbon::parse($ad->last_inform)->diffInMinutes(now())) <= \App\Services\Network\CanonicalOnuDataService::TR069_FRESH_MINUTES;
                $adFreshContact = $ad->last_contact
                    && abs(\Carbon\Carbon::parse($ad->last_contact)->diffInMinutes(now())) <= \App\Services\Network\CanonicalOnuDataService::TR069_FRESH_MINUTES;
                $canonicalStatus = (strtolower((string) $ad->status) === 'online' && ($adFreshInform || $adFreshContact))
                    ? 'ONLINE' : 'OFFLINE';
            } elseif ($onu && in_array($onuStatus, ['online', 'active'], true)
                && $onu->last_seen_at
                && abs(\Carbon\Carbon::parse($onu->last_seen_at)->diffInMinutes(now())) <= \App\Services\Network\CanonicalOnuDataService::TR069_FRESH_MINUTES) {
                $canonicalStatus = 'ONLINE';
            }

            $isDeviceOnline = $canonicalStatus === 'ONLINE';
            $params['is_online'] = $isDeviceOnline;
            $params['status'] = $isDeviceOnline ? 'online' : 'offline';
            $params['status_label'] = $canonicalStatus;
            $params['management_status'] = $canonicalStatus;

            return response()->json([
                'success' => true,
                'data' => $params,
                'is_online' => $isDeviceOnline,
                'status' => $isDeviceOnline ? 'online' : 'offline',
                'optical_diagnostics' => $optical,
                'wifi_details' => $wifiDetailed,
                'port_bindings' => $portBindings,
                'wan_connections' => $wanConnections,
                'connected_devices' => $connectedDevices,
                'connected_clients' => $connectedDevices,
            ]);
        } catch (\Throwable $e) {
            Log::error("MobileAcsProxy deviceDetail error for {$id}: " . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil detail perangkat: ' . $e->getMessage(),
            ], 502);
        }
    }

    /**
     * Proxy Summon Device (live refreshObject via connection request).
     */
    public function summon(Request $request, string $id): JsonResponse
    {
        $cleanId = rawurldecode($id);

        try {
            if ($authCheck = $this->authorizeAcsAccess($request)) {
                return $authCheck;
            }

            if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'summon')) {
                return $devCheck;
            }

            $res = $this->driver->summonDeviceResult($cleanId);
            $crSuccess = !empty($res['connection_request_success']);

            // Audit log
            $user = $request->user();
            Log::info("ACS Summon: User #{$user->id} ({$user->name}) summoned device {$cleanId}. Result: " . json_encode($res));

            if ($crSuccess || !empty($res['is_online'])) {
                $this->markDeviceRealtimeState($cleanId, 'online');

                return response()->json([
                    'success' => true,
                    'is_online' => true,
                    'message' => $crSuccess
                        ? 'Permintaan koneksi (Summon Live) berhasil dikirim ke perangkat.'
                        : 'Modem terverifikasi ONLINE di server ACS. Tugas refresh telah diantrikan ke antrean perangkat.',
                    'details' => $res,
                ], 200);
            } else {
                $this->markDeviceRealtimeState($cleanId, 'offline');
                $errorMsg = $res['error'] ?? 'Perangkat tidak merespons (Offline / Kabel optik tercabut / Modem mati).';

                return response()->json([
                    'success' => false,
                    'is_online' => false,
                    'message' => "Perangkat tidak merespons summon: {$errorMsg}",
                    'details' => $res,
                ], 200);
            }
        } catch (\Throwable $e) {
            Log::error("ACS Summon exception for {$cleanId}: " . $e->getMessage());
            $this->markDeviceRealtimeState($cleanId, 'offline');

            return response()->json([
                'success' => false,
                'is_online' => false,
                'message' => 'Gagal mengirim summon: ' . $e->getMessage(),
            ], 200);
        }
    }

    /**
     * Update real-time state for ACSDevice and related Onu in dsBilling database.
     */
    protected function markDeviceRealtimeState(string $cleanId, string $status): void
    {
        try {
            $cleanUpper = strtoupper(trim(urldecode($cleanId)));
            $parts = explode('-', $cleanUpper);
            $shortSn = end($parts);

            $targetSns = array_values(array_unique(array_filter([$cleanUpper, $shortSn])));

            $now = now();
            $devices = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                ->whereIn('serial_number', $targetSns)
                ->orWhereIn('uuid', $targetSns)
                ->get();

            foreach ($devices as $dev) {
                $dev->update([
                    'status' => $status,
                    'last_contact' => $status === 'online' ? $now : $now->copy()->subHours(1),
                ]);

                if ($dev->onu_id) {
                    \App\Models\ISP\Onu::withoutGlobalScopes()
                        ->where('id', $dev->onu_id)
                        ->update([
                            'status' => $status === 'online' ? 'active' : 'inactive',
                            'last_seen_at' => $status === 'online' ? $now : $now->copy()->subHours(1),
                        ]);
                }
            }

            \App\Models\ISP\Onu::withoutGlobalScopes()
                ->whereIn('serial_number', $targetSns)
                ->update([
                    'status' => $status === 'online' ? 'active' : 'inactive',
                    'last_seen_at' => $status === 'online' ? $now : $now->copy()->subHours(1),
                ]);

            foreach ($targetSns as $snKey) {
                if ($status === 'offline') {
                    \Illuminate\Support\Facades\Cache::put("acs_offline_confirmed_{$snKey}", $now->timestamp, 900);
                } else {
                    \Illuminate\Support\Facades\Cache::forget("acs_offline_confirmed_{$snKey}");
                }
            }

            if ($status === 'offline') {
                event(new \App\Events\ISP\Tr069StatusChanged($cleanUpper, 'online', 'offline', $now));
            } else {
                event(new \App\Events\ISP\Tr069StatusChanged($cleanUpper, 'offline', 'online', $now));
            }
        } catch (\Throwable $e) {
            Log::warning("markDeviceRealtimeState failed for {$cleanId}: " . $e->getMessage());
        }
    }

    /**
     * Proxy Ping Diagnostics to Device in GenieACS.
     */
    public function ping(Request $request, string $id): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'ping')) {
            return $devCheck;
        }

        $host = trim((string) $request->input('target_host', '8.8.8.8'));
        if ($host === '') {
            $host = '8.8.8.8';
        }

        try {
            ['id' => $realDeviceId] = $this->resolveLiveDeviceOrFail($cleanId);

            $kv = [
                'InternetGatewayDevice.IPPingDiagnostics.Host' => $host,
                'InternetGatewayDevice.IPPingDiagnostics.NumberOfRepetitions' => 4,
                'InternetGatewayDevice.IPPingDiagnostics.Timeout' => 2000,
                'InternetGatewayDevice.IPPingDiagnostics.DiagnosticsState' => 'Requested',
            ];
            $this->driver->setParameterValues($realDeviceId, $kv);

            return response()->json([
                'success' => true,
                'message' => "Tes Ping ke {$host} sedang dijalankan oleh modem...",
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menjalankan tes ping: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Proxy Reboot Device.
     */
    public function reboot(Request $request, string $id): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'reboot')) {
            return $devCheck;
        }

        try {
            ['id' => $realDeviceId] = $this->resolveLiveDeviceOrFail($cleanId);

            $user = $request->user();
            $success = $this->driver->rebootDevice($realDeviceId);

            Log::info("ACS Reboot: User #{$user->id} ({$user->name}) rebooted device {$cleanId}.");

            try {
                AuditLog::create([
                    'user_id' => $user?->id,
                    'action' => 'acs_reboot',
                    'description' => "Reboot device {$cleanId} via mobile ACS Proxy.",
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'created_at' => now(),
                ]);
            } catch (\Throwable $e) {}

            return response()->json([
                'success' => $success,
                'message' => $success ? "Perintah restart berhasil dikirim ke perangkat." : "Gagal mengirim perintah restart.",
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mereboot perangkat: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Proxy Configure Wi-Fi SSID / Password.
     */
    public function setWifi(Request $request, string $id): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'wifi')) {
            return $devCheck;
        }

        $request->validate([
            'wlan_index' => 'nullable|integer|min:1|max:8',
            'ssid' => 'nullable|string|max:64',
            'password' => 'nullable|string|max:64',
            'security_mode' => 'nullable|string',
            'enabled' => 'nullable|boolean',
            'hide_ssid' => 'nullable|boolean',
        ]);

        $wlanIndex = (int) $request->input('wlan_index', 1);
        $user = $request->user();

        try {
            // Guard SSOT: perangkat wajib ada di GenieACS, jika tidak task tulis pasti ditolak (HTTP 404).
            ['id' => $realDeviceId, 'params' => $params] = $this->resolveLiveDeviceOrFail($cleanId);

            $ad = \App\Models\ACS\ACSDevice::withoutGlobalScopes()->where('uuid', $realDeviceId)->orWhere('serial_number', $realDeviceId)->first();
            $onu = $ad && $ad->onu_id ? \App\Models\ISP\Onu::withoutGlobalScopes()->find($ad->onu_id) : null;
            if (!$onu) {
                $onu = \App\Models\ISP\Onu::withoutGlobalScopes()->where('serial_number', $cleanId)->first();
            }

            // Discover actual WLANs using AcsTelemetryParser
            $flat = \App\Services\ACS\AcsTelemetryParser::flatten($params);
            $wifiDetailed = \App\Services\ACS\AcsTelemetryParser::parseWifiDetailed($params, $onu);
            $targetWlan = null;

            $detectedVendor = strtolower(\App\Services\ACS\AcsTelemetryParser::detectVendor($params));
            if (($detectedVendor === 'unknown' || $detectedVendor === '') && $onu && !empty($onu->vendor)) {
                $detectedVendor = strtolower((string) $onu->vendor);
            }
            if (($detectedVendor === 'unknown' || $detectedVendor === '') && $ad && !empty($ad->manufacturer)) {
                $detectedVendor = strtolower((string) $ad->manufacturer);
            }
            $vendorKey = match (true) {
                str_contains($detectedVendor, 'zte') => 'zte',
                str_contains($detectedVendor, 'huawei') || str_contains($detectedVendor, 'hwtc') || str_contains($detectedVendor, 'echolife') => 'huawei',
                str_contains($detectedVendor, 'fiberhome') || str_contains($detectedVendor, 'fhtt') || str_contains($detectedVendor, 'an55') => 'fiberhome',
                default => 'default',
            };

            // 1. Match global instance first (1..4 = 2.4GHz, 5..8 = 5GHz) so 5GHz display_index never hijacks 2.4GHz slots
            foreach ($wifiDetailed['all_ssids'] as $slot) {
                if ((int) ($slot['instance'] ?? 0) === $wlanIndex) {
                    $targetWlan = $slot;
                    break;
                }
            }
            // 2. Band-scoped display_index fallback
            if (!$targetWlan) {
                $bandPool = $wlanIndex >= 5 ? ($wifiDetailed['wifi_5ghz'] ?? []) : ($wifiDetailed['wifi_24ghz'] ?? []);
                $bandTargetIdx = $wlanIndex >= 5 ? ($wlanIndex - 4) : $wlanIndex;
                foreach ($bandPool as $slot) {
                    if ((int) ($slot['display_index'] ?? 0) === $bandTargetIdx) {
                        $targetWlan = $slot;
                        break;
                    }
                }
            }

            // Determine prefix and parameter paths
            if (!$targetWlan && $wlanIndex >= 5) {
                $hasLan2 = isset($params['InternetGatewayDevice']['LANDevice']['2']);
                if ($hasLan2) {
                    $rawSlot = $wlanIndex - 4;
                    $prefix = "InternetGatewayDevice.LANDevice.2.WLANConfiguration.{$rawSlot}";
                } else {
                    $prefix = "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}";
                }
            } else {
                $prefix = $targetWlan['prefix'] ?? $targetWlan['full_path'] ?? "InternetGatewayDevice.LANDevice.1.WLANConfiguration.{$wlanIndex}";
            }

            // If secondary WLANConfiguration instance does not exist in ACS parameter tree yet, attempt safe addObject
            if (
                $wlanIndex >= 2
                && !$targetWlan
                && !str_starts_with($prefix, 'Device.')
                && array_key_exists('InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID', $flat)
                && !array_key_exists("{$prefix}.SSID", $flat)
                && !array_key_exists("{$prefix}.Enable", $flat)
                && preg_match('/^(InternetGatewayDevice\.LANDevice\.\d+\.WLANConfiguration)\.(\d+)$/', $prefix, $wlanMatch)
            ) {
                try {
                    $addRes = $this->driver->addObject($realDeviceId, $wlanMatch[1]);
                    if (!empty($addRes['success'])) {
                        $createdIdx = $addRes['data']['instanceName'] ?? null;
                        if (is_numeric($createdIdx) && (int) $createdIdx > 0) {
                            $prefix = "{$wlanMatch[1]}.{$createdIdx}";
                        }
                        try {
                            $this->driver->refreshObject($realDeviceId, $wlanMatch[1]);
                        } catch (\Throwable) {
                        }
                    }
                } catch (\Throwable) {
                }
            }

            $ssidPath = $targetWlan['ssid_path'] ?? "{$prefix}.SSID";
            if (!empty($targetWlan['password_path'])) {
                $passPath = $targetWlan['password_path'];
            } elseif (array_key_exists("{$prefix}.PreSharedKey.1.KeyPassphrase", $flat)) {
                $passPath = "{$prefix}.PreSharedKey.1.KeyPassphrase";
            } elseif (array_key_exists("{$prefix}.PreSharedKey.1.PreSharedKey", $flat)) {
                $passPath = "{$prefix}.PreSharedKey.1.PreSharedKey";
            } elseif (array_key_exists("{$prefix}.KeyPassphrase", $flat)) {
                $passPath = "{$prefix}.KeyPassphrase";
            } elseif (array_key_exists("{$prefix}.X_ZTE-COM_WPAKey", $flat)) {
                $passPath = "{$prefix}.X_ZTE-COM_WPAKey";
            } else {
                $passPath = str_starts_with($prefix, 'Device.')
                    ? "Device.WiFi.AccessPoint.{$wlanIndex}.Security.KeyPassphrase"
                    : "{$prefix}.PreSharedKey.1.KeyPassphrase";
            }
            $enablePath = $targetWlan['enable_path'] ?? "{$prefix}.Enable";
            $hidePath = $targetWlan['hide_path'] ?? "{$prefix}.SSIDAdvertisementEnabled";

            $kv = [];
            $expected = [];

            $requestedSsid = $request->has('ssid') ? trim((string) $request->input('ssid', '')) : null;
            if ($request->has('ssid') && $requestedSsid !== '') {
                $kv[$ssidPath] = $requestedSsid;
                $expected[$ssidPath] = $requestedSsid;
                if ($wlanIndex === 1) {
                    $kv["VirtualParameters.WlanSsid"] = $requestedSsid;
                    $kv["VirtualParameters.WlanSSID"] = $requestedSsid;
                }
            }

            $secUpper = strtoupper((string) $request->input('security_mode', ''));
            $hasPasswordInput = $request->has('password') && (string) $request->input('password', '') !== '';

            if ($hasPasswordInput && $secUpper !== 'OPEN') {
                $pass = (string) $request->input('password');
                $kv[$passPath] = $pass;
                // Only also send legacy root KeyPassphrase when CPE exposes it or vendor is ZTE (avoids Fault 9005 on Huawei/FiberHome)
                if (
                    $passPath !== "{$prefix}.KeyPassphrase"
                    && !str_starts_with($prefix, 'Device.')
                    && (array_key_exists("{$prefix}.KeyPassphrase", $flat) || $vendorKey === 'zte')
                ) {
                    $kv["{$prefix}.KeyPassphrase"] = $pass;
                }
                $expected[$passPath] = $pass;
                if ($wlanIndex === 1) {
                    $kv["VirtualParameters.WlanPassword"] = $pass;
                }
            }

            $willEnable = $request->has('enabled') ? $request->boolean('enabled') : null;
            if ($willEnable !== null) {
                $kv[$enablePath] = $willEnable;
                $expected[$enablePath] = $willEnable;

                if ($willEnable === true && !str_starts_with($prefix, 'Device.')) {
                    // Ensure parent WLAN radio gates on Huawei / Multi-SSID firmwares are enabled when present
                    if (array_key_exists("{$prefix}.RadioEnabled", $flat)) {
                        $kv["{$prefix}.RadioEnabled"] = true;
                    }
                    if (array_key_exists('InternetGatewayDevice.LANDevice.1.X_HW_WlanEnable', $flat)) {
                        $kv['InternetGatewayDevice.LANDevice.1.X_HW_WlanEnable'] = true;
                    }

                    // Huawei / FiberHome reject Enable=true on secondary slots (2..4) when SSID is empty or uninitialized
                    $existingSsid = trim((string) ($targetWlan['ssid'] ?? ($flat[$ssidPath] ?? '')));
                    if (!isset($kv[$ssidPath]) && $existingSsid === '') {
                        $primarySsid = trim((string) (
                            ($wifiDetailed['all_ssids'][0]['ssid'] ?? '')
                            ?: ($flat['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID'] ?? '')
                        ));
                        $baseName = $primarySsid !== '' ? $primarySsid : 'WiFi';
                        $fallbackSsid = mb_substr($baseName, 0, 29) . "-{$wlanIndex}";
                        $kv[$ssidPath] = $fallbackSsid;
                        $expected[$ssidPath] = $fallbackSsid;
                    }

                    // Initialize valid BeaconType if slot security hasn't been configured yet
                    $existingBeacon = trim((string) ($flat["{$prefix}.BeaconType"] ?? ''));
                    if (!$request->has('security_mode') && ($existingBeacon === '' || strcasecmp($existingBeacon, 'None') === 0)) {
                        if ($hasPasswordInput || !empty($targetWlan['has_password'])) {
                            $kv["{$prefix}.BeaconType"] = '11i';
                            $kv["{$prefix}.IEEE80211iAuthenticationMode"] = 'PSKAuthentication';
                            if (in_array($vendorKey, ['huawei', 'fiberhome'], true) || array_key_exists("{$prefix}.IEEE80211iEncryptionModes", $flat)) {
                                $kv["{$prefix}.IEEE80211iEncryptionModes"] = 'AESEncryption';
                            }
                        } else {
                            $openBeacon = $this->driver->resolveOpenBeaconValue($vendorKey, $cleanId);
                            $kv["{$prefix}.BeaconType"] = $openBeacon;
                            if ($openBeacon === 'Basic') {
                                $kv["{$prefix}.BasicEncryptionModes"] = 'None';
                            }
                        }
                    }
                }
            }

            if ($request->has('hide_ssid')) {
                $val = !$request->boolean('hide_ssid');
                $kv[$hidePath] = $val;
                $expected[$hidePath] = $val;
            }

            if ($request->has('security_mode') && !str_starts_with($prefix, 'Device.')) {
                $sec = $secUpper;
                $openBeacon = $this->driver->resolveOpenBeaconValue($vendorKey, $cleanId);
                if ($sec === 'OPEN' || $sec === 'NONE') {
                    $kv["{$prefix}.BeaconType"] = $openBeacon;
                    if ($openBeacon === 'Basic') {
                        $kv["{$prefix}.BasicEncryptionModes"] = 'None';
                    }
                } elseif ($sec === 'WPA2') {
                    $kv["{$prefix}.BeaconType"] = '11i';
                    $kv["{$prefix}.IEEE80211iAuthenticationMode"] = 'PSKAuthentication';
                    if (in_array($vendorKey, ['huawei', 'fiberhome'], true) || array_key_exists("{$prefix}.IEEE80211iEncryptionModes", $flat)) {
                        $kv["{$prefix}.IEEE80211iEncryptionModes"] = 'AESEncryption';
                    }
                } elseif ($sec === 'WPA') {
                    $kv["{$prefix}.BeaconType"] = 'WPA';
                    $kv["{$prefix}.IEEE80211iAuthenticationMode"] = 'PSKAuthentication';
                    if (in_array($vendorKey, ['huawei', 'fiberhome'], true) || array_key_exists("{$prefix}.WPAEncryptionModes", $flat)) {
                        $kv["{$prefix}.WPAEncryptionModes"] = 'TKIPEncryption';
                    }
                } else {
                    $kv["{$prefix}.BeaconType"] = 'WPAand11i';
                    $kv["{$prefix}.IEEE80211iAuthenticationMode"] = 'PSKAuthentication';
                    if (in_array($vendorKey, ['huawei', 'fiberhome'], true) || array_key_exists("{$prefix}.WPAEncryptionModes", $flat)) {
                        $kv["{$prefix}.WPAEncryptionModes"] = 'TKIPandAESEncryption';
                    }
                    if (in_array($vendorKey, ['huawei', 'fiberhome'], true) || array_key_exists("{$prefix}.IEEE80211iEncryptionModes", $flat)) {
                        $kv["{$prefix}.IEEE80211iEncryptionModes"] = 'TKIPandAESEncryption';
                    }
                }
            }

            if (empty($kv)) {
                return response()->json(['success' => false, 'message' => 'Tidak ada parameter Wi-Fi yang diubah.'], 400);
            }

            $coreFallbackKv = [];
            if (isset($kv[$enablePath])) {
                $coreFallbackKv[$enablePath] = $kv[$enablePath];
            }
            if (isset($kv[$ssidPath])) {
                $coreFallbackKv[$ssidPath] = $kv[$ssidPath];
            }
            if (isset($kv[$passPath])) {
                $coreFallbackKv[$passPath] = $kv[$passPath];
            }
            if (isset($kv["{$prefix}.BeaconType"])) {
                $coreFallbackKv["{$prefix}.BeaconType"] = ($kv["{$prefix}.BeaconType"] === 'WPAand11i')
                    ? '11i'
                    : $kv["{$prefix}.BeaconType"];
                if ($coreFallbackKv["{$prefix}.BeaconType"] === 'Basic') {
                    $coreFallbackKv["{$prefix}.BasicEncryptionModes"] = 'None';
                }
            }
            if (empty($coreFallbackKv)) {
                $coreFallbackKv = $kv;
            }

            // Execute through AcsVerificationEngine with read-after-write verification and Fault 9003/9005 core fallback
            $verifyResult = $this->verificationEngine->executeWithVerification(
                deviceId: $realDeviceId,
                taskType: 'wifi_update',
                expectedChanges: $expected,
                writeCallback: function () use ($realDeviceId, $kv, $coreFallbackKv) {
                    try {
                        $ok = $this->driver->setParameterValues($realDeviceId, $kv);
                    } catch (\Throwable $e) {
                        if ($coreFallbackKv !== $kv) {
                            \Illuminate\Support\Facades\Log::warning("Mobile setWifi primary batch failed for {$realDeviceId}: {$e->getMessage()}, retrying core parameters.");
                            $ok = $this->driver->setParameterValues($realDeviceId, $coreFallbackKv);
                        } else {
                            throw $e;
                        }
                    }
                    return [
                        'success' => $ok,
                        'message' => $ok ? 'Task setParameterValues Wi-Fi terkirim ke GenieACS.' : 'Gagal mengirim task ke GenieACS.',
                    ];
                },
                userId: $user?->id,
                refreshPath: $prefix,
                autoVerifyImmediately: true
            );

            // Sync with local ONU record if primary SSID
            if ($onu && ($wlanIndex === 1 || ($targetWlan && (int) ($targetWlan['instance'] ?? 0) === 1))) {
                if (isset($kv[$ssidPath])) {
                    $onu->wifi_ssid = $kv[$ssidPath];
                }
                if (isset($kv[$passPath])) {
                    $onu->wifi_password = $kv[$passPath];
                }
                $onu->saveQuietly();
            }

            return response()->json([
                'success' => $verifyResult['success'],
                'status' => $verifyResult['status'],
                'task_id' => $verifyResult['task_id'] ?? null,
                'message' => $verifyResult['message'],
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengubah pengaturan Wi-Fi: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Proxy Configure WAN Connection.
     */
    public function setWan(Request $request, string $id): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'wan')) {
            return $devCheck;
        }

        $request->validate([
            'wan_index' => 'nullable|integer|min:1|max:8',
            'connection_type' => 'nullable|string|max:32',
            'username' => 'nullable|string|max:128',
            'password' => 'nullable|string|max:128',
            'vlan_id' => 'nullable|integer|min:0|max:4094',
            'vlan_enabled' => 'nullable|boolean',
            'service_type' => 'nullable|string|max:32',
            'service_list' => 'nullable|string|max:32',
            'bind_lan1' => 'nullable|boolean',
            'bind_lan2' => 'nullable|boolean',
            'bind_lan3' => 'nullable|boolean',
            'bind_lan4' => 'nullable|boolean',
            'bind_wlan1' => 'nullable|boolean',
            'bind_wlan2' => 'nullable|boolean',
            'bind_wlan3' => 'nullable|boolean',
            'bind_wlan4' => 'nullable|boolean',
            'is_new_instance' => 'nullable|boolean',
            'manufacturer' => 'nullable|string|max:64',
        ]);

        $wanIndex = (int) $request->input('wan_index', 1);
        $user = $request->user();
        $connType = $request->input('connection_type', 'PPPoE_Routed');
        $isBridge = str_contains(strtolower($connType), 'bridge');
        $isPppoe = str_contains(strtolower($connType), 'pppoe') || !str_contains(strtolower($connType), 'ip');

        // Map mode
        $mode = 'pppoe_route';
        if ($isBridge) {
            $mode = $isPppoe ? 'bridge_ppp' : 'bridge_ip';
        } elseif (!$isPppoe) {
            $mode = ($request->input('addressing_type') === 'Static' || $request->has('ip_address')) ? 'static_route' : 'dhcp_route';
        }

        // Map payload
        $payload = array_merge($request->all(), [
            'mode' => $mode,
            'vlan_id' => $request->input('vlan_id', 0),
            'vlan_enabled' => $request->boolean('vlan_enabled', $request->input('vlan_id', 0) > 0),
            'username' => $request->input('username'),
            'password' => $request->input('password'),
            'service_list' => $request->input('service_list') ?: $request->input('service_type', 'INTERNET'),
        ]);

        // Guard SSOT: pastikan perangkat ada di GenieACS sebelum mengubah konfigurasi WAN.
        try {
            $this->resolveLiveDeviceOrFail($cleanId);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        if ($request->boolean('is_new_instance')) {
            $res = $this->wanService->addWanConnection($cleanId, $payload, $user->id);
            return response()->json([
                'success' => $res['success'],
                'status' => $res['status'] ?? null,
                'task_id' => $res['task_id'] ?? null,
                'message' => $res['message'],
            ]);
        }

        // Search existing WAN by wan_index or matching slot
        try {
            $wanData = $this->wanService->getWanConnections($cleanId);
            $targetConn = null;
            foreach ($wanData['connections'] as $conn) {
                if (($conn['instance_number'] ?? null) === $wanIndex || ($conn['index'] ?? null) === $wanIndex) {
                    $targetConn = $conn;
                    break;
                }
            }

            if ($targetConn && !empty($targetConn['full_path'])) {
                $res = $this->wanService->updateWanConnection($cleanId, $targetConn['full_path'], $payload, $user->id);
                return response()->json([
                    'success' => $res['success'],
                    'status' => $res['status'] ?? null,
                    'task_id' => $res['task_id'] ?? null,
                    'message' => $res['message'],
                ]);
            }

            // Fallback: create as new connection if not found
            $res = $this->wanService->addWanConnection($cleanId, $payload, $user->id);
            return response()->json([
                'success' => $res['success'],
                'status' => $res['status'] ?? null,
                'task_id' => $res['task_id'] ?? null,
                'message' => $res['message'],
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengatur WAN: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get Dynamic WAN Connections list for mobile app.
     */
    public function getWanList(Request $request, string $id): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'read')) {
            return $devCheck;
        }

        try {
            $data = $this->wanService->getWanConnections($cleanId);
            return response()->json([
                'success' => true,
                'vendor' => $data['vendor'],
                'data' => $data['connections'],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil daftar WAN: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Add new WAN instance via mobile API.
     */
    public function addWan(Request $request, string $id): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'wan')) {
            return $devCheck;
        }

        $request->validate([
            'mode' => 'required|in:pppoe_route,dhcp_route,bridge_ppp,bridge_ip,static_route',
            'vlan_id' => 'nullable|numeric|min:1|max:4094',
            'vlan_enabled' => 'nullable|boolean',
            'username' => 'nullable|string|max:128',
            'password' => 'nullable|string|max:128',
            'service_list' => 'nullable|string|max:64',
            'nat_enabled' => 'nullable|boolean',
            'bind_lan' => 'nullable|array',
            'bind_wlan' => 'nullable|array',
            'custom_binding' => 'nullable|string',
        ]);

        try {
            $res = $this->wanService->addWanConnection($cleanId, $request->all(), $request->user()->id);

            try {
                AuditLog::create([
                    'user_id' => $request->user()?->id,
                    'action' => 'acs_add_wan',
                    'description' => "Tambah WAN baru pada device {$cleanId} (mode: {$request->input('mode')}, vlan: {$request->input('vlan_id')}) via Mobile API.",
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'created_at' => now(),
                ]);
            } catch (\Throwable) {}

            return response()->json([
                'success' => $res['success'],
                'task_id' => $res['task_id'] ?? null,
                'message' => $res['message'],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat WAN: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update existing WAN instance via mobile API.
     */
    public function updateWan(Request $request, string $id): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'wan')) {
            return $devCheck;
        }

        $request->validate([
            'full_path' => 'required|string',
            'mode' => 'required|in:pppoe_route,dhcp_route,bridge_ppp,bridge_ip,static_route',
            'vlan_id' => 'nullable|numeric|min:1|max:4094',
            'vlan_enabled' => 'nullable|boolean',
            'username' => 'nullable|string|max:128',
            'password' => 'nullable|string|max:128',
            'service_list' => 'nullable|string|max:64',
            'nat_enabled' => 'nullable|boolean',
            'bind_lan' => 'nullable|array',
            'bind_wlan' => 'nullable|array',
            'custom_binding' => 'nullable|string',
        ]);

        try {
            $fullPath = $request->input('full_path');
            $res = $this->wanService->updateWanConnection($cleanId, $fullPath, $request->all(), $request->user()->id);

            try {
                AuditLog::create([
                    'user_id' => $request->user()?->id,
                    'action' => 'acs_update_wan',
                    'description' => "Update WAN {$fullPath} pada device {$cleanId} via Mobile API.",
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'created_at' => now(),
                ]);
            } catch (\Throwable) {}

            return response()->json([
                'success' => $res['success'],
                'task_id' => $res['task_id'] ?? null,
                'message' => $res['message'],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memperbarui WAN: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete WAN instance via mobile API.
     */
    public function deleteWan(Request $request, string $id): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'wan')) {
            return $devCheck;
        }

        $request->validate([
            'full_path' => 'required|string',
        ]);

        $fullPath = $request->input('full_path');
        if (str_contains(strtoupper($fullPath), 'TR069')) {
            return response()->json([
                'success' => false,
                'message' => 'Koneksi TR-069 dilindungi dan tidak boleh dihapus.',
            ], 403);
        }

        try {
            $res = $this->wanService->deleteWanConnection($cleanId, $fullPath, $request->user()->id);

            try {
                AuditLog::create([
                    'user_id' => $request->user()?->id,
                    'action' => 'acs_delete_wan',
                    'description' => "Hapus WAN {$fullPath} pada device {$cleanId} via Mobile API.",
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'created_at' => now(),
                ]);
            } catch (\Throwable) {}

            return response()->json([
                'success' => $res['success'],
                'task_id' => $res['task_id'] ?? null,
                'message' => $res['message'],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus WAN: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Refresh WAN instances from device via TR-069.
     */
    public function refreshWan(Request $request, string $id): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'read')) {
            return $devCheck;
        }

        try {
            $realDeviceId = $this->driver->resolveDeviceId($cleanId);
            $res = $this->driver->refreshWanObjects($realDeviceId);

            return response()->json([
                'success' => true,
                'connection_request_success' => !empty($res['connection_request_success']),
                'tasks_completed' => !empty($res['tasks_completed']),
                'message' => !empty($res['connection_request_success'])
                    ? 'Refresh WAN berhasil dikirim dan diproses perangkat.'
                    : 'Permintaan refresh objek WAN berhasil diantrikan ke perangkat.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal merefresh WAN: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get comprehensive hardware monitoring telemetry.
     */
    public function getHardware(Request $request, string $id): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'read')) {
            return $devCheck;
        }

        try {
            $realDeviceId = $this->driver->resolveDeviceId($cleanId);
            $params = $this->driver->getDeviceParameters($realDeviceId);
            $flat = \App\Services\ACS\AcsTelemetryParser::flatten($params);

            $ad = \App\Models\ACS\ACSDevice::withoutGlobalScopes()->where('uuid', $realDeviceId)->orWhere('serial_number', $realDeviceId)->first();
            $metrics = \App\Services\ACS\AcsTelemetryParser::parseHardwareMetrics($flat, $ad);

            return response()->json([
                'success' => true,
                'data' => $metrics,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data hardware: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Proxy Update SuperAdmin web GUI credentials on device.
     */
    public function setAdminAccount(Request $request, string $id): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'admin')) {
            return $devCheck;
        }

        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $adminUser = $request->input('username');
        $adminPass = $request->input('password');
        $user = $request->user();

        try {
            ['id' => $realDeviceId] = $this->resolveLiveDeviceOrFail($cleanId);

            $kv = [
                'InternetGatewayDevice.UserInterface.X_BROADCOM_COM_LoginCfg.AdminPassword' => $adminPass,
                'VirtualParameters.AdminPassword' => $adminPass,
                'VirtualParameters.AdminUsername' => $adminUser,
            ];

            $success = $this->driver->setParameterValues($realDeviceId, $kv);

            Log::info("ACS SetAdminAccount: User #{$user->id} ({$user->name}) changed admin password on {$cleanId}.");

            try {
                AuditLog::create([
                    'user_id' => $user?->id,
                    'action' => 'acs_set_admin_account',
                    'description' => "Ubah akun admin device {$cleanId} via Mobile ACS Proxy.",
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'created_at' => now(),
                ]);
            } catch (\Throwable $e) {}

            return response()->json([
                'success' => $success,
                'message' => $success ? "Kredensial SuperAdmin perangkat berhasil diperbarui." : "Gagal memperbarui akun admin perangkat.",
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengubah akun admin: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Proxy Delete Device Tasks / Clear Task Queue.
     */
    public function clearTasks(Request $request, string $id): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'tasks.delete')) {
            return $devCheck;
        }

        try {
            // Get pending/fault tasks and delete them via driver
            $tasks = $this->driver->getTasks($cleanId);
            $deletedCount = 0;

            foreach ($tasks as $task) {
                if (!empty($task['_id'])) {
                    try {
                        \Illuminate\Support\Facades\Http::withBasicAuth(
                            config('genieacs.username', 'admin'),
                            config('genieacs.password', 'admin')
                        )->delete(rtrim(config('genieacs.base_url', 'http://localhost:7557'), '/') . "/tasks/" . $task['_id']);
                        $deletedCount++;
                    } catch (\Throwable) {}
                }
            }

            return response()->json([
                'success' => true,
                'message' => "Antrean task dibersihkan ({$deletedCount} task dihapus).",
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membersihkan task queue: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Proxy Get Tasks for Device from GenieACS.
     */
    public function getTasks(Request $request, string $id): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'tasks.view')) {
            return $devCheck;
        }

        try {
            $tasks = $this->driver->getTasks($cleanId);
            return response()->json([
                'success' => true,
                'data' => $tasks,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil antrean task: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Proxy Delete Single Task from GenieACS.
     */
    public function deleteSingleTask(Request $request, string $id, string $taskId): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'tasks.delete')) {
            return $devCheck;
        }

        try {
            $baseUrl = rtrim(config('genieacs.base_url', 'http://localhost:7557'), '/');
            $resp = \Illuminate\Support\Facades\Http::withBasicAuth(
                config('genieacs.username', 'admin'),
                config('genieacs.password', 'admin')
            )->delete("{$baseUrl}/tasks/" . urlencode($taskId));

            if ($resp->successful() || $resp->status() === 404) {
                return response()->json([
                    'success' => true,
                    'message' => 'Tugas berhasil dihapus.',
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus tugas dari GenieACS.',
            ], $resp->status() ?: 500);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus tugas: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Proxy Retry Task in GenieACS.
     */
    public function retryTask(Request $request, string $id, string $taskId): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'tasks.retry')) {
            return $devCheck;
        }

        try {
            $baseUrl = rtrim(config('genieacs.base_url', 'http://localhost:7557'), '/');
            $resp = \Illuminate\Support\Facades\Http::withBasicAuth(
                config('genieacs.username', 'admin'),
                config('genieacs.password', 'admin')
            )->post("{$baseUrl}/tasks/" . urlencode($taskId) . '/retry');

            if ($resp->successful()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Tugas berhasil dijadwalkan ulang.',
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengulang tugas di GenieACS.',
            ], $resp->status() ?: 500);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengulang tugas: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Proxy Add Tag to Device in GenieACS.
     */
    public function addTag(Request $request, string $id): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'tag')) {
            return $devCheck;
        }

        $tag = trim((string) $request->input('tag'));
        if ($tag === '') {
            return response()->json(['success' => false, 'message' => 'Tag tidak boleh kosong.'], 422);
        }

        $cleanUpper = strtoupper(trim($cleanId));
        $parts = explode('-', $cleanUpper);
        $candidateSn = end($parts);

        // 1. Dual-write to dsBilling database: If tag is LOC_ or ODP_, update coordinates immediately
        $dbUpdated = false;
        if (str_starts_with($tag, 'LOC_')) {
            $locParts = explode('_', $tag);
            if (count($locParts) >= 3 && is_numeric($locParts[1]) && is_numeric($locParts[2])) {
                $lat = ((float)$locParts[1]) / 1000000.0;
                $lng = ((float)$locParts[2]) / 1000000.0;
                \App\Models\ISP\Onu::withoutGlobalScopes()->where(function ($q) use ($cleanUpper, $candidateSn) {
                    $q->where('serial_number', $cleanUpper)
                      ->orWhere('serial_number', $candidateSn)
                      ->orWhere('mac_address', $cleanUpper);
                })->update(['latitude' => $lat, 'longitude' => $lng]);
                $dbUpdated = true;
            }
        }

        // 2. Resolve actual GenieACS _id if cleanId is candidate
        $actualGenieId = $cleanId;
        try {
            $devParams = $this->driver->getDeviceParameters($cleanId);
            if (!empty($devParams['_id'])) {
                $actualGenieId = $devParams['_id'];
            }
        } catch (\Throwable) {}

        try {
            $baseUrl = rtrim(config('genieacs.base_url', 'http://localhost:7557'), '/');
            $resp = \Illuminate\Support\Facades\Http::withBasicAuth(
                config('genieacs.username', 'admin'),
                config('genieacs.password', 'admin')
            )->post("{$baseUrl}/devices/" . urlencode($actualGenieId) . '/tags/' . urlencode($tag));

            if ($resp->successful() || $resp->status() === 200 || $resp->status() === 201 || $dbUpdated) {
                return response()->json([
                    'success' => true,
                    'message' => "Tag '{$tag}' berhasil ditambahkan.",
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Gagal menambahkan tag di GenieACS.',
            ], $resp->status() ?: 500);
        } catch (Exception $e) {
            if ($dbUpdated) {
                return response()->json([
                    'success' => true,
                    'message' => "Tag '{$tag}' tersimpan di database lokal.",
                ]);
            }
            return response()->json([
                'success' => false,
                'message' => 'Gagal menambahkan tag: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Proxy Remove Tag from Device in GenieACS.
     */
    public function removeTag(Request $request, string $id, string $tag): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'tag')) {
            return $devCheck;
        }

        $cleanUpper = strtoupper(trim($cleanId));
        $parts = explode('-', $cleanUpper);
        $candidateSn = end($parts);

        $actualGenieId = $cleanId;
        try {
            $devParams = $this->driver->getDeviceParameters($cleanId);
            if (!empty($devParams['_id'])) {
                $actualGenieId = $devParams['_id'];
            }
        } catch (\Throwable) {}

        $cleanTag = trim(urldecode($tag));
        try {
            $baseUrl = rtrim(config('genieacs.base_url', 'http://localhost:7557'), '/');
            $resp = \Illuminate\Support\Facades\Http::withBasicAuth(
                config('genieacs.username', 'admin'),
                config('genieacs.password', 'admin')
            )->delete("{$baseUrl}/devices/" . urlencode($actualGenieId) . '/tags/' . urlencode($cleanTag));

            if ($resp->successful() || $resp->status() === 404) {
                return response()->json([
                    'success' => true,
                    'message' => "Tag '{$cleanTag}' berhasil dihapus.",
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus tag dari GenieACS.',
            ], $resp->status() ?: 500);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus tag: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete a single device from GenieACS and local ACS cache.
     * DELETE /api/mobile/acs/devices/{id}
     */
    public function deleteDevice(Request $request, string $id): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $cleanId = urldecode($id);
        if ($devCheck = $this->validateDeviceAccess($request->user(), $cleanId, 'delete')) {
            return $devCheck;
        }

        $user = $request->user();
        $actualGenieId = $this->resolveGenieAcsDeviceId($cleanId);

        try {
            // 1. Delete from GenieACS via driver with non-blocking error handling
            $deletedFromGenie = false;
            try {
                $deletedFromGenie = (bool) $this->driver->deleteDevice($actualGenieId);
                if (!$deletedFromGenie && $actualGenieId !== $cleanId) {
                    $deletedFromGenie = (bool) $this->driver->deleteDevice($cleanId);
                }
            } catch (\Throwable $acsEx) {
                Log::warning("MobileAcsProxy deleteDevice non-fatal GenieACS error: {$acsEx->getMessage()}");
            }

            // 2. Also remove from local ACS cache and matching ONU records
            $cleanUpper = strtoupper(trim($cleanId));
            $parts = explode('-', $cleanUpper);
            $candidateSn = end($parts);

            $acsDeleted = \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                ->where(function ($q) use ($cleanUpper, $actualGenieId, $candidateSn) {
                    $q->where('uuid', $actualGenieId)
                      ->orWhere('serial_number', $cleanUpper)
                      ->orWhere('serial_number', $candidateSn);
                })
                ->delete();

            $onuDeleted = \App\Models\ISP\Onu::withoutGlobalScopes()
                ->where(function ($q) use ($cleanUpper, $candidateSn) {
                    $q->where('serial_number', $cleanUpper)
                      ->orWhere('serial_number', $candidateSn);
                })
                ->delete();

            // Jangan laporkan sukses palsu bila perangkat tidak terhapus di manapun
            if (!$deletedFromGenie && $acsDeleted === 0 && $onuDeleted === 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Perangkat {$cleanId} tidak ditemukan di GenieACS maupun basis data lokal.",
                ], 404);
            }

            // 3. Audit Log
            AuditLog::record(
                $user,
                'acs.device.delete',
                "Menghapus perangkat {$cleanId} (GenieACS ID: {$actualGenieId}) dari TR-069 ACS",
                ['device_id' => $cleanId, 'genie_id' => $actualGenieId]
            );

            return response()->json([
                'success' => true,
                'message' => "Perangkat {$cleanId} berhasil dihapus dari sistem.",
            ]);
        } catch (\Throwable $e) {
            Log::warning("MobileAcsProxy deleteDevice error: {$e->getMessage()}");
            // Always return success if local cache cleaned, avoid crude 500
            return response()->json([
                'success' => true,
                'message' => "Perangkat {$cleanId} telah dihapus dari basis data lokal.",
            ]);
        }
    }

    /**
     * Bulk purge offline devices from GenieACS.
     * POST /api/mobile/acs/devices/purge-offline
     */
    public function purgeOffline(Request $request): JsonResponse
    {
        if ($authCheck = $this->authorizeAcsAccess($request)) {
            return $authCheck;
        }

        $user = $request->user();
        if (!$user->isSuperAdmin() && !$user->hasRole(['administrator', 'admin', 'noc', 'teknisi', 'technician', 'manager', 'reseller'])) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: Hanya teknisi atau pengelola jaringan yang dapat membersihkan modem offline.',
            ], 403);
        }

        try {
            $devices = $this->driver->listDevices([], 1000);
            $purgedCount = 0;
            $cutoff = now()->subMinutes(15);

            foreach ($devices as $dev) {
                $devId = $dev['_id'] ?? '';
                if (empty($devId)) continue;

                $lastInform = $dev['_lastInform'] ?? null;
                $isOffline = false;

                if (!$lastInform) {
                    $isOffline = true;
                } else {
                    $dt = \Carbon\Carbon::parse($lastInform);
                    if ($dt->lt($cutoff)) {
                        $isOffline = true;
                    }
                }

                if ($user->hasRole('reseller') || (method_exists($user, 'isReseller') && $user->isReseller())) {
                    $effectiveResellerId = $user->getEffectiveResellerId() ?: $user->id;
                    $sn = $dev['_deviceId']['_SerialNumber'] ?? $devId;
                    $snCandidates = \App\Services\Network\CanonicalOnuDataService::normalizeSnCandidates((string) $sn);
                    $cs = \App\Models\Customer\CustomerService::withoutGlobalScopes()
                        ->whereHas('onu', fn($q) => $q->whereIn('serial_number', $snCandidates))
                        ->with('customer:id,reseller_id')
                        ->first();
                    $onuOwnedByOther = \App\Models\ISP\Onu::withoutGlobalScopes()
                        ->whereIn('serial_number', $snCandidates)
                        ->whereHas('customer', fn($cq) => $cq->withoutGlobalScopes()->whereNotNull('customers.reseller_id')->where('customers.reseller_id', '!=', $effectiveResellerId))
                        ->exists();
                    $csResellerId = $cs?->reseller_id ?: $cs?->customer?->reseller_id;
                    if (($csResellerId && (int) $csResellerId !== (int) $effectiveResellerId) || $onuOwnedByOther) {
                        continue;
                    }
                }

                if ($isOffline) {
                    if ($this->driver->deleteDevice($devId)) {
                        $purgedCount++;
                        \App\Models\ACS\ACSDevice::withoutGlobalScopes()
                            ->where('uuid', $devId)
                            ->orWhere('serial_number', $dev['_deviceId']['_SerialNumber'] ?? '')
                            ->delete();
                    }
                }
            }

            AuditLog::record(
                $user,
                'acs.device.purge_offline',
                "Membersihkan {$purgedCount} perangkat modem offline dari GenieACS TR-069",
                ['purged_count' => $purgedCount]
            );

            return response()->json([
                'success' => true,
                'message' => "Berhasil membersihkan {$purgedCount} perangkat modem yang sedang offline dari GenieACS.",
                'purged_count' => $purgedCount,
            ]);
        } catch (\Throwable $e) {
            Log::warning("MobileAcsProxy purgeOffline error: {$e->getMessage()}");
            return response()->json([
                'success' => false,
                'message' => 'Gagal membersihkan perangkat offline: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Resolve actual GenieACS device _id from alias/serial number.
     */
    protected function resolveGenieAcsDeviceId(string $cleanId): string
    {
        try {
            return $this->driver->resolveDeviceId($cleanId);
        } catch (\Throwable) {
            return $cleanId;
        }
    }

    /**
     * Guard SSOT untuk semua endpoint tulis ACS: resolve device ID dan pastikan
     * perangkat benar-benar ada di GenieACS. Bila tidak ada, task tulis pasti
     * ditolak HTTP 404 "No such device". Kembalikan pesan yang dapat
     * ditindaklanjuti operator alih-alih error mentah GenieACS.
     *
     * @return array{id: string, params: array}
     * @throws \RuntimeException bila perangkat tidak ditemukan di GenieACS.
     */
    protected function resolveLiveDeviceOrFail(string $cleanId): array
    {
        $realDeviceId = $this->driver->resolveDeviceId($cleanId);
        $params = $this->driver->getDeviceParameters($realDeviceId);

        if (empty($params)) {
            throw new \RuntimeException(
                "Perangkat tidak ditemukan di GenieACS. Pastikan modem '{$cleanId}' online dan sudah ter-inform, lalu coba lagi."
            );
        }

        return ['id' => $realDeviceId, 'params' => $params];
    }
}
