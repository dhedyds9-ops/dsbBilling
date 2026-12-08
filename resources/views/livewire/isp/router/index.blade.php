@section('page_title')
<div class="flex items-center gap-3">
  <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:24px">router</span>
  <span class="text-lg">Daftar Mikrotik (NAS)</span>
  <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300 border border-indigo-200/60 dark:border-indigo-800">
    {{ number_format($summary['total'] ?? 0) }} Router
  </span>
</div>
@endsection

<div class="space-y-5 pb-10"
     x-data="{
         quickModalOpen: false,
         activeItem: {},
         openQuickModal(item) {
             this.activeItem = item;
             this.quickModalOpen = true;
         },
         closeQuickModal() {
             this.quickModalOpen = false;
         }
     }">
    {{-- SESSION FLASH --}}
    @if(session('success'))
        <div class="flex items-center gap-3 px-4 py-3 bg-emerald-50 dark:bg-emerald-900/30 border border-emerald-200 dark:border-emerald-700 rounded-xl text-emerald-700 dark:text-emerald-400 text-sm font-medium">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">check_circle</span>
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="flex items-center gap-3 px-4 py-3 bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-700 rounded-xl text-red-700 dark:text-red-400 text-sm font-medium">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">error</span>
            {{ session('error') }}
        </div>
    @endif

    {{-- STATISTIK & FILTER CEPAT ROUTER --}}
    <div class="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
        <button type="button" wire:click="$set('filters.status', '')" class="text-left bg-white dark:bg-slate-800 p-4 rounded-xl border {{ empty($filters['status']) ? 'border-indigo-500 ring-2 ring-indigo-500/20 shadow-sm' : 'border-slate-200 dark:border-slate-700 hover:border-indigo-300 dark:hover:border-indigo-600' }} shadow-sm transition-all flex items-center justify-between cursor-pointer">
            <div>
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Total Router</p>
                <div class="text-2xl font-black text-slate-800 dark:text-slate-100 mt-1">{{ number_format($summary['total'] ?? 0) }}</div>
                <p class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">Semua NAS terdaftar</p>
            </div>
            <div class="w-11 h-11 rounded-xl bg-indigo-50 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:24px">router</span>
            </div>
        </button>

        <button type="button" wire:click="$set('filters.status', 'active')" class="text-left bg-white dark:bg-slate-800 p-4 rounded-xl border {{ ($filters['status'] ?? '') === 'active' ? 'border-emerald-500 ring-2 ring-emerald-500/20 shadow-sm' : 'border-slate-200 dark:border-slate-700 hover:border-emerald-300 dark:hover:border-emerald-600' }} shadow-sm transition-all flex items-center justify-between cursor-pointer">
            <div>
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Router Aktif</p>
                <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">{{ number_format($summary['active'] ?? 0) }}</div>
                <p class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">Siap melayani traffic</p>
            </div>
            <div class="w-11 h-11 rounded-xl bg-emerald-50 dark:bg-emerald-900/40 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:24px">check_circle</span>
            </div>
        </button>

        <button type="button" wire:click="$set('filters.status', 'inactive')" class="text-left bg-white dark:bg-slate-800 p-4 rounded-xl border {{ ($filters['status'] ?? '') === 'inactive' ? 'border-rose-500 ring-2 ring-rose-500/20 shadow-sm' : 'border-slate-200 dark:border-slate-700 hover:border-rose-300 dark:hover:border-rose-600' }} shadow-sm transition-all flex items-center justify-between cursor-pointer">
            <div>
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Router Nonaktif</p>
                <div class="text-2xl font-black text-rose-600 dark:text-rose-400 mt-1">{{ number_format($summary['inactive'] ?? 0) }}</div>
                <p class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">Ditangguhkan / offline</p>
            </div>
            <div class="w-11 h-11 rounded-xl bg-rose-50 dark:bg-rose-900/40 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:24px">power_off</span>
            </div>
        </button>

        <div class="text-left bg-white dark:bg-slate-800 p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Sesi Berjalan</p>
                <div class="text-2xl font-black text-sky-600 dark:text-sky-400 mt-1">{{ number_format($summary['active_sessions'] ?? 0) }}</div>
                <p class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">PPPoE &amp; Hotspot online</p>
            </div>
            <div class="w-11 h-11 rounded-xl bg-sky-50 dark:bg-sky-900/40 text-sky-600 dark:text-sky-400 flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:24px">hub</span>
            </div>
        </div>
    </div>

    {{-- TOP ACTION BAR --}}
    <div class="flex flex-col sm:flex-row gap-3 justify-between sm:items-center bg-white dark:bg-slate-800 p-3 sm:p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm">
        <div class="flex items-center gap-2 w-full sm:w-auto">
            <a href="{{ route('isp.routers.create') }}" class="inline-flex items-center justify-center p-2 sm:px-4 sm:py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg shadow-sm transition-all whitespace-nowrap" title="Tambah Router">
                <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:18px">add</span>
                <span class="hidden sm:inline">Tambah Router</span>
            </a>
        </div>
        <div class="flex flex-col sm:flex-row items-center gap-2 w-full sm:w-auto">
            {{-- Search Bar --}}
            <div class="relative w-full sm:w-64">
                <span class="material-symbols-outlined notranslate absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px] pointer-events-none" translate="no">search</span>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari router..." class="w-full pl-9 pr-4 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-all dark:bg-slate-900 dark:text-slate-100">
            </div>

            {{-- Status Filter Select (Rapi with Appearance-None & Custom Chevrons) --}}
            <div class="relative w-full sm:w-auto">
                <span class="material-symbols-outlined notranslate absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px] pointer-events-none" translate="no">filter_alt</span>
                <select wire:model.live="filters.status" class="w-full sm:w-auto pl-9 pr-8 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 appearance-none cursor-pointer dark:bg-slate-900 dark:text-slate-100">
                    <option value="">Semua Status</option>
                    <option value="active">Aktif</option>
                    <option value="inactive">Nonaktif</option>
                </select>
                <span class="material-symbols-outlined notranslate absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-[18px] pointer-events-none" translate="no">expand_more</span>
            </div>

            {{-- Per Page Select --}}
            <div class="relative w-full sm:w-auto">
                <span class="material-symbols-outlined notranslate absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px] pointer-events-none" translate="no">format_list_numbered</span>
                <select wire:model.live="perPage" class="w-full sm:w-auto pl-9 pr-8 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 appearance-none cursor-pointer dark:bg-slate-900 dark:text-slate-100">
                    <option value="10">10 / hal</option>
                    <option value="25">25 / hal</option>
                    <option value="50">50 / hal</option>
                    <option value="100">100 / hal</option>
                </select>
                <span class="material-symbols-outlined notranslate absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-[18px] pointer-events-none" translate="no">expand_more</span>
            </div>

            {{-- Reset Filter Button --}}
            @if(!empty($search) || !empty($filters['status']))
                <button wire:click="resetFilters" type="button" class="inline-flex items-center gap-1.5 px-3 py-2 bg-rose-50 dark:bg-rose-900/30 hover:bg-rose-100 dark:hover:bg-rose-900/50 text-rose-600 dark:text-rose-400 rounded-lg text-sm font-medium transition-colors cursor-pointer whitespace-nowrap" title="Reset Pencarian &amp; Filter">
                    <span class="material-symbols-outlined notranslate text-[18px]" translate="no">filter_alt_off</span>
                    <span class="hidden sm:inline">Reset</span>
                </button>
            @endif
        </div>
    </div>

    {{-- DATA TABLE --}}
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-700 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 bg-slate-50/80 dark:bg-slate-800/80">
                        <th class="w-[95px] px-2 py-3 text-center font-semibold whitespace-nowrap">Aksi</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Nama & Kode</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Lokasi POP</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">IP Address</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Sesi Aktif</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Status & Live</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-700/50">
                    @forelse($routers as $router)
                        <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50 transition-colors">
                            <td class="w-[95px] px-2 py-3 text-center whitespace-nowrap">
                                <button type="button" 
                                        @click="openQuickModal({
                                            id: {{ $router->id }},
                                            code: '{{ addslashes($router->kode_router ?? 'RTR-'.$router->id) }}',
                                            title: '{{ addslashes($router->name) }}',
                                            ip: '{{ $router->ip_address }}:{{ $router->api_port ?? 8728 }}',
                                            winbox: '{{ $router->ip_address }}:{{ $router->winbox_port ?? 8291 }}',
                                            location: '{{ addslashes($router->lokasi_pop ?? '-') }}',
                                            active_users: '{{ number_format($activeUsers[$router->id] ?? 0) }}',
                                            status: '{{ $router->status }}',
                                            status_label: '{{ ucfirst($router->status) }}',
                                            status_class: '{{ $router->status === 'active' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300' }}',
                                            dashboard_url: '{{ route('isp.routers.show', $router->id) }}',
                                            edit_url: '{{ route('isp.routers.edit', $router->id) }}'
                                        })"
                                        class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                    ⚡ Kelola
                                </button>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                                    {{ $router->name }}
                                    @if($router->is_default)
                                        <span class="px-2 py-0.5 bg-indigo-100 text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-400 text-[10px] uppercase font-bold rounded-full">Default</span>
                                    @endif
                                </div>
                                <div class="text-xs text-slate-500 dark:text-slate-400">Kode: {{ $router->kode_router ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-700 dark:text-slate-300">{{ $router->lokasi_pop ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-3 font-mono text-sm text-slate-700 dark:text-slate-300">
                                <x-ui.ip-link :ip="$router->ip_address" /><span class="text-slate-400">:{{ $router->api_port ?? 8728 }}</span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-1.5">
                                    <span class="material-symbols-outlined notranslate text-emerald-500" translate="no" style="font-size:16px">people</span>
                                    <span class="font-medium text-slate-700 dark:text-slate-300">{{ number_format($activeUsers[$router->id] ?? 0) }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    @php
                                        $isActive = in_array($router->status, ['active', 'online']);
                                        $isLive = $onlineStatus[$router->id] ?? $router->is_online;
                                        if (!$isLive && $router->last_seen_at && $router->last_seen_at->diffInMinutes(now()) <= 15) {
                                            $isLive = true;
                                        }
                                    @endphp
                                    @if($isActive)
                                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-medium uppercase tracking-wider bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Aktif
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-medium uppercase tracking-wider bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-400">
                                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span> Nonaktif
                                        </span>
                                    @endif

                                    @if($isActive)
                                        @if($isLive === true)
                                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-medium uppercase tracking-wider bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400" title="API Terhubung">
                                                <span class="material-symbols-outlined notranslate text-[12px]" translate="no">wifi</span> Terhubung
                                            </span>
                                        @elseif($isLive === false)
                                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-medium uppercase tracking-wider bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-400" title="API Terputus">
                                                <span class="material-symbols-outlined notranslate text-[12px]" translate="no">wifi_off</span> Terputus
                                            </span>
                                        @else
                                            <button wire:click="checkConnection({{ $router->id }})" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-medium uppercase tracking-wider bg-indigo-50 hover:bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-400 transition-colors" title="Klik untuk Cek & Sinkronkan">
                                                <span class="material-symbols-outlined notranslate text-[12px]" translate="no">refresh</span> Cek..
                                            </button>
                                        @endif
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-slate-500 dark:text-slate-400">
                                <span class="material-symbols-outlined notranslate text-5xl mb-3 text-slate-300 dark:text-slate-600 dark:text-slate-400" translate="no">router</span>
                                <p class="text-lg font-medium text-slate-900 dark:text-slate-100">Belum ada router</p>
                                <p class="text-sm mt-1">Silakan tambahkan router Mikrotik pertama Anda.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($routers->hasPages())
            <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/80">
                {{ $routers->links() }}
            </div>
        @endif
    </div>

    {{-- MODAL PROVISIONING SCRIPT (SINGLE INSTANCE) --}}
    @if($showProvisioningModal)
    <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <div class="fixed inset-0 bg-slate-900/80 transition-opacity backdrop-blur-sm" aria-hidden="true" wire:click="closeProvisioningModal"></div>
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
            <div class="inline-block align-bottom bg-white dark:bg-slate-800 rounded-2xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-2xl sm:w-full border border-slate-200 dark:border-slate-700">
                <div class="px-6 py-5 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/80 flex justify-between items-center">
                    <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2" id="modal-title">
                        <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:20px">terminal</span>
                        Skrip Auto Config MikroTik ({{ $scriptRouter?->name ?? 'Router' }})
                    </h3>
                    <button wire:click="closeProvisioningModal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer">
                        <span class="material-symbols-outlined notranslate text-[20px]" translate="no">close</span>
                    </button>
                </div>
                    <div class="p-4 space-y-4">
                        @include('livewire.isp.router.partials.provisioning-options')
                        <!-- Tab Selector -->
                    <div class="flex items-center gap-2 border-b border-slate-200 dark:border-slate-700 pb-2">
                        <button type="button" wire:click="$set('modalTab', 'oneline')" class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition-colors cursor-pointer {{ $modalTab === 'oneline' ? 'bg-indigo-600 text-white shadow-sm' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200' }}">
                            1. One-Line Fetch &amp; Import
                        </button>
                        <button type="button" wire:click="$set('modalTab', 'manual')" class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition-colors cursor-pointer {{ $modalTab === 'manual' ? 'bg-indigo-600 text-white shadow-sm' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200' }}">
                            2. Skrip Manual (Terminal WinBox)
                        </button>
                    </div>

                    @if($modalTab === 'oneline')
                    <div class="space-y-3">
                        <p class="text-xs text-slate-600 dark:text-slate-400 leading-relaxed">
                            Jalankan perintah ini di WinBox &gt; <strong>New Terminal</strong> pada router MikroTik Anda. Skrip ini akan secara otomatis mengunduh konfigurasi API dan Radius dari dsBilling dan menerapkannya ke router.
                        </p>
                        <div class="p-3 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 rounded-xl">
                            <p class="text-xs text-amber-700 dark:text-amber-400 font-medium flex items-center gap-1.5">
                                <span class="material-symbols-outlined notranslate text-[16px]" translate="no">warning</span>
                                Token ini hanya berlaku 1 kali dan kedaluwarsa dalam {{ $provisioningExpires }}.
                            </p>
                        </div>
                        <div class="relative bg-slate-950 rounded-xl p-4 border border-slate-800 shadow-inner group">
                            <div class="flex items-center gap-2 mb-2 border-b border-slate-800 pb-2">
                                <div class="w-2.5 h-2.5 rounded-full bg-rose-500"></div>
                                <div class="w-2.5 h-2.5 rounded-full bg-amber-500"></div>
                                <div class="w-2.5 h-2.5 rounded-full bg-emerald-500"></div>
                                <span class="text-slate-400 text-[11px] font-mono ml-2">RouterOS Terminal (One-Liner)</span>
                            </div>
                            <code id="oneLineCodeIndex" class="text-emerald-400 text-xs font-mono break-all whitespace-pre-wrap select-all">{{ $provisioningOneLiner ?: \App\Services\Provisioning\RouterProvisioningScriptGenerator::buildOneLineFetchCommand(url('/api/v1/provision/router'), (string) $provisioningToken) }}</code>
                            
                            <div x-data="{ copied: false }" class="absolute top-3 right-3 opacity-90 group-hover:opacity-100 transition-opacity">
                                <button type="button" 
                                        @click="window.copyToClipboard(document.getElementById('oneLineCodeIndex').innerText, 'Perintah provisioning berhasil disalin!'); copied = true; setTimeout(() => copied = false, 2500)" 
                                        :class="copied ? 'bg-emerald-600 text-white border-emerald-500' : 'bg-slate-800 hover:bg-slate-700 text-slate-200 border-slate-700'"
                                        class="px-3 py-1.5 border rounded-lg text-xs font-semibold flex items-center gap-1.5 shadow-sm cursor-pointer transition-all duration-200" title="Salin Perintah">
                                    <template x-if="!copied">
                                        <span class="flex items-center gap-1.5">
                                            <span class="material-symbols-outlined notranslate text-[16px]" translate="no">content_copy</span>
                                            Salin Perintah
                                        </span>
                                    </template>
                                    <template x-if="copied">
                                        <span class="flex items-center gap-1.5">
                                            <span class="material-symbols-outlined notranslate text-[16px]" translate="no">check</span>
                                            Tersalin!
                                        </span>
                                    </template>
                                </button>
                            </div>
                        </div>
                    </div>
                    @else
                    <div class="space-y-3">
                        <p class="text-xs text-slate-600 dark:text-slate-400 leading-relaxed">
                            Gunakan skrip manual di bawah jika router Anda belum memiliki akses internet atau DNS. Salin dan tempel langsung seluruh baris perintah berikut ke WinBox &gt; <strong>New Terminal</strong>.
                        </p>
                        <div class="relative bg-slate-950 rounded-xl p-4 border border-slate-800 shadow-inner group">
                            <div class="flex items-center justify-between text-[11px] text-slate-400 border-b border-slate-800 pb-2 mb-2">
                                <span>Perintah Terminal WinBox:</span>
                                <span class="text-indigo-400 font-semibold">{{ $scriptRouter?->name }}</span>
                            </div>
                            <pre id="scriptCodeIndex" class="text-emerald-400 text-xs font-mono whitespace-pre-wrap select-all overflow-x-auto max-h-60 leading-relaxed">{{ $provisioningRawScript }}</pre>
                            
                            <div x-data="{ copied: false }" class="absolute top-3 right-3 opacity-90 group-hover:opacity-100 transition-opacity">
                                <button type="button" 
                                        @click="window.copyToClipboard(document.getElementById('scriptCodeIndex').innerText, 'Skrip manual berhasil disalin!'); copied = true; setTimeout(() => copied = false, 2500)" 
                                        :class="copied ? 'bg-emerald-600 text-white border-emerald-500' : 'bg-slate-800 hover:bg-slate-700 text-slate-200 border-slate-700'"
                                        class="px-3 py-1.5 border rounded-lg text-xs font-semibold flex items-center gap-1.5 shadow-sm cursor-pointer transition-all duration-200">
                                    <template x-if="!copied">
                                        <span class="flex items-center gap-1.5">
                                            <span class="material-symbols-outlined notranslate text-[16px]" translate="no">content_copy</span>
                                            Salin Skrip
                                        </span>
                                    </template>
                                    <template x-if="copied">
                                        <span class="flex items-center gap-1.5">
                                            <span class="material-symbols-outlined notranslate text-[16px]" translate="no">check</span>
                                            Tersalin!
                                        </span>
                                    </template>
                                </button>
                            </div>
                        </div>
                    </div>
                    @endif
                </div>
                <div class="px-6 py-4 border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/80 flex justify-end">
                    <button type="button" wire:click="closeProvisioningModal" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold shadow-sm transition-colors cursor-pointer">
                        Selesai &amp; Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- Quick Action Modal Router --}}
    <x-quick-action-modal
        model="quickModalOpen"
        badge-code="activeItem.code"
        status-pill="activeItem.status_label"
        status-class="activeItem.status_class"
        title="activeItem.title"
        on-close="closeQuickModal()"
    >
        <div class="space-y-3">
            <div class="p-3 bg-slate-50 dark:bg-slate-900/60 rounded-lg border border-slate-200 dark:border-slate-800 text-xs space-y-1.5">
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">IP & Port API:</span>
                    <span class="font-mono text-slate-800 dark:text-slate-200" x-text="activeItem.ip"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Alamat WinBox:</span>
                    <span class="font-mono text-slate-800 dark:text-slate-200" x-text="activeItem.winbox"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Lokasi POP:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200" x-text="activeItem.location"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Total Sesi Aktif:</span>
                    <span class="font-bold text-emerald-600 dark:text-emerald-400"><span x-text="activeItem.active_users"></span> User</span>
                </div>
            </div>

            <div class="space-y-2">
                <button type="button" 
                        @click="$wire.checkConnection(activeItem.id); closeQuickModal()" 
                        class="w-full py-2.5 px-3 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-300 dark:border-indigo-800 rounded-lg transition flex items-center justify-center gap-2 cursor-pointer shadow-xs">
                    🔌 Test Koneksi & Live Sync
                </button>

                <button type="button" 
                        @click="$wire.generateProvisioningScript(activeItem.id); closeQuickModal()" 
                        class="w-full py-2.5 px-3 text-xs font-semibold text-purple-700 bg-purple-50 hover:bg-purple-100 border border-purple-200 dark:bg-purple-900/30 dark:text-purple-300 dark:border-purple-800 rounded-lg transition flex items-center justify-center gap-2 cursor-pointer shadow-xs">
                    📜 Skrip Auto Config MikroTik
                </button>
            </div>
        </div>

        <x-slot:utility>
            <a :href="activeItem.dashboard_url" class="text-blue-600 dark:text-blue-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                📊 Dashboard
            </a>
            <a :href="activeItem.edit_url" class="text-indigo-600 dark:text-indigo-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                ✏️ Edit
            </a>
        </x-slot:utility>

        <x-slot:destructive>
            <button type="button" 
                    @click="if(confirm('Yakin ingin menghapus router ini?')) { $wire.deleteRouter(activeItem.id); closeQuickModal(); }" 
                    class="text-red-600 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300 hover:underline font-medium cursor-pointer">
                🗑️ Hapus
            </button>
        </x-slot:destructive>
    </x-quick-action-modal>
</div>
