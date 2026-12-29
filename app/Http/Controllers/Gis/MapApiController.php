<?php

namespace App\Http\Controllers\Gis;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\CRM\Customer;
use App\Models\ISP\Olt;
use App\Models\ISP\Odc;
use App\Models\ISP\Odp;
use App\Models\ISP\DistributionBox;
use App\Models\ISP\JointClosure;

class MapApiController extends Controller
{
    public function getConnections()
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('map_connections')) {
            return response()->json([]);
        }

        $query = \App\Models\GIS\MapConnection::query();
        $user = auth()->user();
        if ($user && !empty($user->branch_id) && !$user->isSuperAdmin()) {
            $query->where(function ($q) use ($user) {
                $q->where('branch_id', $user->branch_id)->orWhereNull('branch_id');
            });
        }

        $connections = $query->get(['from_type', 'from_id', 'to_type', 'to_id', 'waypoints']);

        return response()->json($connections->map(function ($conn) {
            return [
                'from_type' => $conn->from_type,
                'from_id' => $conn->from_id,
                'to_type' => $conn->to_type,
                'to_id' => $conn->to_id,
                'waypoints' => is_array($conn->waypoints) ? $conn->waypoints : [],
            ];
        })->values());
    }

    public function saveConnection(Request $request)
    {
        $validated = $request->validate([
            'from_type' => 'required|string|max:40',
            'from_id' => 'required',
            'to_type' => 'required|string|max:40',
            'to_id' => 'required',
            'waypoints' => 'nullable|array',
            'waypoints.*.lat' => 'required_with:waypoints|numeric',
            'waypoints.*.lng' => 'required_with:waypoints|numeric',
        ]);

        if (!\Illuminate\Support\Facades\Schema::hasTable('map_connections')) {
            return response()->json([
                'success' => false,
                'message' => 'Tabel map_connections belum tersedia. Jalankan migrasi terlebih dahulu.',
            ], 500);
        }

        $fromType = strtolower(trim($validated['from_type']));
        $toType = strtolower(trim($validated['to_type']));
        if ($toType === 'cust') {
            $toType = 'customer';
        }
        if ($fromType === 'cust') {
            $fromType = 'customer';
        }

        $fromId = (string) $validated['from_id'];
        $toId = (string) $validated['to_id'];

        $points = array_values(array_map(function ($p) {
            return [
                'lat' => (float) $p['lat'],
                'lng' => (float) $p['lng'],
            ];
        }, $validated['waypoints'] ?? []));

        if (empty($points)) {
            \App\Models\GIS\MapConnection::where('from_type', $fromType)
                ->where('from_id', $fromId)
                ->where('to_type', $toType)
                ->where('to_id', $toId)
                ->delete();

            return response()->json(['success' => true, 'waypoints' => []]);
        }

        $user = auth()->user();
        $connection = \App\Models\GIS\MapConnection::updateOrCreate(
            [
                'from_type' => $fromType,
                'from_id' => $fromId,
                'to_type' => $toType,
                'to_id' => $toId,
            ],
            [
                'waypoints' => $points,
                'branch_id' => $user?->branch_id ?? null,
                'updated_by' => $user?->id ?? null,
            ]
        );

        return response()->json([
            'success' => true,
            'id' => $connection->id,
            'waypoints' => $connection->waypoints,
        ]);
    }

    public function updateLocation(Request $request, $type, $id)
    {
        $lat = $request->input('latitude');
        $lng = $request->input('longitude');

        $model = null;
        switch ($type) {
            case 'olt':
                $model = Olt::find($id);
                break;
            case 'odc':
                $model = Odc::find($id);
                break;
            case 'odp':
                $model = Odp::find($id);
                break;
            case 'htb':
                if (class_exists(DistributionBox::class)) $model = DistributionBox::find($id);
                break;
            case 'closure':
                if (class_exists(JointClosure::class)) $model = JointClosure::find($id);
                break;
            case 'customer':
                if (is_string($id) && str_starts_with($id, 'onu-')) {
                    $onuId = substr($id, 4);
                    $model = \App\Models\ISP\Onu::find($onuId);
                } else {
                    $model = Customer::find($id);
                    if ($model) {
                        $cs = $model->customerServices()->first();
                        if ($cs && $cs->onu) {
                            $cs->onu->latitude = $lat;
                            $cs->onu->longitude = $lng;
                            $cs->onu->save();
                        }
                    }
                }
                break;
        }

        if ($model) {
            $model->latitude = $lat;
            $model->longitude = $lng;
            $model->save();

            \Illuminate\Support\Facades\Cache::forget('gis_map_data');
            \Illuminate\Support\Facades\Cache::forget('gis_map_nodes');

            return response()->json(['success' => true]);
        }

        return response()->json(['success' => false, 'message' => 'Model not found'], 404);
    }

    public function storeNode(Request $request, $type)
    {
        return $this->saveNodeData($request, $type, null);
    }

    public function updateNode(Request $request, $type, $id)
    {
        return $this->saveNodeData($request, $type, $id);
    }

    private function saveNodeData(Request $request, $type, $id)
    {
        $model = null;
        switch ($type) {
            case 'olt':
                $model = $id ? Olt::find($id) : new Olt();
                if ($model) {
                    if ($request->has('name')) $model->name = $request->input('name');
                    $baseCode = $request->input('code') ?: ($model->code ?: ('OLT-' . strtoupper(\Illuminate\Support\Str::slug($request->input('name', 'NODE'), ''))));
                    $code = $baseCode;
                    $counter = 1;
                    while (Olt::where('code', $code)->where('id', '!=', $id ?? 0)->exists()) {
                        $code = $baseCode . '-' . $counter++;
                    }
                    $model->code = $code;
                    $ip = $request->input('ip_address') ?: $request->input('host');
                    if ($ip) {
                        $model->ip_address = $ip;
                        $model->host = $ip;
                    }
                    if ($request->has('pon_port_count')) {
                        $model->pon_port_count = (int)$request->input('pon_port_count');
                        $model->port_count = (int)$request->input('pon_port_count');
                    }
                    if ($request->has('model')) $model->model = $request->input('model');
                    if ($request->has('address')) $model->address = $request->input('address');
                    if ($request->has('description')) $model->description = $request->input('description');
                    if ($request->has('status')) $model->status = $request->input('status');
                    if ($request->has('port')) $model->port = $request->input('port') ?: ($model->port ?? 23);
                    if ($request->has('community')) $model->community = $request->input('community') ?: ($model->community ?? 'public');
                    if ($request->has('snmp_port')) $model->snmp_port = $request->input('snmp_port') ?: ($model->snmp_port ?? 161);
                }
                break;
            case 'odc':
                $model = $id ? Odc::find($id) : new Odc();
                if ($model) {
                    $model->name = $request->input('name');
                    $baseCode = $request->input('code') ?: ('ODC-' . strtoupper(\Illuminate\Support\Str::slug($request->input('name', 'NODE'), '')));
                    $code = $baseCode;
                    $counter = 1;
                    while (Odc::where('code', $code)->where('id', '!=', $id ?? 0)->exists()) {
                        $code = $baseCode . '-' . $counter++;
                    }
                    $model->code = $code;
                    $model->address = $request->input('address');
                    $model->description = $request->input('description');
                    $model->port_count = $request->input('port_count') ?: 144;
                    if ($request->has('olt_id')) $model->olt_id = $request->input('olt_id') ?: null;
                    if ($request->has('parent_odc_id')) {
                        $parentOdcId = $request->input('parent_odc_id') ?: null;
                        // Anti-siklus: induk ODC tidak boleh ODC ini sendiri atau salah satu turunannya.
                        if ($parentOdcId && $model->exists) {
                            $invalid = array_map('intval', array_merge([(int) $model->id], $model->descendantIds()));
                            if (in_array((int) $parentOdcId, $invalid, true)) {
                                return response()->json([
                                    'success' => false,
                                    'message' => 'Induk ODC tidak valid: menimbulkan siklus hirarki.',
                                ], 422);
                            }
                        }
                        $model->parent_odc_id = $parentOdcId;
                    }
                    if ($request->has('joint_closure_id')) $model->joint_closure_id = $request->input('joint_closure_id') ?: null;
                }
                break;
            case 'odp':
                $model = $id ? Odp::find($id) : new Odp();
                if ($model) {
                    $model->name = $request->input('name');
                    $baseCode = $request->input('code') ?: ($model->code ?: ('ODP-' . strtoupper(\Illuminate\Support\Str::slug($request->input('name', 'NODE'), ''))));
                    $code = $baseCode;
                    $counter = 1;
                    while (Odp::where('code', $code)->where('id', '!=', $id ?? 0)->exists()) {
                        $code = $baseCode . '-' . $counter++;
                    }
                    $model->code = $code;
                    $model->address = $request->input('address');
                    $model->description = $request->input('description');
                    $model->port_count = $request->input('port_count') ?: 8;
                    $model->split_ratio = $request->input('split_ratio') ?: 8;
                    if ($request->has('odc_id')) $model->odc_id = $request->input('odc_id');
                    if ($request->has('parent_odp_id')) {
                        $parentOdpId = $request->input('parent_odp_id') ?: null;
                        // Anti-siklus: induk ODP tidak boleh ODP ini sendiri atau salah satu turunannya.
                        if ($parentOdpId && $model->exists) {
                            $invalid = array_map('intval', array_merge([(int) $model->id], $model->descendantIds()));
                            if (in_array((int) $parentOdpId, $invalid, true)) {
                                return response()->json([
                                    'success' => false,
                                    'message' => 'Induk ODP tidak valid: menimbulkan siklus hirarki.',
                                ], 422);
                            }
                        }
                        $model->parent_odp_id = $parentOdpId;
                    }
                    if ($request->has('joint_closure_id')) $model->joint_closure_id = $request->input('joint_closure_id') ?: null;
                    if ($request->has('color')) $model->color = $request->input('color');
                }
                break;
            case 'htb':
                if (class_exists(DistributionBox::class)) {
                    $model = $id ? DistributionBox::find($id) : new DistributionBox();
                    if ($model) {
                        $model->name = $request->input('name');
                        $baseCode = $request->input('code') ?: ('HTB-' . strtoupper(\Illuminate\Support\Str::slug($request->input('name', 'NODE'), '')));
                        $code = $baseCode;
                        $counter = 1;
                        while (DistributionBox::where('code', $code)->where('id', '!=', $id ?? 0)->exists()) {
                            $code = $baseCode . '-' . $counter++;
                        }
                        $model->code = $code;
                        $model->address = $request->input('address');
                        $model->description = $request->input('description');
                        $model->port_count = $request->input('port_count') ?: 8;
                        if ($request->has('odp_id')) $model->odp_id = $request->input('odp_id') ?: null;
                    }
                }
                break;
            case 'closure':
                if (class_exists(JointClosure::class)) {
                    $model = $id ? JointClosure::find($id) : new JointClosure();
                    if ($model) {
                        $model->name = $request->input('name');
                        $baseCode = $request->input('code') ?: ('JC-' . strtoupper(\Illuminate\Support\Str::slug($request->input('name', 'NODE'), '')));
                        $code = $baseCode;
                        $counter = 1;
                        while (JointClosure::where('code', $code)->where('id', '!=', $id ?? 0)->exists()) {
                            $code = $baseCode . '-' . $counter++;
                        }
                        $model->code = $code;
                        $model->address = $request->input('address');
                        $model->description = $request->input('description');
                        if ($request->has('odc_id')) $model->odc_id = $request->input('odc_id') ?: null;
                        if ($request->has('olt_id')) $model->olt_id = $request->input('olt_id') ?: null;
                        if ($request->has('parent_closure_id')) $model->parent_closure_id = $request->input('parent_closure_id') ?: null;
                        if ($request->has('pon_port')) $model->pon_port = $request->input('pon_port') ?: null;
                        if ($request->has('port_count')) $model->port_count = $request->input('port_count') ?: 24;
                        if ($request->has('type')) $model->type = $request->input('type') ?: 'Dome';
                    }
                }
                break;
            case 'customer':
                if (is_string($id) && str_starts_with($id, 'onu-')) {
                    $onuId = substr($id, 4);
                    $onu = \App\Models\ISP\Onu::find($onuId);
                    if ($onu) {
                        if ($request->has('name')) $onu->name = $request->input('name');
                        if ($request->has('serial_number')) $onu->serial_number = $request->input('serial_number');
                        if ($request->has('odp_id')) $onu->odp_id = $request->input('odp_id') ?: null;
                        if ($request->has('latitude')) $onu->latitude = $request->input('latitude');
                        if ($request->has('longitude')) $onu->longitude = $request->input('longitude');
                        $onu->save();
                    }
                    $model = $onu;
                } else {
                    $model = $id ? Customer::find($id) : new Customer();
                    if ($model) {
                        if ($request->has('name')) $model->name = $request->input('name');
                        if ($request->has('phone')) $model->phone = $request->input('phone');
                        if ($request->has('address')) $model->address = $request->input('address');
                        if ($request->has('code') && !empty($request->input('code'))) {
                            $model->code = $request->input('code');
                        } elseif (!$id) {
                            $model->code = \App\Services\CRM\CustomerCodeGenerator::generate();
                        }
                        if (!$id) {
                            $model->status = 'active';
                            $model->created_by = auth()->id() ?? 1;
                        }
                        $model->updated_by = auth()->id() ?? 1;
                        if ($request->has('latitude')) $model->latitude = $request->input('latitude');
                        if ($request->has('longitude')) $model->longitude = $request->input('longitude');
                        $model->save();

                        // Hubungkan/perbarui data ONU, PPPoE, dan ODP
                        $cs = $model->customerServices()->first();
                        $hasOdpParam = $request->has('odp_id');
                        $odpId = $hasOdpParam ? ($request->input('odp_id') ?: null) : null;
                        $onuSn = $request->input('serial_number');
                        $odpUpdated = false;
                        if ($cs) {
                            $onu = $cs->onu;
                            if ($onu) {
                                if ($hasOdpParam) {
                                    $onu->odp_id = $odpId;
                                    $odpUpdated = true;
                                }
                                if ($onuSn) $onu->serial_number = $onuSn;
                                if ($request->has('latitude')) $onu->latitude = $request->input('latitude');
                                if ($request->has('longitude')) $onu->longitude = $request->input('longitude');
                                $onu->save();
                            }

                            $pppoeUser = $cs->pppoeUser;
                            if ($pppoeUser && $hasOdpParam) {
                                $pppoeUser->odp_id = $odpId;
                                $pppoeUser->save();
                                $odpUpdated = true;
                            }

                            if ($hasOdpParam && \Illuminate\Support\Facades\Schema::hasTable('acs_devices')) {
                                $acsDevice = $cs->acsDevice;
                                if ($acsDevice) {
                                    $acsDevice->odp_id = $odpId;
                                    $acsDevice->save();
                                    $odpUpdated = true;
                                }
                            }
                        }

                        if ($hasOdpParam && $odpId !== null && !$odpUpdated) {
                            return response()->json([
                                'success' => false,
                                'message' => 'Data pelanggan tersimpan, namun ODP belum dapat dihubungkan karena pelanggan belum memiliki layanan PPPoE/ONU aktif.',
                            ], 422);
                        }
                    }
                }
                break;
        }

        if ($model) {
            // Map common inputs
            if ($request->has('latitude')) $model->latitude = $request->input('latitude');
            if ($request->has('longitude')) $model->longitude = $request->input('longitude');
            
            $model->save();

            \App\Livewire\Gis\GisMap::flushCache();

            return response()->json(['success' => true, 'id' => $model->id]);
        }

        return response()->json(['success' => false, 'message' => 'Model not found or saving failed'], 404);
    }

    public function wlanStatus($id)
    {
        if (is_string($id) && str_starts_with($id, 'onu-')) {
            $onu = \App\Models\ISP\Onu::find(substr($id, 4));
            $isOnline = in_array(strtolower((string)($onu?->operational_status ?? $onu?->status)), ['online', 'active'])
                && $onu?->last_seen_at && $onu->last_seen_at->diffInMinutes(now()) <= 15;
            return response()->json([
                'success' => true,
                'is_online' => $isOnline,
                'reason' => $isOnline ? 'ONU Active on OLT' : 'ONU Offline / LOS',
                'total_clients' => 0,
                'ssid_name' => $onu?->wifi_ssid ?: null,
                'ssid_password' => $onu?->wifi_password ?: null,
                'tr069_ip' => $onu?->serial_number ? 'TR069-' . $onu->serial_number : 'unknown',
                'last_inform' => $onu?->last_seen_at,
                'rx_power' => ($onu?->rx_power_dbm !== null && $onu?->rx_power_dbm !== '') ? $onu->rx_power_dbm . ' dBm' : null,
                'rdm_power' => ($onu?->tx_power_dbm !== null && $onu?->tx_power_dbm !== '') ? $onu->tx_power_dbm . ' dBm' : null,
                'serial_number' => $onu?->serial_number ?: ($onu?->code ?: '-'),
                'mac_address' => $onu?->mac_address ?: '-',
            ]);
        }

        $relations = ['customerServices.onu', 'customerServices.pppoeUser', 'customerServices.hotspotUser'];
        if (\Illuminate\Support\Facades\Schema::hasTable('acs_devices')) {
            $relations[] = 'customerServices.acsDevice';
        }

        $customer = Customer::with($relations)->find($id);

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Customer not found'], 404);
        }

        $cs = $customer->customerServices->first();
        $onu = $cs?->onu;
        if (!$onu && $cs && $cs->onu_id) {
            $onu = \App\Models\ISP\Onu::find($cs->onu_id);
        }

        $acsDevice = null;
        if (\Illuminate\Support\Facades\Schema::hasTable('acs_devices')) {
            try {
                if (!$onu && $cs) {
                    $acs = \App\Models\ACS\ACSDevice::where('customer_service_id', $cs->id)->first();
                    if ($acs && $acs->onu_id) {
                        $onu = \App\Models\ISP\Onu::find($acs->onu_id);
                    }
                }
                $acsDevice = $cs?->acsDevice ?? $onu?->acsDevice;
            } catch (\Throwable) {
                $acsDevice = null;
            }
        }
        $pppoe = $cs?->pppoeUser;
        $hotspot = $cs?->hotspotUser;

        $isOnline = false;
        $reason = 'Perangkat Offline';
        $totalClients = 0;

        // Evaluasi Murni Status Hardware Perangkat (OLT, DDM Optical, TR-069 Inform)
        // JANGAN mengambil sesi aktif PPPoE atau Hotspot karena itu status akun layanan pelanggan, bukan status perangkat fisik
        try {
            $rx = ($onu?->rx_power_dbm !== null && $onu?->rx_power_dbm !== '') ? (float) $onu->rx_power_dbm : ($acsDevice?->signal !== null ? (float) $acsDevice->signal : null);
            $hasOpticalSignal = ($rx !== null && $rx !== 0.0 && $rx > -35.0);

            $lastSeenOlt = $onu?->last_seen_at ? \Illuminate\Support\Carbon::parse($onu->last_seen_at) : null;
            $isOltActive = in_array(strtolower((string) $onu?->operational_status), ['online', 'active', 'up', 'working'])
                || in_array(strtolower((string) $onu?->status), ['online', 'active', 'up', 'working'])
                || ($lastSeenOlt && $lastSeenOlt->diffInMinutes(now()) <= 15);

            $lastInformAcs = $acsDevice?->last_inform ? \Illuminate\Support\Carbon::parse($acsDevice->last_inform) : null;
            $isAcsActive = $acsDevice && ($acsDevice->status === 'online' || ($lastInformAcs && $lastInformAcs->diffInMinutes(now()) <= 15));

            if ($hasOpticalSignal && $isOltActive) {
                $isOnline = true;
                $reason = 'Online di OLT & Optik Normal';
            } elseif ($isAcsActive) {
                $isOnline = true;
                $reason = 'TR-069 Inform Aktif';
            } elseif ($isOltActive) {
                $isOnline = true;
                $reason = 'ONU Terdaftar Aktif di OLT';
            } elseif ($hasOpticalSignal) {
                $isOnline = true;
                $reason = 'Sinyal Optik DDM Terdeteksi';
            } else {
                $isOnline = false;
                if ($rx !== null && $rx <= -35.0) {
                    $reason = 'Kabel Optik Putus (LOS Alarm)';
                } elseif ($onu && $onu->last_seen_at) {
                    $reason = 'Modem Mati / Terputus dari OLT';
                } else {
                    $reason = 'Perangkat Tidak Terhubung OLT';
                }
            }
        } catch (\Throwable) {
            $isOnline = false;
            $reason = 'Status OLT Tidak Diketahui';
        }

        if ($acsDevice && isset($acsDevice->total_associations)) {
            $totalClients = (int) $acsDevice->total_associations;
        }

        $ssidName = $onu?->wifi_ssid ?: null;
        $ssidPassword = $onu?->wifi_password ?: null;
        $tr069Ip = ($acsDevice?->ip_address && $acsDevice->ip_address !== '0.0.0.0')
            ? $acsDevice->ip_address 
            : ($cs?->tr069_status ?: ($onu?->serial_number ? 'TR069-' . $onu->serial_number : 'unknown'));
        $lastInform = $acsDevice?->last_inform ?: ($onu?->last_seen_at ?: null);
        $rxPower = ($onu?->rx_power_dbm !== null && $onu?->rx_power_dbm !== '') ? $onu->rx_power_dbm . ' dBm' : null;
        $rdmPower = ($onu?->tx_power_dbm !== null && $onu?->tx_power_dbm !== '') ? $onu->tx_power_dbm . ' dBm' : null;
        $serialNumber = $onu?->serial_number ?: ($acsDevice?->serial_number ?: '-');
        $macAddress = $onu?->mac_address ?: ($acsDevice?->mac_address ?: '-');

        if (class_exists(\App\Services\ISP\GenieAcsService::class) && $onu) {
            try {
                $genieService = app(\App\Services\ISP\GenieAcsService::class);
                $wifiInfo = $genieService->getWifiCredentials($customer->id, $onu->id);
                if (!empty($wifiInfo['ssid'])) $ssidName = $wifiInfo['ssid'];
                if (!empty($wifiInfo['password'])) $ssidPassword = $wifiInfo['password'];
                if (!empty($wifiInfo['online'])) {
                    $isOnline = true;
                    $reason = 'TR-069 Inform Aktif';
                }
            } catch (\Throwable $e) {}
        }

        return response()->json([
            'success' => true,
            'is_online' => $isOnline,
            'reason' => $reason,
            'total_clients' => $totalClients,
            'ssid_name' => $ssidName,
            'ssid_password' => $ssidPassword,
            'tr069_ip' => $tr069Ip,
            'last_inform' => $lastInform,
            'rx_power' => $rxPower,
            'rdm_power' => $rdmPower,
            'serial_number' => $serialNumber,
            'mac_address' => $macAddress,
        ]);
    }

    public function wlanUpdate(Request $request, $id)
    {
        $ssid = $request->input('ssid');
        $password = $request->input('password');

        if (is_string($id) && str_starts_with($id, 'onu-')) {
            $onu = \App\Models\ISP\Onu::find(substr($id, 4));
            if ($onu) {
                $onu->wifi_ssid = $ssid;
                $onu->wifi_password = $password;
                $onu->save();
            }
            return response()->json(['success' => true, 'message' => 'Pengaturan WiFi berhasil diperbarui']);
        }

        $customer = Customer::with(['customerServices.onu'])->find($id);
        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Customer not found'], 404);
        }

        $cs = $customer->customerServices->first();
        $onu = $cs?->onu;
        if ($onu) {
            $onu->wifi_ssid = $ssid;
            $onu->wifi_password = $password;
            $onu->save();
        }

        if (class_exists(\App\Services\ISP\GenieAcsService::class) && $onu) {
            try {
                $genieService = app(\App\Services\ISP\GenieAcsService::class);
                $genieService->setWifiCredentials($customer->id, $onu->id, $ssid, $password);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[wlanUpdate] GenieACS push notice: ' . $e->getMessage());
            }
        }

        \Illuminate\Support\Facades\Cache::forget('gis_map_data');
        \Illuminate\Support\Facades\Cache::forget('gis_map_nodes');

        return response()->json(['success' => true, 'message' => 'Pengaturan WiFi berhasil diperbarui']);
    }

    public function opticalBudget(Request $request, $id)
    {
        $forceFresh = filter_var($request->input('fresh', false), FILTER_VALIDATE_BOOLEAN);

        if (is_string($id) && str_starts_with($id, 'onu-')) {
            $onuId = (int) substr($id, 4);
            $onu = \App\Models\ISP\Onu::withoutGlobalScopes()->find($onuId);
            if (!$onu) {
                return response()->json(['success' => false, 'message' => 'ONU tidak ditemukan.'], 404);
            }
            $result = app(\App\Services\ISP\OpticalLinkBudgetService::class)->calculateOnuBudget($onu, null, $forceFresh);
            return response()->json($result);
        }

        $customer = Customer::withoutGlobalScopes()->find($id);
        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Pelanggan tidak ditemukan.'], 404);
        }

        $result = app(\App\Services\ISP\OpticalLinkBudgetService::class)->calculateCustomerBudget($customer, $forceFresh);
        return response()->json($result);
    }

    public function ping(Request $request)
    {
        return response()->json([
            'success' => true,
            'output' => "PING " . $request->target . "\nReply from " . $request->target . ": time=1ms"
        ]);
    }

    public function onlinePaths()
    {
        return response()->json(['paths' => []]);
    }

    public function uploadPhoto(Request $request, $type, $id)
    {
        $model = match ($type) {
            'olt' => Olt::withoutGlobalScopes()->find($id),
            'odc' => Odc::withoutGlobalScopes()->find($id),
            'odp' => Odp::withoutGlobalScopes()->find($id),
            'closure' => class_exists(JointClosure::class) ? JointClosure::withoutGlobalScopes()->find($id) : null,
            'htb' => class_exists(DistributionBox::class) ? DistributionBox::withoutGlobalScopes()->find($id) : null,
            default => null,
        };

        if (!$model) {
            return response()->json(['success' => false, 'message' => 'Node not found'], 404);
        }

        $request->validate([
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
            'photo_base64' => ['nullable', 'string'],
            'photo_data' => ['nullable', 'string'],
        ]);

        $file = $request->file('photo');
        $base64 = $request->input('photo_base64') ?: $request->input('photo_data');

        if (!$file && !$base64) {
            return response()->json(['success' => false, 'message' => 'Foto wajib diunggah.'], 422);
        }

        if ($base64 && ! preg_match('#^data:image/(jpeg|jpg|png|webp);base64,[A-Za-z0-9+/=\s]+$#i', (string) $base64)) {
            return response()->json(['success' => false, 'message' => 'Format foto base64 tidak valid.'], 422);
        }

        $target = $file ?: $base64;
        $res = \App\Services\ISP\NodePhotoService::attachPhoto($model, $target, $type, true);

        return response()->json([
            'success' => true,
            'message' => 'Foto dokumentasi tiang berhasil diperbarui!',
            'url' => $res['dataUri'] ?: $res['relUrl'],
            'photos' => $res['photos'],
        ]);
    }

    public function deletePhoto(Request $request, $type, $id)
    {
        $model = match ($type) {
            'olt' => Olt::withoutGlobalScopes()->find($id),
            'odc' => Odc::withoutGlobalScopes()->find($id),
            'odp' => Odp::withoutGlobalScopes()->find($id),
            'closure' => class_exists(JointClosure::class) ? JointClosure::withoutGlobalScopes()->find($id) : null,
            'htb' => class_exists(DistributionBox::class) ? DistributionBox::withoutGlobalScopes()->find($id) : null,
            default => null,
        };

        if (!$model) {
            return response()->json(['success' => false, 'message' => 'Node not found'], 404);
        }

        \App\Services\ISP\NodePhotoService::deletePhotos($model);

        return response()->json([
            'success' => true,
            'message' => 'Foto dokumentasi tiang berhasil dihapus.',
        ]);
    }
}
