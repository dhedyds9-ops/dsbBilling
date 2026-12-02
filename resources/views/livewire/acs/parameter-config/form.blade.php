<div class="{{ $isNocLayout ? 'noc-bg noc-text h-full flex flex-col w-full' : '' }}" style="{{ $isNocLayout ? 'background-color: #0a0e1a !important; min-height: 100vh;' : '' }}">
  @php
    ob_start();
  @endphp
    <a href="{{ route($isNocLayout ? 'noc.acs.parameter-config.index' : 'acs.parameter-config.index') }}"
       class="inline-flex items-center justify-center px-3.5 py-2 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-sm font-medium rounded-lg transition-all">
      <span class="material-symbols-outlined notranslate mr-1.5" translate="no" style="font-size:18px">arrow_back</span>
      Kembali
    </a>
  @php
    $actions = ob_get_clean();
  @endphp

  @include('livewire.acs._tabs', ['actions' => $actions])

  <div class="space-y-5 pb-10">
    <form wire:submit="save" class="space-y-5">
      {{-- INFORMASI PROFIL --}}
      <div class="{{ $isNocLayout ? 'noc-panel-bg noc-border' : 'bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700' }} rounded-xl shadow-sm p-5 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-200 dark:border-slate-700 pb-3">
          <div>
            <h2 class="text-base font-bold text-slate-900 dark:text-white">
              {{ $profileId ? 'Edit Profil Parameter Config' : 'Tambah Profil Parameter Config' }}
            </h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">
              Pemetaan TR-069 dinamis untuk kategori WiFi, PPPoE, dan Parameter ONT. Jika kosong/nonaktif, sistem otomatis fallback ke <code>config/acs_vendors.php</code> &amp; kandidat bawaan.
            </p>
          </div>
          <button type="button" wire:click="loadPresetDefaults"
                  class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-900/30 dark:hover:bg-indigo-900/50 text-indigo-600 dark:text-indigo-400 rounded-lg text-xs font-semibold cursor-pointer self-start sm:self-auto">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">auto_fix_high</span>
            Isi Preset Default
          </button>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Profil <span class="text-rose-500">*</span></label>
            <input type="text" wire:model="name" placeholder="mis. ZTE F609 WiFi Standard"
                   class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500">
            @error('name') <p class="text-xs text-rose-500 mt-1">{{ $message }}</p> @enderror
          </div>

          <div>
            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Kategori <span class="text-rose-500">*</span></label>
            <select wire:model.live="type"
                    class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500">
              <option value="wifi">WiFi (SSID, Sandi, Radio)</option>
              <option value="pppoe">PPPoE (Username, Sandi, VLAN, IP)</option>
              <option value="ont">Parameter ONT (Optik, SuperAdmin, Inform)</option>
            </select>
            @error('type') <p class="text-xs text-rose-500 mt-1">{{ $message }}</p> @enderror
          </div>

          <div>
            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Status</label>
            <select wire:model="status"
                    class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500">
              <option value="active">Aktif</option>
              <option value="inactive">Nonaktif</option>
            </select>
          </div>

          <div>
            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Vendor (Opsional / Wildcard)</label>
            <input type="text" wire:model="vendor" placeholder="zte, huawei, fiberhome, atau kosongkan"
                   class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500">
          </div>

          <div>
            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Model (Opsional / Wildcard)</label>
            <input type="text" wire:model="model" placeholder="mis. F609, HG8245H5, atau kosongkan"
                   class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500">
          </div>

          <div>
            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Product Class (Opsional)</label>
            <input type="text" wire:model="product_class" placeholder="mis. F670L, EG8141A5"
                   class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500">
          </div>

          <div class="sm:col-span-2 lg:col-span-3">
            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Deskripsi</label>
            <input type="text" wire:model="description" placeholder="Catatan singkat kegunaan profil ini..."
                   class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500">
          </div>
        </div>
      </div>

      {{-- PANEL TEST PATH --}}
      <div class="{{ $isNocLayout ? 'noc-panel-bg noc-border' : 'bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700' }} rounded-xl shadow-sm p-5 space-y-3">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div>
            <h3 class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
              <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:18px">science</span>
              Test Path terhadap Perangkat Sampel
            </h3>
            <p class="text-xs text-slate-500 dark:text-slate-400">
              Validasi keterbacaan path TR-069 melalui backend ke GenieACS NBI sebelum profil diaktifkan. Nilai sensitif otomatis disamarkan.
            </p>
          </div>
          <button type="button" wire:click="toggleRevealSensitive"
                  class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-slate-700 dark:text-slate-300 hover:bg-slate-100 cursor-pointer self-start sm:self-auto">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">{{ $revealSensitive ? 'visibility_off' : 'visibility' }}</span>
            {{ $revealSensitive ? 'Mask Nilai Sensitif' : 'Tampilkan Nilai Sensitif' }}
          </button>
        </div>

        <div class="flex flex-col sm:flex-row gap-2.5">
          <select wire:model="sampleDeviceId"
                  class="flex-1 px-3 py-2 bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500">
            <option value="">-- Pilih Perangkat Sampel ACS --</option>
            @foreach($sampleDevices as $dev)
              <option value="{{ $dev->id }}">
                [{{ strtoupper($dev->status ?? 'unknown') }}] {{ $dev->serial_number ?: $dev->uuid }} — {{ $dev->manufacturer ?? '-' }} {{ $dev->model ?? '' }}
              </option>
            @endforeach
          </select>

          <button type="button" wire:click="testAllPaths" wire:loading.attr="disabled"
                  class="inline-flex items-center justify-center gap-1.5 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold rounded-lg shadow-sm transition-colors cursor-pointer whitespace-nowrap">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">play_arrow</span>
            <span wire:loading.remove wire:target="testAllPaths">Test Semua Path</span>
            <span wire:loading wire:target="testAllPaths">Menguji...</span>
          </button>
        </div>

        @if($testError)
          <div class="px-3.5 py-2.5 rounded-lg bg-rose-50 dark:bg-rose-900/30 border border-rose-200 dark:border-rose-700 text-xs text-rose-700 dark:text-rose-300">
            {{ $testError }}
          </div>
        @endif
      </div>

      {{-- TABEL MAPPING PARAMETER --}}
      <div class="{{ $isNocLayout ? 'noc-panel-bg noc-border' : 'bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700' }} rounded-xl shadow-sm overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between">
          <h3 class="text-sm font-bold text-slate-900 dark:text-white">
            Daftar Mapping Parameter ({{ strtoupper($type) }})
          </h3>
          <span class="text-xs text-slate-500 dark:text-slate-400">Gunakan <code>{i}</code> untuk indeks WLAN dinamis</span>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-sm text-left">
            <thead>
              <tr class="border-b border-slate-200 dark:border-slate-700 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 bg-slate-50/80 dark:bg-slate-800/80">
                <th class="px-4 py-3 font-semibold whitespace-nowrap">Key / Parameter</th>
                <th class="px-4 py-3 font-semibold whitespace-nowrap min-w-[320px]">TR-069 / VirtualParameter Path</th>
                <th class="px-4 py-3 font-semibold whitespace-nowrap">XSD Type</th>
                <th class="px-4 py-3 font-semibold whitespace-nowrap">Opsi</th>
                <th class="px-4 py-3 font-semibold whitespace-nowrap">Hasil Test Path</th>
                <th class="px-4 py-3 font-semibold whitespace-nowrap text-right">Uji</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
              @foreach($rows as $key => $row)
                @php
                  $res = $testResults[$key] ?? null;
                @endphp
                <tr class="align-top hover:bg-slate-50/60 dark:hover:bg-slate-800/40">
                  <td class="px-4 py-3 whitespace-nowrap">
                    <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $row['label'] ?? $key }}</div>
                    <div class="font-mono text-[11px] text-slate-500 dark:text-slate-400">{{ $key }}</div>
                  </td>
                  <td class="px-4 py-3">
                    <input type="text" wire:model="rows.{{ $key }}.path"
                           placeholder="InternetGatewayDevice...."
                           class="w-full px-3 py-1.5 bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-lg font-mono text-xs text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500">
                  </td>
                  <td class="px-4 py-3">
                    <select wire:model="rows.{{ $key }}.xsd_type"
                            class="px-2.5 py-1.5 bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-lg font-mono text-xs text-slate-800 dark:text-slate-100">
                      <option value="xsd:string">xsd:string</option>
                      <option value="xsd:boolean">xsd:boolean</option>
                      <option value="xsd:int">xsd:int</option>
                      <option value="xsd:unsignedInt">xsd:unsignedInt</option>
                    </select>
                  </td>
                  <td class="px-4 py-3 text-xs space-y-1 whitespace-nowrap">
                    <label class="flex items-center gap-1.5 text-slate-700 dark:text-slate-300 cursor-pointer">
                      <input type="checkbox" wire:model="rows.{{ $key }}.wlan_indexed" class="rounded text-indigo-600">
                      <span>WLAN {i}</span>
                    </label>
                    <label class="flex items-center gap-1.5 text-slate-700 dark:text-slate-300 cursor-pointer">
                      <input type="checkbox" wire:model="rows.{{ $key }}.writable" class="rounded text-indigo-600">
                      <span>Writable</span>
                    </label>
                    <label class="flex items-center gap-1.5 text-slate-700 dark:text-slate-300 cursor-pointer">
                      <input type="checkbox" wire:model="rows.{{ $key }}.sensitive" class="rounded text-rose-600">
                      <span>Sensitif</span>
                    </label>
                  </td>
                  <td class="px-4 py-3 text-xs min-w-[180px]">
                    @if($res)
                      <div class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full font-semibold {{ $res['found'] ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300' }}">
                        {{ $res['note'] }}
                      </div>
                      @if($res['found'])
                        <div class="mt-1 font-mono text-[11px] text-slate-700 dark:text-slate-200 break-all">
                          Nilai: {{ ($res['sensitive'] && !$revealSensitive) ? $res['masked_value'] : ($res['value'] ?? '(kosong)') }}
                        </div>
                      @endif
                    @else
                      <span class="text-slate-400">Belum diuji</span>
                    @endif
                  </td>
                  <td class="px-4 py-3 text-right">
                    <button type="button" wire:click="testSinglePath('{{ $key }}')" wire:loading.attr="disabled"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-md bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-900/30 dark:hover:bg-indigo-900/50 text-indigo-600 dark:text-indigo-400 text-xs font-semibold cursor-pointer">
                      <span class="material-symbols-outlined notranslate" translate="no" style="font-size:15px">bolt</span>
                      Test
                    </button>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>

        <div class="px-5 py-4 border-t border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/80 flex items-center justify-end gap-3">
          <a href="{{ route($isNocLayout ? 'noc.acs.parameter-config.index' : 'acs.parameter-config.index') }}"
             class="px-4 py-2 rounded-lg text-sm font-medium text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 hover:bg-slate-100">
            Batal
          </a>
          <button type="submit" wire:loading.attr="disabled"
                  class="inline-flex items-center gap-1.5 px-5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold rounded-lg shadow-sm transition-colors cursor-pointer">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">save</span>
            Simpan Parameter Config
          </button>
        </div>
      </div>
    </form>
  </div>
</div>
