<?php

namespace App\Livewire\ACS\ParameterConfig;

use App\Livewire\ACS\BaseACSComponent;
use App\Models\ACS\ConfigurationProfile;
use App\Models\AuditLog;
use App\Services\ACS\AcsParameterMapResolver;

class Index extends BaseACSComponent
{
    public bool $canManage = false;

    public function mount()
    {
        parent::mount();
        $this->authorizeView();
        $this->canManage = $this->checkCanManage();

        $this->activeModule = 'acs';
        $this->activePage = 'parameter-config';
        $this->filters = ['type' => '', 'status' => ''];
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'ACS', 'url' => route($this->isNocLayout ? 'noc.acs.dashboard' : 'acs.dashboard')],
            ['label' => 'Parameter Config'],
        ];
    }

    protected function authorizeView(): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(403);
        }
        $isExplicitAdminOrManager = $user->isSuperAdmin()
            || $user->roles->whereIn('name', ['administrator', 'manager', 'superadmin'])->isNotEmpty();

        if ($isExplicitAdminOrManager
            || $user->hasPermission('acs.parameter_config.view')
            || $user->hasPermission('acs.parameter_config.manage')) {
            return;
        }
        abort(403, 'Anda tidak memiliki izin mengakses Parameter Config GenieACS.');
    }

    protected function authorizeManage(): void
    {
        if (!$this->checkCanManage()) {
            abort(403, 'Anda tidak memiliki izin mengelola Parameter Config GenieACS.');
        }
    }

    protected function checkCanManage(): bool
    {
        $user = auth()->user();
        if (!$user) {
            return false;
        }
        $isExplicitAdminOrManager = $user->isSuperAdmin()
            || $user->roles->whereIn('name', ['administrator', 'manager', 'superadmin'])->isNotEmpty();

        return $isExplicitAdminOrManager
            || $user->hasPermission('acs.parameter_config.manage');
    }

    public function toggleStatus(int $id): void
    {
        $this->authorizeManage();

        $profile = ConfigurationProfile::whereIn('type', AcsParameterMapResolver::TYPES)->findOrFail($id);
        $oldValues = $profile->only(['status', 'name', 'type', 'vendor', 'model']);
        $newStatus = $profile->status === 'active' ? 'inactive' : 'active';

        $profile->update([
            'status' => $newStatus,
            'updated_by' => auth()->id(),
        ]);

        AcsParameterMapResolver::clearCache();

        AuditLog::create([
            'auditable_type' => ConfigurationProfile::class,
            'auditable_id' => $profile->id,
            'event' => $newStatus === 'active' ? 'activated' : 'deactivated',
            'old_values' => $oldValues,
            'new_values' => $profile->only(['status', 'name', 'type', 'vendor', 'model']),
            'user_id' => auth()->id(),
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
            'notes' => "Mengubah status Parameter Config '{$profile->name}' menjadi {$newStatus}",
        ]);

        session()->flash('success', "Status profil '{$profile->name}' diperbarui menjadi {$newStatus}.");
    }

    public function delete(int $id): void
    {
        $this->authorizeManage();

        $profile = ConfigurationProfile::whereIn('type', AcsParameterMapResolver::TYPES)->findOrFail($id);
        $oldValues = $profile->only(['name', 'type', 'vendor', 'model', 'status', 'config']);

        $profile->update(['updated_by' => auth()->id()]);
        $profile->delete();

        AcsParameterMapResolver::clearCache();

        AuditLog::create([
            'auditable_type' => ConfigurationProfile::class,
            'auditable_id' => $profile->id,
            'event' => 'deleted',
            'old_values' => $oldValues,
            'new_values' => null,
            'user_id' => auth()->id(),
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
            'notes' => "Menghapus Parameter Config '{$profile->name}'",
        ]);

        session()->flash('success', "Profil '{$profile->name}' berhasil dihapus.");
    }

    public function seedDefaultPresets(): void
    {
        $this->authorizeManage();

        $created = AcsParameterMapResolver::seedDefaultProfiles(auth()->id());
        if ($created > 0) {
            session()->flash('success', "Berhasil memuat {$created} profil preset default (ZTE, Huawei, FiberHome).");
        } else {
            session()->flash('success', 'Semua profil preset default (ZTE, Huawei, FiberHome) sudah tersedia.');
        }
    }

    public function render()
    {
        $baseQuery = ConfigurationProfile::with(['createdBy:id,name', 'updatedBy:id,name'])
            ->whereIn('type', AcsParameterMapResolver::TYPES);

        $stats = [
            'total' => (clone $baseQuery)->count(),
            'wifi' => (clone $baseQuery)->where('type', 'wifi')->count(),
            'pppoe' => (clone $baseQuery)->where('type', 'pppoe')->count(),
            'ont' => (clone $baseQuery)->where('type', 'ont')->count(),
        ];

        $query = clone $baseQuery;
        if ($this->search) {
            $s = '%' . trim($this->search) . '%';
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', $s)
                    ->orWhere('vendor', 'like', $s)
                    ->orWhere('model', 'like', $s)
                    ->orWhere('description', 'like', $s);
            });
        }
        if (!empty($this->filters['type'])) {
            $query->where('type', $this->filters['type']);
        }
        if (!empty($this->filters['status'])) {
            $query->where('status', $this->filters['status']);
        }

        $profiles = $query->orderBy($this->sortField, $this->sortDirection)->paginate($this->perPage);

        return view('livewire.acs.parameter-config.index', compact('profiles', 'stats'));
    }
}
