<?php

namespace App\Livewire\Isp\Technician\Odp;

use App\Models\ISP\Odp;
use App\Models\ISP\Odc;
use App\Models\ISP\JointClosure;
use App\Services\ISP\GisMapDataProvider;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\Attributes\Layout;

#[Layout('layouts.technician-app')]
class Nearest extends Component
{
    use WithFileUploads;

    public ?float $latitude = null;
    public ?float $longitude = null;
    public int $radius = 5; // Default 5 km
    public string $search = '';
    public string $statusFilter = 'all'; // all, available, full
    public array $odps = [];
    public array $allNodes = [
        'olts' => [],
        'odcs' => [],
        'closures' => [],
    ];
    public ?int $selectedOdpId = null;

    // Create New Node Modal
    public bool $showCreateModal = false;
    public string $newNodeType = 'odp'; // odp, closure
    public string $newNodeCode = '';
    public string $newNodeName = '';
    public ?float $newNodeLat = null;
    public ?float $newNodeLng = null;
    public string $newNodeAddress = '';
    public int $newNodePortCount = 8;
    public string $newNodeClosureType = 'Dome';
    // T3: induk opsional — olt_id untuk ODC, odc_id untuk ODP/Closure. Kosong = titik survei.
    public ?int $newNodeParentId = null;
    public $newNodePhoto = null;
    public ?string $createSuccessMessage = null;

    // T4: Edit Node Modal (ODP / ODC / Closure)
    public bool $showEditModal = false;
    public string $editType = 'odp';
    public ?int $editId = null;
    public string $editCode = '';
    public string $editName = '';
    public string $editAddress = '';
    public int $editPortCount = 8;
    public ?int $editParentId = null;
    public string $editClosureType = 'Dome';
    public string $editStatus = 'active';
    public ?string $editSuccessMessage = null;

    // Upload Additional Photo Modal (untuk titik yang sudah ada)
    public bool $showUploadPhotoModal = false;
    public string $uploadTargetType = 'odp';
    public ?int $uploadTargetId = null;
    public string $uploadTargetName = '';
    public $additionalPhoto = null;
    public $croppedPhotoData = null;
    public $existingTargetPhoto = null;

    public function mount()
    {
        $this->loadNearestOdps();
        $this->loadAllTopology();
    }

    public function loadAllTopology()
    {
        $user = auth()->user();

        // SSOT: query dasar (scope tenant) + formatter berasal dari GisMapDataProvider.
        $provider = app(GisMapDataProvider::class);

        // Isolasi cabang teknisi dipertahankan eksplisit (role teknisi bukan Manager,
        // sehingga global branch scope tidak otomatis berlaku untuk portal ini).
        $applyBranchScope = function ($query) use ($user) {
            if ($user && $user->branch_id && !$user->isSuperAdmin()) {
                $query->where(function ($q) use ($user) {
                    $q->where('branch_id', $user->branch_id)
                        ->orWhereNull('branch_id')
                        ->orWhere('branch_id', 1);
                });
            }
            return $query;
        };

        $olts = $applyBranchScope($provider->oltsQuery())
            ->where('status', '!=', 'inactive')
            ->get()
            ->map(fn($o) => $provider->formatOltArray($o))
            ->toArray();

        $odcs = $applyBranchScope($provider->odcsQuery()->with(['olt:id,name,latitude,longitude']))
            ->get()
            ->map(function ($o) use ($provider) {
                $row = $provider->formatOdcArray($o);
                $row['olt_distance'] = ($o->olt && $o->olt->latitude && $o->olt->longitude && $o->latitude && $o->longitude)
                    ? round($this->calculateHaversine((float)$o->latitude, (float)$o->longitude, (float)$o->olt->latitude, (float)$o->olt->longitude), 2)
                    : null;
                return $row;
            })
            ->toArray();

        $closures = $applyBranchScope($provider->closuresQuery()->with(['odc:id,name,latitude,longitude']))
            ->get()
            ->map(function ($c) use ($provider) {
                $row = $provider->formatClosureArray($c);
                $row['odc_distance'] = ($c->odc && $c->odc->latitude && $c->odc->longitude && $c->latitude && $c->longitude)
                    ? round($this->calculateHaversine((float)$c->latitude, (float)$c->longitude, (float)$c->odc->latitude, (float)$c->odc->longitude), 2)
                    : null;
                return $row;
            })
            ->toArray();

        $this->allNodes = [
            'olts' => $olts,
            'odcs' => $odcs,
            'closures' => $closures,
        ];
    }

