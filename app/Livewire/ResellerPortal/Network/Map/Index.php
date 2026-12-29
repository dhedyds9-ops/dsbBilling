<?php

namespace App\Livewire\ResellerPortal\Network\Map;

use App\Livewire\AdminComponent;
use App\Models\ISP\Odc;
use App\Models\ISP\Odp;
use App\Livewire\Gis\GisMap;
use App\Services\ISP\GisMapDataProvider;
use App\Services\ISP\NodePhotoService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\WithFileUploads;

class Index extends AdminComponent
{
    use WithFileUploads;

    // Modal state for Add / Edit node
    public bool $showModal = false;
    public string $modalMode = 'create'; // 'create' | 'edit'
    public string $nodeType = 'odp';    // 'odp' | 'odc'
    public ?int $nodeId = null;

    // Form fields
    public string $nodeName = '';
    public string $nodeCode = '';
    public ?int $parentId = null; // odc_id for odp, or olt_id for odc
    public int $portCount = 8;
    public string $latitude = '';
    public string $longitude = '';
    public string $address = '';
    public string $status = 'active';
    public $photo = null;
    public array $existingPhotos = [];
    public ?string $feedbackMessage = null;

    protected $listeners = [
        'open-create-modal' => 'openCreateModal',
        'open-edit-modal' => 'openEditModal',
        'update-coordinates' => 'updateCoordinates',
    ];

    public function mount()
    {
        parent::mount();
        
        $this->breadcrumbs = [
            ['label' => 'Reseller Portal', 'url' => route('reseller-portal.dashboard')],
            ['label' => 'Network & GIS', 'url' => '#'],
            ['label' => 'Peta Satelit', 'url' => '#'],
        ];
    }

    /**
     * Query node (ODC/ODP) dalam batas visibilitas reseller — SSOT via GisMapDataProvider.
     * Mencegah IDOR: reseller tidak dapat membaca/mengubah node milik tenant lain.
     */
    protected function scopedNodeQuery(string $type)
    {
        $provider = app(GisMapDataProvider::class);

        return $type === 'odc' ? $provider->odcsQuery() : $provider->odpsQuery();
    }

    public function openCreateModal(string $type = 'odp', ?float $lat = null, ?float $lng = null): void
    {
        $this->resetValidation();
        $this->resetErrorBag();

        $this->modalMode = 'create';
        $this->nodeType = in_array($type, ['odp', 'odc']) ? $type : 'odp';
        $this->nodeId = null;
        $this->nodeName = '';
        $this->parentId = null;
        $this->latitude = $lat ? (string)$lat : '';
        $this->longitude = $lng ? (string)$lng : '';
        $this->address = '';
        $this->status = 'active';
        $this->photo = null;
        $this->existingPhotos = [];
        $this->feedbackMessage = null;

        if ($this->nodeType === 'odc') {
            $this->nodeCode = $this->generateNodeCode('ODC', 'odcs');
            $this->portCount = 48;
        } else {
            $this->nodeCode = $this->generateNodeCode('ODP', 'odps');
            $this->portCount = 8;
        }

        $this->showModal = true;
    }

    /**
     * R4: kode unik berbasis prefix. Tidak lagi memakai count()+1 yang rawan bentrok
     * setelah penghapusan (kode lama bisa terpakai ulang). Loop inkremen hingga kosong.
     */
    protected function generateNodeCode(string $prefix, string $table): string
    {
        $n = DB::table($table)->where('code', 'like', $prefix . '-%')->count() + 1;

        do {
            $code = $prefix . '-' . sprintf('%03d', $n);
            $n++;
        } while (DB::table($table)->where('code', $code)->exists());

        return $code;
    }

