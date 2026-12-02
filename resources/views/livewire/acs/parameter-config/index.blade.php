<div class="{{ $isNocLayout ? 'noc-bg noc-text h-full flex flex-col w-full' : '' }}" style="{{ $isNocLayout ? 'background-color: #0a0e1a !important; min-height: 100vh;' : '' }}">
  @php
    ob_start();
  @endphp
    @if($canManage)
      <div class="flex flex-wrap items-center gap-2">
        <button type="button" wire:click="seedDefaultPresets" wire:loading.attr="disabled"
                class="inline-flex items-center justify-center px-3.5 py-2 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-sm font-medium rounded-lg transition-all cursor-pointer">
          <span class="material-symbols-outlined notranslate mr-1.5" translate="no" style="font-size:18px">auto_fix_high</span>
          Muat Preset Default
        </button>
        <a href="{{ route($isNocLayout ? 'noc.acs.parameter-config.create' : 'acs.parameter-config.create') }}"
           class="inline-flex items-center justify-center px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg shadow-sm shadow-indigo-200 dark:shadow-none transition-all">
          <span class="material-symbols-outlined notranslate mr-1.5" translate="no" style="font-size:18px">add</span>
          Tambah Parameter Config
        </a>
      </div>
    @endif
  @php
    $actions = ob_get_clean();
  @endphp

  @include('livewire.acs._tabs', ['actions' => $actions])

  <div class="space-y-5 pb-10">
    @if(session('success'))
      <div class="flex items-center gap-3 px-4 py-3 bg-emerald-50 dark:bg-emerald-900/30 border border-emerald-200 dark:border-emerald-700 rounded-xl text-emerald-700 dark:text-emerald-400 text-sm font-medium">
        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">check_circle</span>
        {{ session('success') }}
      </div>
    @endif

    {{-- KPI CARDS --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
      <button type="button" wire:click="$set('filters.type', '')"
              class="text-left p-4 rounded-xl border transition-all flex items-center justify-between cursor-pointer {{ empty($filters['type']) ? 'border-indigo-500 ring-2 ring-indigo-500/20' : 'border-slate-200 dark:border-slate-700' }} {{ $isNocLayout ? 'noc-panel-bg' : 'bg-white dark:bg-slate-800' }} shadow-sm">
        <div>
          <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Total Profil</p>
          <div class="text-2xl font-black text-slate-800 dark:text-slate-100 mt-1">{{ number_format($stats['total'] ?? 0) }}</div>
          <p class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">Semua kategori</p>
        </div>
        <div class="w-11 h-11 rounded-xl bg-indigo-50 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
          <span class="material-symbols-outlined notranslate" translate="no" style="font-size:24px">tune</span>
        </div>
      </button>

      <button type="button" wire:click="$set('filters.type', 'wifi')"
              class="text-left p-4 rounded-xl border transition-all flex items-center justify-between cursor-pointer {{ ($filters['type'] ?? '') === 'wifi' ? 'border-sky-500 ring-2 ring-sky-500/20' : 'border-slate-200 dark:border-slate-700' }} {{ $isNocLayout ? 'noc-panel-bg' : 'bg-white dark:bg-slate-800' }} shadow-sm">
        <div>
          <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">WiFi</p>
          <div class="text-2xl font-black text-sky-600 dark:text-sky-400 mt-1">{{ number_format($stats['wifi'] ?? 0) }}</div>
          <p class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">SSID, Sandi, Radio</p>
        </div>
        <div class="w-11 h-11 rounded-xl bg-sky-50 dark:bg-sky-900/40 text-sky-600 dark:text-sky-400 flex items-center justify-center shrink-0">
          <span class="material-symbols-outlined notranslate" translate="no" style="font-size:24px">wifi</span>
        </div>
      </button>

      <button type="button" wire:click="$set('filters.type', 'pppoe')"
              class="text-left p-4 rounded-xl border transition-all flex items-center justify-between cursor-pointer {{ ($filters['type'] ?? '') === 'pppoe' ? 'border-emerald-500 ring-2 ring-emerald-500/20' : 'border-slate-200 dark:border-slate-700' }} {{ $isNocLayout ? 'noc-panel-bg' : 'bg-white dark:bg-slate-800' }} shadow-sm">
        <div>
          <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">PPPoE</p>
          <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">{{ number_format($stats['pppoe'] ?? 0) }}</div>
          <p class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">Akun WAN &amp; VLAN</p>
        </div>
        <div class="w-11 h-11 rounded-xl bg-emerald-50 dark:bg-emerald-900/40 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
          <span class="material-symbols-outlined notranslate" translate="no" style="font-size:24px">lan</span>
        </div>
      </button>

      <button type="button" wire:click="$set('filters.type', 'ont')"
              class="text-left p-4 rounded-xl border transition-all flex items-center justify-between cursor-pointer {{ ($filters['type'] ?? '') === 'ont' ? 'border-amber-500 ring-2 ring-amber-500/20' : 'border-slate-200 dark:border-slate-700' }} {{ $isNocLayout ? 'noc-panel-bg' : 'bg-white dark:bg-slate-800' }} shadow-sm">
        <div>
          <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Parameter ONT</p>
          <div class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1">{{ number_format($stats['ont'] ?? 0) }}</div>
          <p class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">Optik, Admin, Inform</p>
        </div>
        <div class="w-11 h-11 rounded-xl bg-amber-50 dark:bg-amber-900/40 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
          <span class="material-symbols-outlined notranslate" translate="no" style="font-size:24px">memory</span>
        </div>
      </button>
    </div>

    {{-- FILTER BAR --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 {{ $isNocLayout ? 'noc-panel-bg noc-border' : 'bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700' }} p-3.5 rounded-xl shadow-sm">
      <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 flex-1">
        <div class="relative flex-1 sm:max-w-xs">
          <span class="material-symbols-outlined notranslate absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" translate="no" style="font-size:18px">search</span>
          <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari profil, vendor, model..."
                 class="w-full pl-9 pr-4 py-2 bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500">
        </div>

        <select wire:model.live="filters.type"
                class="px-3 py-2 bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500">
          <option value="">Semua Kategori</option>
          <option value="wifi">WiFi</option>
          <option value="pppoe">PPPoE</option>
          <option value="ont">Parameter ONT</option>
        </select>

        <select wire:model.live="filters.status"
                class="px-3 py-2 bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500">
          <option value="">Semua Status</option>
          <option value="active">Aktif</option>
          <option value="inactive">Nonaktif</option>
        </select>
      </div>

      @if(!empty($search) || !empty($filters['type']) || !empty($filters['status']))
        <button type="button" wire:click="resetFilters"
                class="inline-flex items-center gap-1.5 px-3 py-2 bg-rose-50 dark:bg-rose-900/30 hover:bg-rose-100 text-rose-600 dark:text-rose-400 rounded-lg text-sm font-medium transition-colors cursor-pointer">
          <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">filter_alt_off</span>
          Reset
        </button>
      @endif
    </div>

    {{-- DATA TABLE --}}
    <div class="{{ $isNocLayout ? 'noc-panel-bg noc-border' : 'bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700' }} rounded-xl shadow-sm overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
          <thead>
            <tr class="border-b {{ $isNocLayout ? 'noc-border noc-text bg-black/20' : 'border-slate-200 dark:border-slate-700 text-slate-500 dark:text-slate-400 bg-slate-50/80 dark:bg-slate-800/80' }} text-xs uppercase tracking-wider">
              <th class="px-4 py-3 font-semibold whitespace-nowrap">Nama Profil</th>
              <th class="px-4 py-3 font-semibold whitespace-nowrap">Kategori</th>
              <th class="px-4 py-3 font-semibold whitespace-nowrap">Vendor / Model</th>
              <th class="px-4 py-3 font-semibold whitespace-nowrap">Jumlah Path</th>
              <th class="px-4 py-3 font-semibold whitespace-nowrap">Status</th>
              <th class="px-4 py-3 font-semibold whitespace-nowrap text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50 text-slate-700 dark:text-slate-300">
            @forelse($profiles as $profile)
              @php
                $paramCount = collect(is_array($profile->config) ? $profile->config : [])
                    ->filter(fn($v, $k) => $k !== '_meta' && is_array($v) && !empty($v['path']))
                    ->count();
                $productClass = $profile->config['_meta']['product_class'] ?? null;
                $catColors = [
                    'wifi' => 'bg-sky-100 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300',
                    'pppoe' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300',
                    'ont' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300',
                ];
              @endphp
              <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50 transition-colors">
                <td class="px-4 py-3">
                  <div class="font-semibold text-slate-900 dark:text-slate-100">{{ $profile->name }}</div>
                  @if($profile->description)
                    <div class="text-xs text-slate-500 dark:text-slate-400 truncate max-w-xs">{{ $profile->description }}</div>
                  @endif
                </td>
                <td class="px-4 py-3">
                  <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold uppercase {{ $catColors[$profile->type] ?? 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300' }}">
                    {{ $profile->type }}
                  </span>
                </td>
                <td class="px-4 py-3 text-xs">
                  <div class="font-medium text-slate-800 dark:text-slate-200">{{ $profile->vendor ?: 'Semua Vendor (Default)' }}</div>
                  <div class="text-slate-500 dark:text-slate-400">
                    Model: {{ $profile->model ?: '*' }}
                    @if($productClass)
                      &middot; PC: {{ $productClass }}
                    @endif
                  </div>
                </td>
                <td class="px-4 py-3 font-mono text-xs">
                  {{ $paramCount }} parameter
                </td>
                <td class="px-4 py-3">
                  @if($canManage)
                    <button type="button" wire:click="toggleStatus({{ $profile->id }})"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold cursor-pointer transition-colors {{ $profile->status === 'active' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400 hover:bg-emerald-200' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300 hover:bg-slate-200' }}">
                      <span class="w-1.5 h-1.5 rounded-full {{ $profile->status === 'active' ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                      {{ $profile->status === 'active' ? 'Aktif' : 'Nonaktif' }}
                    </button>
                  @else
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold {{ $profile->status === 'active' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300' }}">
                      {{ $profile->status === 'active' ? 'Aktif' : 'Nonaktif' }}
                    </span>
                  @endif
                </td>
                <td class="px-4 py-3 text-right">
                  @if($canManage)
                    <div class="flex justify-end gap-1">
                      <a href="{{ route($isNocLayout ? 'noc.acs.parameter-config.edit' : 'acs.parameter-config.edit', $profile->id) }}"
                         class="inline-flex items-center justify-center w-8 h-8 rounded-md bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-900/30 dark:hover:bg-emerald-900/50 text-emerald-600 dark:text-emerald-400 transition-colors"
                         title="Edit &amp; Test Path">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">edit</span>
                      </a>
                      <button type="button" wire:click="delete({{ $profile->id }})" wire:confirm="Yakin ingin menghapus profil Parameter Config ini?"
                              class="inline-flex items-center justify-center w-8 h-8 rounded-md bg-rose-50 hover:bg-rose-100 dark:bg-rose-900/30 dark:hover:bg-rose-900/50 text-rose-600 dark:text-rose-400 transition-colors cursor-pointer"
                              title="Hapus">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">delete</span>
                      </button>
                    </div>
                  @else
                    <span class="text-xs text-slate-400">Read-only</span>
                  @endif
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="6" class="px-4 py-12 text-center">
                  <div class="flex flex-col items-center justify-center text-slate-500 dark:text-slate-400">
                    <span class="material-symbols-outlined notranslate text-slate-300 dark:text-slate-600 mb-3" translate="no" style="font-size:48px">tune</span>
                    <div class="text-sm font-medium text-slate-900 dark:text-slate-100 mb-1">Belum ada Profil Parameter Config</div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mb-4 max-w-md">
                      Sistem saat ini menggunakan fallback <code>config/acs_vendors.php</code> dan kandidat TR-069 bawaan. Tambahkan profil khusus vendor/model bila diperlukan.
                    </p>
                    @if($canManage)
                      <a href="{{ route($isNocLayout ? 'noc.acs.parameter-config.create' : 'acs.parameter-config.create') }}"
                         class="inline-flex items-center px-4 py-2 bg-indigo-50 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400 font-medium rounded-lg hover:bg-indigo-100 dark:hover:bg-indigo-900/50 transition-colors">
                        <span class="material-symbols-outlined notranslate mr-1.5" translate="no" style="font-size:18px">add</span>
                        Buat Profil Parameter Config
                      </a>
                    @endif
                  </div>
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>

      @if($profiles->hasPages())
        <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/80">
          {{ $profiles->links() }}
        </div>
      @endif
    </div>
  </div>
</div>
