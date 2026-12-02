<?php

namespace App\Livewire\ACS\ParameterConfig;

use App\Livewire\ACS\BaseACSComponent;
use App\Models\ACS\ACSDevice;
use App\Models\ACS\ConfigurationProfile;
use App\Models\AuditLog;
use App\Services\ACS\AcsParameterMapResolver;
use App\Services\ACS\AcsTelemetryParser;
use App\Services\Adapters\Monitoring\GenieACSDriver;
use Illuminate\Support\Str;

class Form extends BaseACSComponent
{
    public ?int $profileId = null;
    public string $name = '';
    public string $type = 'wifi';
    public string $vendor = '';
    public string $model = '';
    public string $product_class = '';
    public string $description = '';
    public string $status = 'active';

    /** @var array<string, array{label:string, path:string, xsd_type:string, wlan_indexed:bool, writable:bool, sensitive:bool}> */
    public array $rows = [];

    // Test Path state
    public ?int $sampleDeviceId = null;
    public array $testResults = [];
    public bool $revealSensitive = false;
    public string $testError = '';

    public function mount($id = null)
    {
        parent::mount();
        $this->authorizeManage();

        $this->activeModule = 'acs';
        $this->activePage = 'parameter-config';

        if ($id) {
            $profile = ConfigurationProfile::whereIn('type', AcsParameterMapResolver::TYPES)->findOrFail((int) $id);
            $this->profileId = $profile->id;
            $this->name = (string) $profile->name;
            $this->type = in_array($profile->type, AcsParameterMapResolver::TYPES, true) ? $profile->type : 'wifi';
            $this->vendor = (string) ($profile->vendor ?? '');
            $this->model = (string) ($profile->model ?? '');
            $this->product_class = (string) ($profile->config['_meta']['product_class'] ?? '');
            $this->description = (string) ($profile->description ?? '');
            $this->status = (string) ($profile->status ?? 'active');
            $this->hydrateRowsFromConfig(is_array($profile->config) ? $profile->config : []);
        } else {
            $this->loadPresetDefaults();
        }

        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'ACS', 'url' => route($this->isNocLayout ? 'noc.acs.dashboard' : 'acs.dashboard')],
            ['label' => 'Parameter Config', 'url' => route($this->isNocLayout ? 'noc.acs.parameter-config.index' : 'acs.parameter-config.index')],
            ['label' => $this->profileId ? 'Edit Profil' : 'Tambah Profil'],
        ];
    }

    protected function authorizeManage(): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(403);
        }
        $isExplicitAdminOrManager = $user->isSuperAdmin()
            || $user->roles->whereIn('name', ['administrator', 'manager', 'superadmin'])->isNotEmpty();

        if ($isExplicitAdminOrManager || $user->hasPermission('acs.parameter_config.manage')) {
            return;
        }
        abort(403, 'Anda tidak memiliki izin mengelola Parameter Config GenieACS.');
    }

    public function updatedType(): void
    {
        $this->testResults = [];
        $this->testError = '';
        if (!$this->profileId) {
            $this->loadPresetDefaults();
        } else {
            $this->hydrateRowsFromConfig([]);
        }
    }

    public function loadPresetDefaults(): void
    {
        $schema = AcsParameterMapResolver::categorySchema($this->type);
        $presets = AcsParameterMapResolver::defaultPresets($this->type, $this->vendor ?: 'default');

        $rows = [];
        foreach ($schema as $key => $meta) {
            $preset = $presets[$key] ?? [];
            $rows[$key] = [
                'label' => $meta['label'],
                'path' => (string) ($preset['path'] ?? ''),
                'xsd_type' => (string) ($preset['xsd_type'] ?? $meta['xsd_type']),
                'wlan_indexed' => (bool) ($preset['wlan_indexed'] ?? $meta['wlan_indexed']),
                'writable' => (bool) ($preset['writable'] ?? $meta['writable']),
                'sensitive' => (bool) ($preset['sensitive'] ?? $meta['sensitive']),
            ];
        }
        $this->rows = $rows;
    }

    private function hydrateRowsFromConfig(array $config): void
    {
        $schema = AcsParameterMapResolver::categorySchema($this->type);
        $rows = [];

        foreach ($schema as $key => $meta) {
            $saved = is_array($config[$key] ?? null) ? $config[$key] : [];
            $rows[$key] = [
                'label' => $meta['label'],
                'path' => (string) ($saved['path'] ?? ''),
                'xsd_type' => (string) ($saved['xsd_type'] ?? $meta['xsd_type']),
                'wlan_indexed' => array_key_exists('wlan_indexed', $saved) ? (bool) $saved['wlan_indexed'] : (bool) $meta['wlan_indexed'],
                'writable' => array_key_exists('writable', $saved) ? (bool) $saved['writable'] : (bool) $meta['writable'],
                'sensitive' => array_key_exists('sensitive', $saved) ? (bool) $saved['sensitive'] : (bool) $meta['sensitive'],
            ];
        }

        // Pertahankan custom key tambahan jika ada
        foreach ($config as $key => $saved) {
            if ($key === '_meta' || isset($rows[$key]) || !is_array($saved)) {
                continue;
            }
            $rows[$key] = [
                'label' => Str::headline((string) $key),
                'path' => (string) ($saved['path'] ?? ''),
                'xsd_type' => (string) ($saved['xsd_type'] ?? 'xsd:string'),
                'wlan_indexed' => (bool) ($saved['wlan_indexed'] ?? false),
                'writable' => array_key_exists('writable', $saved) ? (bool) $saved['writable'] : true,
                'sensitive' => array_key_exists('sensitive', $saved) ? (bool) $saved['sensitive'] : AcsParameterMapResolver::isSensitiveKey((string) $key),
            ];
        }

        $this->rows = $rows;
    }

    public function toggleRevealSensitive(): void
    {
        $this->authorizeManage();
        $this->revealSensitive = !$this->revealSensitive;
    }

    public function testSinglePath(string $key): void
    {
        $this->authorizeManage();
        if (!isset($this->rows[$key])) {
            return;
        }
        $this->runPathTests([$key => $this->rows[$key]]);
    }

    public function testAllPaths(): void
    {
        $this->authorizeManage();
        $this->runPathTests($this->rows);
    }

    private function runPathTests(array $targetRows): void
    {
        $this->testError = '';

        if (!$this->sampleDeviceId) {
            $this->testError = 'Pilih perangkat sampel terlebih dahulu sebelum menjalankan Test Path.';
            return;
        }

        $device = ACSDevice::find($this->sampleDeviceId);
        if (!$device) {
            $this->testError = 'Perangkat sampel tidak ditemukan.';
            return;
        }

        $pathsByKey = [];
        foreach ($targetRows as $key => $row) {
            $rawPath = trim((string) ($row['path'] ?? ''));
            if ($rawPath === '') {
                $this->testResults[$key] = [
                    'found' => false,
                    'tested_path' => '',
                    'value' => null,
                    'masked_value' => '-',
                    'sensitive' => (bool) ($row['sensitive'] ?? false),
                    'note' => 'Path kosong',
                ];
                continue;
            }
            $pathsByKey[$key] = AcsParameterMapResolver::formatIndexedPath(
                $rawPath,
                1,
                !empty($row['wlan_indexed'])
            );
        }

        if (empty($pathsByKey)) {
            return;
        }

        try {
            $driver = app(GenieACSDriver::class);
            $values = $driver->getParameterValues($device->uuid, array_values($pathsByKey));

            // Fallback ke tree parameter perangkat yang sudah tersimpan di GenieACS jika live RPC tidak mengembalikan semua path
            $missing = array_filter($pathsByKey, fn ($p) => !array_key_exists($p, $values) || $values[$p] === null);
            $flatParams = [];
            if (!empty($missing)) {
                try {
                    $rawTree = $driver->getDeviceParameters($device->uuid);
                    $flatParams = AcsTelemetryParser::flatten($rawTree);
                } catch (\Throwable) {
                    $flatParams = [];
                }
            }

            foreach ($pathsByKey as $key => $testedPath) {
                $row = $targetRows[$key];
                $isSensitive = AcsParameterMapResolver::isSensitiveKey($key, $row);
                $found = array_key_exists($testedPath, $values) && $values[$testedPath] !== null;
                $val = $found ? $values[$testedPath] : null;
                $source = $found ? 'live' : null;

                if (!$found && array_key_exists($testedPath, $flatParams) && $flatParams[$testedPath] !== null) {
                    $found = true;
                    $val = $flatParams[$testedPath];
                    $source = 'cached_tree';
                }

                $strVal = is_bool($val) ? ($val ? 'true' : 'false') : (is_scalar($val) ? (string) $val : ($val !== null ? json_encode($val) : null));
                $masked = ($found && $strVal !== null && $strVal !== '')
                    ? ($isSensitive ? str_repeat('•', min(12, max(6, strlen($strVal)))) : $strVal)
                    : ($found ? '(kosong)' : '-');

                $this->testResults[$key] = [
                    'found' => $found,
                    'tested_path' => $testedPath,
                    'value' => $strVal,
                    'masked_value' => $masked,
                    'sensitive' => $isSensitive,
                    'source' => $source,
                    'note' => $found
                        ? ($source === 'live' ? 'Terbaca (Live RPC)' : 'Terbaca (Tree ACS)')
                        : 'Path tidak ditemukan pada perangkat',
                ];
            }
        } catch (\Throwable $e) {
            $this->testError = 'Gagal menguji path ke GenieACS: ' . $e->getMessage();
        }
    }

    public function save()
    {
        $this->authorizeManage();

        $this->validate([
            'name' => 'required|string|min:2|max:120',
            'type' => 'required|in:wifi,pppoe,ont',
            'vendor' => 'nullable|string|max:60',
            'model' => 'nullable|string|max:100',
            'product_class' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:500',
            'status' => 'required|in:active,inactive',
            'rows.*.path' => 'nullable|string|max:255',
            'rows.*.xsd_type' => 'required|in:xsd:string,xsd:boolean,xsd:int,xsd:unsignedInt',
        ]);

        $configPayload = [];
        if (trim($this->product_class) !== '') {
            $configPayload['_meta'] = ['product_class' => trim($this->product_class)];
        }
        foreach ($this->rows as $key => $row) {
            $path = trim((string) ($row['path'] ?? ''));
            if ($path === '') {
                continue;
            }
            $configPayload[$key] = [
                'path' => $path,
                'xsd_type' => (string) ($row['xsd_type'] ?? 'xsd:string'),
                'wlan_indexed' => (bool) ($row['wlan_indexed'] ?? false),
                'writable' => (bool) ($row['writable'] ?? true),
                'sensitive' => (bool) ($row['sensitive'] ?? false),
            ];
        }

        $attributes = [
            'name' => trim($this->name),
            'type' => $this->type,
            'vendor' => trim($this->vendor) !== '' ? trim($this->vendor) : null,
            'model' => trim($this->model) !== '' ? trim($this->model) : null,
            'config' => $configPayload,
            'description' => trim($this->description) !== '' ? trim($this->description) : null,
            'status' => $this->status,
            'updated_by' => auth()->id(),
        ];

        if ($this->profileId) {
            $profile = ConfigurationProfile::whereIn('type', AcsParameterMapResolver::TYPES)->findOrFail($this->profileId);
            $oldValues = $profile->only(['name', 'type', 'vendor', 'model', 'config', 'description', 'status']);
            $profile->update($attributes);

            AuditLog::create([
                'auditable_type' => ConfigurationProfile::class,
                'auditable_id' => $profile->id,
                'event' => 'updated',
                'old_values' => $oldValues,
                'new_values' => $profile->fresh()->only(['name', 'type', 'vendor', 'model', 'config', 'description', 'status']),
                'user_id' => auth()->id(),
                'ip_address' => request()?->ip(),
                'user_agent' => request()?->userAgent(),
                'notes' => "Memperbarui Parameter Config '{$profile->name}' ({$profile->type})",
            ]);
            $message = "Profil Parameter Config '{$profile->name}' berhasil diperbarui.";
        } else {
            $attributes['uuid'] = (string) Str::uuid();
            $attributes['created_by'] = auth()->id();
            $profile = ConfigurationProfile::create($attributes);

            AuditLog::create([
                'auditable_type' => ConfigurationProfile::class,
                'auditable_id' => $profile->id,
                'event' => 'created',
                'old_values' => null,
                'new_values' => $profile->only(['name', 'type', 'vendor', 'model', 'config', 'description', 'status']),
                'user_id' => auth()->id(),
                'ip_address' => request()?->ip(),
                'user_agent' => request()?->userAgent(),
                'notes' => "Membuat Parameter Config '{$profile->name}' ({$profile->type})",
            ]);
            $message = "Profil Parameter Config '{$profile->name}' berhasil dibuat.";
        }

        AcsParameterMapResolver::clearCache();
        session()->flash('success', $message);

        return redirect()->route($this->isNocLayout ? 'noc.acs.parameter-config.index' : 'acs.parameter-config.index');
    }

    public function render()
    {
        $sampleDevices = ACSDevice::query()
            ->select(['id', 'uuid', 'serial_number', 'manufacturer', 'model', 'product_class', 'status'])
            ->orderByRaw("CASE WHEN status = 'online' THEN 0 ELSE 1 END")
            ->orderByDesc('last_inform')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return view('livewire.acs.parameter-config.form', compact('sampleDevices'));
    }
}