    public function openCreateModal($lat = null, $lng = null)
    {
        $this->newNodeLat = $lat ? (float)$lat : ($this->latitude ?? -6.2088);
        $this->newNodeLng = $lng ? (float)$lng : ($this->longitude ?? 106.8456);
        $prefix = match ($this->newNodeType) {
            'closure' => 'JC-',
            'odc' => 'ODC-',
            default => 'ODP-',
        };
        $label = match ($this->newNodeType) {
            'closure' => 'Closure ',
            'odc' => 'ODC ',
            default => 'ODP ',
        };
        $suffix = strtoupper(substr(uniqid(), -5));
        $this->newNodeCode = $prefix . $suffix;
        $this->newNodeName = $label . $suffix;
        $this->newNodeAddress = '';
        $this->newNodeParentId = null;
        $this->newNodePhoto = null;
        $this->createSuccessMessage = null;
        $this->showCreateModal = true;
    }

    public function closeCreateModal()
    {
        $this->showCreateModal = false;
        $this->newNodePhoto = null;
    }

    public function updatedNewNodeType()
    {
        $prefix = match ($this->newNodeType) {
            'closure' => 'JC-',
            'odc' => 'ODC-',
            default => 'ODP-',
        };
        $label = match ($this->newNodeType) {
            'closure' => 'Closure ',
            'odc' => 'ODC ',
            default => 'ODP ',
        };
        $suffix = strtoupper(substr(uniqid(), -5));
        $this->newNodeCode = $prefix . $suffix;
        $this->newNodeName = $label . $suffix;
        $this->newNodePortCount = match ($this->newNodeType) {
            'closure' => 24,
            'odc' => 48,
            default => 8,
        };
        // T3: daftar pilihan induk bergantung jenis node, reset agar tidak salah rujuk.
        $this->newNodeParentId = null;
    }