    public function openEditModal(string $type, int $id): void
    {
        $this->resetValidation();
        $this->resetErrorBag();

        $this->modalMode = 'edit';
        $this->nodeType = in_array($type, ['odp', 'odc']) ? $type : 'odp';
        $this->nodeId = $id;
        $this->photo = null;
        $this->feedbackMessage = null;

        if ($this->nodeType === 'odc') {
            $odc = $this->scopedNodeQuery('odc')->find($id);
            if (!$odc) {
                $this->dispatch('node-saved', ['message' => 'ODC tidak ditemukan!', 'type' => 'error']);
                return;
            }
            $this->nodeName = (string)$odc->name;
            $this->nodeCode = (string)$odc->code;
            $this->parentId = $odc->olt_id;
            $this->portCount = (int)($odc->port_count ?: 48);
            $this->latitude = (string)$odc->latitude;
            $this->longitude = (string)$odc->longitude;
            $this->address = (string)($odc->address ?? '');
            $this->status = $odc->status ?? 'active';
            $this->existingPhotos = (array)($odc->photos ?? []);
        } else {
            $odp = $this->scopedNodeQuery('odp')->find($id);
            if (!$odp) {
                $this->dispatch('node-saved', ['message' => 'ODP tidak ditemukan!', 'type' => 'error']);
                return;
            }
            $this->nodeName = (string)$odp->name;
            $this->nodeCode = (string)$odp->code;
            $this->parentId = $odp->odc_id;
            $this->portCount = (int)($odp->port_count ?: 8);
            $this->latitude = (string)$odp->latitude;
            $this->longitude = (string)$odp->longitude;
            $this->address = (string)($odp->address ?: ($odp->description ?? ''));
            $this->status = $odp->status ?? 'active';
            $this->existingPhotos = (array)($odp->photos ?? []);
        }

        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->resetValidation();
        $this->resetErrorBag();
        $this->showModal = false;
        $this->photo = null;
        $this->dispatch('reseller-map-resize');
    }

    public function deleteExistingPhoto(int $index): void
    {
        if (!$this->nodeId) return;

        $model = $this->scopedNodeQuery($this->nodeType)->find($this->nodeId);

        if ($model && !empty($model->photos)) {
            $photos = $model->photos;
            if (isset($photos[$index])) {
                unset($photos[$index]);
                $model->photos = array_values($photos);
                $model->save();
                $this->existingPhotos = $model->photos ?? [];
            }
        }
    }