    public function saveNewNode()
    {
        // T1: kode harus unik per tabel node — cegah QueryException (500) dari UNIQUE constraint.
        $codeTable = match ($this->newNodeType) {
            'odc' => 'odcs',
            'closure' => 'joint_closures',
            default => 'odps',
        };

        $this->validate([
            'newNodeType' => 'required|in:odp,odc,closure',
            'newNodeCode' => ['required', 'string', 'max:100', Rule::unique($codeTable, 'code')],
            'newNodeName' => 'required|string|max:255',
            'newNodeLat' => 'required|numeric',
            'newNodeLng' => 'required|numeric',
            'newNodeAddress' => 'nullable|string|max:500',
            'newNodePortCount' => 'required|integer|min:1|max:512',
            'newNodeParentId' => 'nullable|integer',
            'newNodePhoto' => 'nullable|image|max:10240',
        ]);

        // T3: induk (bila dipilih) harus ada DAN berada dalam wilayah teknisi — cegah lintas-tenant.
        // Catatan: role teknisi bukan Manager, sehingga global scope `branch_isolation` tidak
        // aktif — penyaringan cabang dilakukan eksplisit via withinBranchOption() (selaras dropdown).
        $provider = app(GisMapDataProvider::class);
        if ($this->newNodeParentId) {
            $parentExists = $this->newNodeType === 'odc'
                ? $provider->oltsQuery()->withinBranchOption()->whereKey($this->newNodeParentId)->exists()
                : $provider->odcsQuery()->withinBranchOption()->whereKey($this->newNodeParentId)->exists();
            if (! $parentExists) {
                $this->addError('newNodeParentId', 'Induk yang dipilih tidak valid atau di luar wilayah Anda.');
                return;
            }
        }

        $user = auth()->user();
        $photos = [];

        if ($this->newNodePhoto) {
            $folder = match ($this->newNodeType) {
                'closure' => 'closures',
                'odc' => 'odc',
                default => 'odp',
            };
            $dataUri = \App\Services\ISP\NodePhotoService::createDataUri($this->newNodePhoto);
            $relUrl = \App\Services\ISP\NodePhotoService::mirrorPhysicalFile($this->newNodePhoto, $folder);
            if ($dataUri) $photos[] = $dataUri;
            if ($relUrl) $photos[] = $relUrl;
        }

        $createdNode = null;

        // T3: bila induk dipilih, cabang node mengikuti cabang induk (konsisten dengan R3).
        $branchId = $user?->branch_id;
        if ($this->newNodeParentId) {
            $parentBranch = $this->newNodeType === 'odc'
                ? $provider->oltsQuery()->withinBranchOption()->whereKey($this->newNodeParentId)->value('branch_id')
                : $provider->odcsQuery()->withinBranchOption()->whereKey($this->newNodeParentId)->value('branch_id');
            if ($parentBranch !== null) {
                $branchId = $parentBranch;
            }
        }

        if ($this->newNodeType === 'odp') {
            $createdNode = Odp::create([
                'code' => $this->newNodeCode,
                'name' => $this->newNodeName,
                'odc_id' => $this->newNodeParentId,
                'latitude' => (string)$this->newNodeLat,
                'longitude' => (string)$this->newNodeLng,
                'address' => $this->newNodeAddress,
                'port_count' => $this->newNodePortCount,
                'branch_id' => $branchId,
                'photos' => $photos,
                'created_by' => $user?->id,
            ]);
        } elseif ($this->newNodeType === 'odc') {
            $createdNode = Odc::create([
                'code' => $this->newNodeCode,
                'name' => $this->newNodeName,
                'olt_id' => $this->newNodeParentId,
                'latitude' => (string)$this->newNodeLat,
                'longitude' => (string)$this->newNodeLng,
                'address' => $this->newNodeAddress,
                'port_count' => $this->newNodePortCount,
                'branch_id' => $branchId,
                'photos' => $photos,
                'created_by' => $user?->id,
            ]);
        } else {
            $createdNode = JointClosure::create([
                'code' => $this->newNodeCode,
                'name' => $this->newNodeName,
                'type' => $this->newNodeClosureType,
                'odc_id' => $this->newNodeParentId,
                'latitude' => (string)$this->newNodeLat,
                'longitude' => (string)$this->newNodeLng,
                'address' => $this->newNodeAddress,
                'port_count' => $this->newNodePortCount,
                'branch_id' => $branchId,
                'photos' => $photos,
                'created_by' => $user?->id,
            ]);
        }

        \App\Livewire\Gis\GisMap::flushCache();

        $this->createSuccessMessage = "Titik " . strtoupper($this->newNodeType) . " {$this->newNodeName} berhasil disimpan!";
        $this->loadNearestOdps();
        $this->loadAllTopology();
        $this->dispatch('topology-updated', allNodes: $this->allNodes);

        if ($createdNode) {
            if ($this->newNodeType === 'odp') {
                $this->selectedOdpId = $createdNode->id;
                $this->dispatch('focus-odp', [
                    'lat' => (float) $createdNode->latitude,
                    'lng' => (float) $createdNode->longitude,
                    'id' => $createdNode->id,
                    'code' => $createdNode->code,
                ]);
            } else {
                $this->dispatch('focus-node', [
                    'type' => $this->newNodeType,
                    'lat' => (float) $createdNode->latitude,
                    'lng' => (float) $createdNode->longitude,
                    'id' => $createdNode->id,
                    'code' => $createdNode->code,
                ]);
            }
        }

        $this->showCreateModal = false;
        $this->newNodePhoto = null;
    }

    /**
     * T4: buka modal edit node (ODP/ODC/Closure) — dibatasi wilayah teknisi (withinBranchOption).
     */
    public function openEditModal(string $type, int $id): void
    {
        $type = in_array($type, ['odp', 'odc', 'closure'], true) ? $type : 'odp';

        $provider = app(GisMapDataProvider::class);
        $model = match ($type) {
            'odc' => $provider->odcsQuery()->withinBranchOption()->find($id),
            'closure' => $provider->closuresQuery()->withinBranchOption()->find($id),
            default => $provider->odpsQuery()->withinBranchOption()->find($id),
        };

        if (! $model) {
            $this->createSuccessMessage = 'Titik tidak ditemukan atau berada di luar wilayah Anda.';
            return;
        }

        $this->resetValidation();
        $this->editType = $type;
        $this->editId = $model->id;
        $this->editCode = (string) $model->code;
        $this->editName = (string) $model->name;
        $this->editAddress = (string) ($model->address ?: ($model->description ?? ''));
        $this->editPortCount = (int) ($model->port_count ?: ($type === 'closure' ? 24 : 8));
        $this->editStatus = $model->status ?: 'active';
        $this->editClosureType = $model->type ?: 'Dome';
        $this->editParentId = $type === 'odc' ? $model->olt_id : $model->odc_id;
        $this->editSuccessMessage = null;
        $this->showEditModal = true;
    }

    public function closeEditModal(): void
    {
        $this->resetValidation();
        $this->showEditModal = false;
    }

    /**
     * T4: simpan perubahan node. Validasi kode unik per tabel, induk ter-scope,
     * dan sinkronisasi cabang bila induk berubah (konsisten R3/T3).
     */
    public function saveEdit(): void
    {
        if (! $this->editId) {
            return;
        }

        $table = match ($this->editType) {
            'odc' => 'odcs',
            'closure' => 'joint_closures',
            default => 'odps',
        };

        $this->validate([
            'editCode' => ['required', 'string', 'max:100', Rule::unique($table, 'code')->ignore($this->editId)],
            'editName' => 'required|string|max:255',
            'editAddress' => 'nullable|string|max:500',
            'editPortCount' => 'required|integer|min:1|max:512',
            'editStatus' => 'required|in:active,inactive',
            'editParentId' => 'nullable|integer',
        ]);

        $provider = app(GisMapDataProvider::class);

        $model = match ($this->editType) {
            'odc' => $provider->odcsQuery()->withinBranchOption()->find($this->editId),
            'closure' => $provider->closuresQuery()->withinBranchOption()->find($this->editId),
            default => $provider->odpsQuery()->withinBranchOption()->find($this->editId),
        };

        if (! $model) {
            $this->addError('editCode', 'Titik tidak ditemukan atau di luar wilayah Anda.');
            return;
        }

        if ($this->editParentId) {
            $parentExists = $this->editType === 'odc'
                ? $provider->oltsQuery()->withinBranchOption()->whereKey($this->editParentId)->exists()
                : $provider->odcsQuery()->withinBranchOption()->whereKey($this->editParentId)->exists();
            if (! $parentExists) {
                $this->addError('editParentId', 'Induk yang dipilih tidak valid atau di luar wilayah Anda.');
                return;
            }
        }

        $payload = [
            'code' => $this->editCode,
            'name' => $this->editName,
            'address' => $this->editAddress,
            'port_count' => $this->editPortCount,
            'status' => $this->editStatus,
            'updated_by' => auth()->id(),
        ];

        if ($this->editType === 'odc') {
            $payload['olt_id'] = $this->editParentId;
        } elseif ($this->editType === 'closure') {
            $payload['odc_id'] = $this->editParentId;
            $payload['type'] = $this->editClosureType;
        } else {
            $payload['odc_id'] = $this->editParentId;
        }

        if ($this->editParentId) {
            $parentBranch = $this->editType === 'odc'
                ? $provider->oltsQuery()->withinBranchOption()->whereKey($this->editParentId)->value('branch_id')
                : $provider->odcsQuery()->withinBranchOption()->whereKey($this->editParentId)->value('branch_id');
            if ($parentBranch !== null && (int) $model->branch_id !== (int) $parentBranch) {
                $payload['branch_id'] = $parentBranch;
            }
        }

        $model->update($payload);

        \App\Livewire\Gis\GisMap::flushCache();

        $this->loadNearestOdps();
        $this->loadAllTopology();
        $this->dispatch('topology-updated', allNodes: $this->allNodes);
        $this->dispatch('focus-node', [
            'type' => $this->editType,
            'lat' => (float) $model->latitude,
            'lng' => (float) $model->longitude,
            'id' => $model->id,
            'code' => $model->code,
        ]);

        $this->editSuccessMessage = "Titik " . strtoupper($this->editType) . " {$model->name} berhasil diperbarui!";
        $this->showEditModal = false;
    }