    public function save(): void
    {
        $table = $this->nodeType === 'odc' ? 'odcs' : 'odps';

        $this->validate([
            'nodeName' => 'required|string|max:255',
            'nodeCode' => 'required|string|max:100|unique:' . $table . ',code,' . ($this->nodeId ?: 'NULL') . ',id',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'portCount' => 'required|integer|min:1|max:512',
            'parentId' => 'nullable|integer',
            'address' => 'nullable|string|max:500',
            'status' => 'required|in:active,inactive',
            'photo' => 'nullable|image|max:10240',
        ]);

        // R2: induk harus ada DAN berada dalam wilayah reseller (cegah lintas-tenant & error FK 500).
        if ($this->parentId) {
            $provider = app(GisMapDataProvider::class);
            $parentExists = $this->nodeType === 'odc'
                ? $provider->oltsQuery()->whereKey($this->parentId)->exists()
                : $provider->odcsQuery()->whereKey($this->parentId)->exists();
            if (! $parentExists) {
                $this->addError('parentId', 'Induk yang dipilih tidak valid atau berada di luar wilayah Anda.');
                return;
            }
        }

        $user = auth()->user();
        $effectiveResellerId = $user ? $user->getEffectiveResellerId() : null;
        $branchId = $user?->branch_id;

        $targetModel = null;

        if ($this->nodeType === 'odc') {
            if ($this->modalMode === 'edit' && $this->nodeId) {
                $odc = $this->scopedNodeQuery('odc')->findOrFail($this->nodeId);
                $payload = [
                    'name' => $this->nodeName,
                    'code' => $this->nodeCode,
                    'olt_id' => $this->parentId,
                    'port_count' => $this->portCount,
                    'latitude' => (string)$this->latitude,
                    'longitude' => (string)$this->longitude,
                    'address' => $this->address,
                    'status' => $this->status,
                    'updated_by' => $user?->id,
                ];
                // R3: bila induk OLT diganti, selaraskan cabang ODC dengan cabang OLT baru.
                if ($this->parentId) {
                    $newBranch = app(GisMapDataProvider::class)->oltsQuery()->whereKey($this->parentId)->value('branch_id');
                    if ($newBranch !== null && (int) $odc->branch_id !== (int) $newBranch) {
                        $payload['branch_id'] = $newBranch;
                    }
                }
                $odc->update($payload);
                $targetModel = $odc;
            } else {
                $odc = Odc::create([
                    'name' => $this->nodeName,
                    'code' => $this->nodeCode,
                    'olt_id' => $this->parentId,
                    'port_count' => $this->portCount,
                    'latitude' => (string)$this->latitude,
                    'longitude' => (string)$this->longitude,
                    'address' => $this->address,
                    'status' => $this->status,
                    'branch_id' => $branchId,
                    'reseller_id' => $effectiveResellerId,
                    'created_by' => $user?->id,
                ]);
                $targetModel = $odc;
            }
        } else {
            if ($this->modalMode === 'edit' && $this->nodeId) {
                $odp = $this->scopedNodeQuery('odp')->findOrFail($this->nodeId);
                $payload = [
                    'name' => $this->nodeName,
                    'code' => $this->nodeCode,
                    'odc_id' => $this->parentId,
                    'port_count' => $this->portCount,
                    'latitude' => (string)$this->latitude,
                    'longitude' => (string)$this->longitude,
                    'address' => $this->address,
                    'status' => $this->status,
                    'updated_by' => $user?->id,
                ];
                // R3: bila induk ODC diganti, selaraskan cabang ODP dengan cabang ODC baru.
                if ($this->parentId) {
                    $newBranch = app(GisMapDataProvider::class)->odcsQuery()->whereKey($this->parentId)->value('branch_id');
                    if ($newBranch !== null && (int) $odp->branch_id !== (int) $newBranch) {
                        $payload['branch_id'] = $newBranch;
                    }
                }
                $odp->update($payload);
                $targetModel = $odp;
            } else {
                $odp = Odp::create([
                    'name' => $this->nodeName,
                    'code' => $this->nodeCode,
                    'odc_id' => $this->parentId,
                    'port_count' => $this->portCount,
                    'latitude' => (string)$this->latitude,
                    'longitude' => (string)$this->longitude,
                    'address' => $this->address,
                    'status' => $this->status,
                    'branch_id' => $branchId,
                    'reseller_id' => $effectiveResellerId,
                    'created_by' => $user?->id,
                ]);
                $targetModel = $odp;
            }
        }

        if ($this->photo && $targetModel) {
            NodePhotoService::attachPhoto($targetModel, $this->photo, $this->nodeType, true);
        }

        GisMap::flushCache();
        Cache::forget('gis_map_data');
        Cache::forget('gis_map_nodes');

        $actionWord = $this->modalMode === 'edit' ? 'diperbarui' : 'didaftarkan';
        $msg = 'Titik ' . strtoupper($this->nodeType) . " berhasil {$actionWord}!";

        $focus = $targetModel ? [
            'type' => $this->nodeType,
            'id' => $targetModel->id,
            'lat' => (float) $targetModel->latitude,
            'lng' => (float) $targetModel->longitude,
        ] : null;

        $this->closeModal();
        $mapData = $this->buildMapData();
        $this->dispatch('reseller-map-updated', mapData: $mapData, message: $msg, focus: $focus);
    }