    /**
     * Query node ter-scope wilayah teknisi untuk modal foto (anti-IDOR).
     * SSOT via GisMapDataProvider + withinBranchOption (role teknisi bukan Manager).
     */
    protected function scopedNodeQuery(string $type)
    {
        $provider = app(GisMapDataProvider::class);

        $query = match ($type) {
            'olt' => $provider->oltsQuery(),
            'odc' => $provider->odcsQuery(),
            'closure' => $provider->closuresQuery(),
            default => $provider->odpsQuery(),
        };

        return $query->withinBranchOption();
    }

    public function openUploadPhotoModal(string $type, int $id, string $name)
    {
        $this->uploadTargetType = $type;
        $this->uploadTargetId = $id;
        $this->uploadTargetName = $name;
        $this->additionalPhoto = null;
        $this->croppedPhotoData = null;

        $node = $this->scopedNodeQuery($type)->find($id);
        $this->existingTargetPhoto = ($node && is_array($node->photos) && count($node->photos) > 0) ? $node->photos[0] : null;
        $this->showUploadPhotoModal = true;
    }

    public function closeUploadPhotoModal()
    {
        $this->showUploadPhotoModal = false;
        $this->additionalPhoto = null;
        $this->croppedPhotoData = null;
        $this->existingTargetPhoto = null;
    }

    public function saveAdditionalPhoto()
    {
        if (!$this->croppedPhotoData) {
            $this->validate([
                'additionalPhoto' => 'required|image|max:12288',
            ]);
        }

        $node = $this->scopedNodeQuery($this->uploadTargetType)->find($this->uploadTargetId);

        if ($node) {
            $target = $this->croppedPhotoData ?: $this->additionalPhoto;
            \App\Services\ISP\NodePhotoService::attachPhoto($node, $target, $this->uploadTargetType, true);
        }

        \App\Livewire\Gis\GisMap::flushCache();

        $this->createSuccessMessage = "Foto tiang untuk {$this->uploadTargetName} berhasil disimpan!";
        $this->showUploadPhotoModal = false;
        $this->additionalPhoto = null;
        $this->croppedPhotoData = null;
        $this->existingTargetPhoto = null;
        $this->loadNearestOdps();
        $this->loadAllTopology();
        $this->js('window.location.reload()');
    }

    public function deleteCurrentPhoto()
    {
        $node = $this->scopedNodeQuery($this->uploadTargetType)->find($this->uploadTargetId);

        if ($node) {
            \App\Services\ISP\NodePhotoService::deletePhotos($node);
        }

        \App\Livewire\Gis\GisMap::flushCache();

        $this->createSuccessMessage = "Foto dokumentasi tiang untuk {$this->uploadTargetName} berhasil dihapus!";
        $this->showUploadPhotoModal = false;
        $this->additionalPhoto = null;
        $this->croppedPhotoData = null;
        $this->existingTargetPhoto = null;
        $this->loadNearestOdps();
        $this->loadAllTopology();
        $this->js('window.location.reload()');
    }

    public function updatedSearch()
    {
        $this->loadNearestOdps();
    }

    public function updatedRadius()
    {
        $this->loadNearestOdps();
    }

    public function updatedStatusFilter()
    {
        $this->loadNearestOdps();
    }

    public function setLocation($lat, $lng)
    {
        $this->latitude = (float) $lat;
        $this->longitude = (float) $lng;
        $this->loadNearestOdps();
    }

    public function selectOdp(int $id)
    {
        $this->selectedOdpId = $id;
        $target = collect($this->odps)->firstWhere('id', $id);
        if ($target && !empty($target['latitude']) && !empty($target['longitude'])) {
            $this->dispatch('focus-odp', [
                'lat' => (float) $target['latitude'],
                'lng' => (float) $target['longitude'],
                'id' => $id,
                'code' => $target['code'],
            ]);
        }
    }

    public function loadNearestOdps()
    {
        $user = auth()->user();

        // SSOT: query dasar (scope tenant) + formatter ODP dari GisMapDataProvider.
        $provider = app(GisMapDataProvider::class);

        $query = $provider->odpsQuery()
            ->with(['olt:id,name', 'odc:id,name,latitude,longitude', 'branch:id,name'])
            ->when($user && $user->branch_id && !$user->isSuperAdmin(), function ($q) use ($user) {
                $q->where(function ($b) use ($user) {
                    $b->where('branch_id', $user->branch_id)
                      ->orWhereNull('branch_id')
                      ->orWhere('branch_id', 1);
                });
            })
            ->where('status', '!=', 'inactive');

        // Pencarian Teks ODP (Kode, Nama, atau Alamat)
        if (!empty(trim($this->search))) {
            $keyword = trim($this->search);
            $query->where(function ($sub) use ($keyword) {
                $sub->where('code', 'like', "%{$keyword}%")
                    ->orWhere('name', 'like', "%{$keyword}%")
                    ->orWhere('address', 'like', "%{$keyword}%");
            });
        }

        // Filter Port
        if ($this->statusFilter === 'available') {
            $query->whereRaw('(COALESCE(port_count, 8) - COALESCE(used_port_count, 0) - COALESCE(reserved_port_count, 0)) > 0');
        } elseif ($this->statusFilter === 'full') {
            $query->whereRaw('(COALESCE(port_count, 8) - COALESCE(used_port_count, 0) - COALESCE(reserved_port_count, 0)) <= 0');
        }

        $allOdps = $query->get();

        $hasGps = ($this->latitude !== null && $this->longitude !== null);
        $userLat = $this->latitude;
        $userLng = $this->longitude;

        $results = $allOdps->map(function ($odp) use ($provider, $hasGps, $userLat, $userLng) {
            // Formatter ODP SSOT (port count/occupancy/odc_name/olt_name/photos).
            $row = $provider->formatOdpArray($odp);

            $row['distance'] = ($hasGps && $odp->latitude && $odp->longitude)
                ? round($this->calculateHaversine((float) $userLat, (float) $userLng, (float) $odp->latitude, (float) $odp->longitude), 2)
                : null;

            $row['odc_distance'] = ($odp->odc && $odp->odc->latitude && $odp->odc->longitude && $odp->latitude && $odp->longitude)
                ? round($this->calculateHaversine((float)$odp->latitude, (float)$odp->longitude, (float)$odp->odc->latitude, (float)$odp->odc->longitude), 2)
                : null;

            return $row;
        });

        // Filter radius hanya jika tidak sedang search teks bebas dan ada GPS & radius > 0
        if (empty(trim($this->search)) && $hasGps && $this->radius > 0) {
            $results = $results->filter(function ($item) {
                return $item['distance'] !== null && $item['distance'] <= $this->radius;
            });
        }

        // Urutkan jarak terdekat jika ada GPS, atau urutkan abjad jika tidak ada
        if ($hasGps) {
            $results = $results->sortBy(function ($item) {
                return $item['distance'] ?? 999999;
            });
        } else {
            $results = $results->sortBy('name');
        }

        $this->odps = $results->values()->toArray();

        // Tentukan titik pusat peta default jika belum ada GPS
        if (!$hasGps && count($this->odps) > 0) {
            foreach ($this->odps as $item) {
                if ($item['latitude'] && $item['longitude']) {
                    $this->latitude = $item['latitude'];
                    $this->longitude = $item['longitude'];
                    break;
                }
            }
        }

        $this->dispatch('odps-updated', [
            'odps' => $this->odps,
            'center' => [
                'lat' => $this->latitude ?? -6.200000,
                'lng' => $this->longitude ?? 106.816666,
            ],
            'hasGps' => $hasGps,
        ]);
    }

    private function calculateHaversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371; // km
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLng / 2) * sin($dLng / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return $earthRadius * $c;
    }

    public function render()
    {
        return view('livewire.isp.technician.odp.nearest');
    }
}