    public function updateCoordinates(string $type, int $id, float $lat, float $lng): void
    {
        $latStr = (string)$lat;
        $lngStr = (string)$lng;

        if ($type === 'customer') {
            $customer = app(GisMapDataProvider::class)->customersQuery()->find($id);
            if ($customer) {
                $customer->latitude = $latStr;
                $customer->longitude = $lngStr;
                $customer->save();
            }
        } elseif ($type === 'odp') {
            $odp = $this->scopedNodeQuery('odp')->find($id);
            if ($odp) {
                $odp->latitude = $latStr;
                $odp->longitude = $lngStr;
                $odp->save();
            }
        } elseif ($type === 'odc') {
            $odc = $this->scopedNodeQuery('odc')->find($id);
            if ($odc) {
                $odc->latitude = $latStr;
                $odc->longitude = $lngStr;
                $odc->save();
            }
        }

        GisMap::flushCache();
        Cache::forget('gis_map_data');
        Cache::forget('gis_map_nodes');

        $msg = 'Titik koordinat berhasil diperbarui!';
        $mapData = $this->buildMapData();
        $this->dispatch('reseller-map-updated', mapData: $mapData, message: $msg);
    }

    protected function buildMapData(): array
    {
        // SSOT: seluruh query, tenant scoping (territory reseller), status online, dan
        // normalisasi foto berasal dari GisMapDataProvider — sama dengan NOC & Teknisi.
        $provider = app(GisMapDataProvider::class);

        // Marker pelanggan ter-scope reseller. ONU standalone (tanpa pelanggan) tidak
        // ditampilkan di portal reseller (perilaku lama dipertahankan).
        $customers = $provider->customerMarkers()
            ->reject(fn ($c) => $c['is_standalone_onu'])
            ->map(fn ($c) => [
                'id' => $c['id'],
                'code' => $c['code'],
                'name' => $c['name'],
                'phone' => $c['phone'],
                'latitude' => $c['latitude'],
                'longitude' => $c['longitude'],
                'is_online' => $c['is_online'],
                'odp_id' => $c['odp_id'],
                'ssid_name' => $c['ssid_name'],
                'service_type' => $c['service_type'],
            ])
            ->values()
            ->toArray();

        $olts = $provider->oltsQuery()->where('status', '!=', 'inactive')->get()
            ->map(fn ($o) => $provider->formatOltArray($o))->values()->toArray();

        $odcs = $provider->odcsQuery()->with(['olt:id,name,latitude,longitude'])->get()
            ->map(fn ($o) => $provider->formatOdcArray($o))->values()->toArray();

        $closures = $provider->closuresQuery()->with(['odc:id,name,latitude,longitude'])->get()
            ->map(fn ($c) => $provider->formatClosureArray($c))->values()->toArray();

        $odps = $provider->odpsQuery()->with(['olt:id,name', 'odc:id,name,latitude,longitude'])->get()
            ->map(fn ($o) => $provider->formatOdpArray($o))->values()->toArray();

        return compact('olts', 'odcs', 'closures', 'odps', 'customers');
    }

    public function render()
    {
        $mapData = $this->buildMapData();

        // SSOT: opsi form memakai query provider yang sama (ter-scope reseller).
        $provider = app(GisMapDataProvider::class);
        $oltOptions = $provider->oltsQuery()->where('status', '!=', 'inactive')->orderBy('name')->get(['id', 'name', 'code']);
        $odcOptions = $provider->odcsQuery()->orderBy('name')->get(['id', 'name', 'code']);

        return view('livewire.reseller-portal.network.map.index', [
            'showModal' => $this->showModal,
            'modalMode' => $this->modalMode,
            'nodeType' => $this->nodeType,
            'nodeId' => $this->nodeId,
            'nodeName' => $this->nodeName,
            'nodeCode' => $this->nodeCode,
            'parentId' => $this->parentId,
            'portCount' => $this->portCount,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'address' => $this->address,
            'status' => $this->status,
            'photo' => $this->photo,
            'existingPhotos' => $this->existingPhotos,
            'customers' => $mapData['customers'],
            'odps' => $mapData['odps'],
            'closures' => $mapData['closures'],
            'odcs' => $mapData['odcs'],
            'olts' => $mapData['olts'],
            'oltOptions' => $oltOptions,
            'odcOptions' => $odcOptions,
        ]);
    }
}
