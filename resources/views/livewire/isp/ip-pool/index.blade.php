<div class="space-y-6 pb-10"
     x-data="{
        quickModalOpen: false,
        activeItem: {},
        openQuickModal(item) {
            this.activeItem = item;
            this.quickModalOpen = true;
        },
        closeQuickModal() {
            this.quickModalOpen = false;
            this.activeItem = {};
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
    @if(session('warning'))
        <div class="flex items-center gap-3 px-4 py-3 bg-amber-50 dark:bg-amber-900/30 border border-amber-200 dark:border-amber-700 rounded-xl text-amber-700 dark:text-amber-400 text-sm font-medium">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">warning</span>
            {{ session('warning') }}
        </div>
    @endif

    {{-- HEADER & TOOLBAR --}}
    <div class="sm:flex sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                <span class="material-symbols-outlined notranslate text-indigo-500" translate="no">lan</span>
                <span>IP Pool Management</span>
            </h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Manajemen IP Pool untuk PPPoE, Hotspot, dan Static IP dengan sinkronisasi MikroTik.</p>
        </div>
        <div class="mt-4 sm:mt-0 flex flex-wrap items-center gap-2">
            <button type="button" wire:click="syncAll" class="inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg shadow-sm transition-all whitespace-nowrap cursor-pointer" title="Sync All">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">sync</span>
                <span>Sync All</span>
            </button>
            <button type="button" wire:click="exportFromMikrotik" class="inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-slate-50 hover:bg-slate-100 dark:bg-slate-700/50 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-700 dark:text-slate-200 text-sm font-medium rounded-lg shadow-sm transition-all whitespace-nowrap cursor-pointer" title="Import dari MikroTik">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">cloud_download</span>
                <span>Import</span>
            </button>
            <button type="button" wire:click="bulkExport" class="inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-slate-50 hover:bg-slate-100 dark:bg-slate-700/50 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-700 dark:text-slate-200 text-sm font-medium rounded-lg shadow-sm transition-all whitespace-nowrap cursor-pointer" title="Export CSV">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">download</span>
                <span>Export</span>
            </button>
            <a href="{{ route('isp.ip-pools.create') }}" class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg shadow-sm transition-all whitespace-nowrap">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">add</span>
                <span>Tambah IP Pool</span>
            </a>
            <select wire:model.live="perPage" class="pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                <option value="10">10 / hal</option>
                <option value="25">25 / hal</option>
                <option value="50">50 / hal</option>
                <option value="100">100 / hal</option>
                <option value="All">Semua</option>
            </select>
        </div>
    </div>

    {{-- STATS CARDS --}}
    @if(!empty($summary))
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="bg-white dark:bg-slate-800 p-3.5 rounded-xl border border-slate-200 dark:border-slate-700 shadow-xs">
            <span class="text-xs text-slate-500 dark:text-slate-400">Total Pool</span>
            <div class="text-lg font-bold text-slate-800 dark:text-slate-100 mt-0.5">{{ $summary['total'] ?? 0 }}</div>
        </div>
        <div class="bg-white dark:bg-slate-800 p-3.5 rounded-xl border border-slate-200 dark:border-slate-700 shadow-xs">
            <span class="text-xs text-slate-500 dark:text-slate-400">Pool Aktif</span>
            <div class="text-lg font-bold text-emerald-600 dark:text-emerald-400 mt-0.5">{{ $summary['active'] ?? 0 }}</div>
        </div>
        <div class="bg-white dark:bg-slate-800 p-3.5 rounded-xl border border-slate-200 dark:border-slate-700 shadow-xs">
            <span class="text-xs text-slate-500 dark:text-slate-400">IP Terpakai</span>
            <div class="text-lg font-bold text-indigo-600 dark:text-indigo-400 mt-0.5">{{ $summary['used'] ?? 0 }}</div>
        </div>
        <div class="bg-white dark:bg-slate-800 p-3.5 rounded-xl border border-slate-200 dark:border-slate-700 shadow-xs">
            <span class="text-xs text-slate-500 dark:text-slate-400">IP Bebas</span>
            <div class="text-lg font-bold text-slate-600 dark:text-slate-300 mt-0.5">{{ $summary['free'] ?? 0 }}</div>
        </div>
    </div>
    @endif

    {{-- FILTERS --}}
    <div class="bg-white dark:bg-slate-800 p-3 sm:p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1">Pencarian</label>
                <div class="relative">
                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">search</span>
                    </span>
                    <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari IP, nama, gateway..."
                           class="w-full pl-9 pr-3 py-2 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1">Status</label>
                <select wire:model.live="filters.status" class="w-full pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                    <option value="">Semua Status</option>
                    <option value="active">Aktif</option>
                    <option value="inactive">Non Aktif</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1">Tipe</label>
                <select wire:model.live="filters.type" class="w-full pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                    <option value="">Semua Tipe</option>
                    <option value="ppp">PPPoE / IP Range</option>
                    <option value="hotspot">Group Only</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400 mb-1">POP / Lokasi</label>
                <div class="flex gap-2">
                    <select wire:model.live="filters.pop_id" class="w-full pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                        <option value="">Semua POP</option>
                        @foreach($pops as $pop)
                            <option value="{{ $pop->id }}">{{ $pop->name }}</option>
                        @endforeach
                    </select>
                    <button type="button" wire:click="resetFilters" title="Reset Filter"
                            class="inline-flex items-center justify-center px-3 py-2 bg-red-50 dark:bg-red-900/30 hover:bg-red-100 dark:hover:bg-red-900/50 text-red-600 dark:text-red-400 rounded-lg text-sm font-medium transition-colors cursor-pointer whitespace-nowrap">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">filter_alt_off</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- BULK ACTIONS BANNER --}}
    @if(count($selectedIds) > 0)
        <div class="flex flex-wrap items-center justify-between gap-2 p-3 bg-indigo-50 dark:bg-indigo-900/30 border border-indigo-200 dark:border-indigo-800 rounded-xl">
            <span class="text-sm text-indigo-800 dark:text-indigo-300 font-semibold">{{ count($selectedIds) }} item dipilih</span>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" wire:click="bulkSync" class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg transition-colors shadow-sm cursor-pointer">Sync</button>
                <button type="button" wire:click="bulkEnable" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-lg transition-colors shadow-sm cursor-pointer">Aktifkan</button>
                <button type="button" wire:click="bulkDisable" class="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold rounded-lg transition-colors shadow-sm cursor-pointer">Nonaktifkan</button>
                <button type="button" wire:click="bulkExport" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 text-xs font-semibold rounded-lg transition-colors cursor-pointer">Export</button>
                <button type="button" wire:click="bulkDelete" wire:confirm="Yakin ingin menghapus {{ count($selectedIds) }} IP Pool terpilih?" class="px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-lg transition-colors shadow-sm cursor-pointer">Hapus Terpilih</button>
            </div>
        </div>
    @endif

    {{-- DATA TABLE CARD --}}
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700 text-left text-sm text-slate-600 dark:text-slate-300">
                <thead class="bg-slate-50/80 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700">
                    <tr class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        <th scope="col" class="px-4 py-3 w-10 text-left">
                            <input type="checkbox" wire:model.live="selectAll" class="w-4 h-4 text-indigo-600 border-slate-300 dark:border-slate-600 rounded focus:ring-indigo-500 dark:bg-slate-900" />
                        </th>
                        <th scope="col" class="w-[95px] px-2 py-3 text-center whitespace-nowrap">Aksi</th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">Status</th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap cursor-pointer hover:text-slate-700 dark:hover:text-slate-200" wire:click="sortBy('name')">
                            Nama / Code
                            @if($sortField === 'name') <span class="text-xs">{{ $sortDirection === 'asc' ? '↑' : '↓' }}</span> @endif
                        </th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap cursor-pointer hover:text-slate-700 dark:hover:text-slate-200" wire:click="sortBy('network')">
                            Network
                            @if($sortField === 'network') <span class="text-xs">{{ $sortDirection === 'asc' ? '↑' : '↓' }}</span> @endif
                        </th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">IP Range</th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">Gateway</th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">POP</th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">IP Usage</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-700 bg-white dark:bg-slate-800">
                    @forelse($ipPools as $pool)
                        <tr wire:key="pool-{{ $pool->id }}" class="hover:bg-slate-50 dark:hover:bg-slate-700/50 transition-colors">
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <input type="checkbox" wire:model.live="selectedIds" value="{{ (string)$pool->id }}" class="w-4 h-4 text-indigo-600 border-slate-300 dark:border-slate-600 rounded focus:ring-indigo-500 dark:bg-slate-900" />
                            </td>
                            <td class="w-[95px] px-2 py-3.5 whitespace-nowrap text-center">
                                <button type="button" 
                                        @click="openQuickModal({
                                            id: {{ $pool->id }},
                                            code: '{{ addslashes($pool->code) }}',
                                            title: '{{ addslashes($pool->name) }}',
                                            network: '{{ addslashes($pool->network ?? '-') }}{{ $pool->netmask ? '/' . (long2ip(ip2long($pool->netmask)) ? substr_count(decbin(ip2long($pool->netmask)), '1') : '24') : '' }}',
                                            range: '{{ addslashes($pool->start_ip && $pool->end_ip ? $pool->start_ip . ' - ' . $pool->end_ip : 'Group Only') }}',
                                            gateway: '{{ addslashes($pool->gateway ?? '-') }}',
                                            pop: '{{ addslashes(optional($pool->pop)->name ?? '-') }}',
                                            usage: '{{ $pool->total_ips > 0 ? $pool->used_ips . ' / ' . $pool->total_ips . ' (' . min(100, round(($pool->used_ips / $pool->total_ips) * 100)) . '%)' : '0' }}',
                                            status: '{{ $pool->status }}',
                                            status_label: '{{ $pool->status === 'active' ? 'Aktif' : 'Nonaktif' }}',
                                            status_class: '{{ $pool->status === 'active' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-400' }}',
                                            status_dot_class: '{{ $pool->status === 'active' ? 'bg-emerald-500' : 'bg-slate-400' }}',
                                            detail_url: '{{ route('isp.ip-pools.show', $pool->id) }}',
                                            edit_url: '{{ route('isp.ip-pools.edit', $pool->id) }}'
                                        })"
                                        class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                    ⚡ Kelola
                                </button>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class="px-2.5 py-1 inline-flex items-center gap-1.5 text-xs font-semibold rounded-full {{ $pool->status === 'active' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-400' }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $pool->status === 'active' ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                    {{ $pool->status === 'active' ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <a href="{{ route('isp.ip-pools.show', $pool->id) }}" class="font-semibold text-slate-800 dark:text-slate-100 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors block">
                                    {{ $pool->name }}
                                </a>
                                <div class="text-xs text-slate-500 dark:text-slate-400 font-mono">{{ $pool->code }}</div>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap font-mono text-sm text-slate-700 dark:text-slate-200">
                                {{ $pool->network ?? '-' }}
                                @if($pool->netmask)<span class="text-slate-500 dark:text-slate-400">/{{ long2ip(ip2long($pool->netmask)) ? substr_count(decbin(ip2long($pool->netmask)), '1') : '24' }}</span>@endif
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap font-mono text-xs text-slate-700 dark:text-slate-200">
                                @if($pool->start_ip && $pool->end_ip)
                                    <div>{{ $pool->start_ip }}</div>
                                    <div class="text-slate-500 dark:text-slate-400">s/d {{ $pool->end_ip }}</div>
                                @else
                                    <span class="text-slate-400">Group Only</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap font-mono text-sm text-slate-700 dark:text-slate-200">
                                {{ $pool->gateway ?? '-' }}
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap text-sm">
                                @if($pool->pop)
                                    <div class="text-slate-700 dark:text-slate-200 font-medium">{{ optional($pool->pop)->name }}</div>
                                    @if(optional($pool->pop)->router)
                                        <div class="text-xs text-slate-500 dark:text-slate-400">{{ optional(optional($pool->pop)->router)->name }}</div>
                                    @endif
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                @if($pool->total_ips > 0)
                                    <div class="flex items-center gap-2">
                                        <div class="w-24 bg-slate-200 dark:bg-slate-700 rounded-full h-2 overflow-hidden">
                                            <div class="bg-indigo-600 h-2 rounded-full" style="width: {{ min(100, round(($pool->used_ips / $pool->total_ips) * 100)) }}%"></div>
                                        </div>
                                        <span class="text-xs font-medium text-slate-700 dark:text-slate-200">{{ $pool->used_ips }}/{{ $pool->total_ips }}</span>
                                    </div>
                                @else
                                    <span class="text-slate-400 text-xs">0</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-6 py-14 text-center">
                                <div class="flex flex-col items-center justify-center">
                                    <div class="w-14 h-14 bg-slate-100 dark:bg-slate-700/60 rounded-full flex items-center justify-center mb-3">
                                        <span class="material-symbols-outlined notranslate text-slate-400" translate="no" style="font-size:28px">lan</span>
                                    </div>
                                    <h3 class="text-base font-semibold text-slate-800 dark:text-slate-100 mb-1">Belum ada IP Pool</h3>
                                    <p class="text-sm text-slate-500 dark:text-slate-400 mb-4">Buat IP Pool pertama atau import dari MikroTik Router.</p>
                                    <div class="flex items-center justify-center gap-2">
                                        <button type="button" wire:click="exportFromMikrotik" class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 text-sm font-medium rounded-lg transition-colors cursor-pointer">
                                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">cloud_download</span>
                                            <span>Import dari Router</span>
                                        </button>
                                        <a href="{{ route('isp.ip-pools.create') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg shadow-sm transition-colors">
                                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">add</span>
                                            <span>Tambah IP Pool</span>
                                        </a>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if(method_exists($ipPools, 'hasPages') && $ipPools->hasPages())
            <div class="bg-white dark:bg-slate-800 px-4 py-3 border-t border-slate-200 dark:border-slate-700">
                {{ $ipPools->links() }}
            </div>
        @endif
    </div>

    {{-- Quick Action Modal IP Pool --}}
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
                    <span class="text-slate-500 dark:text-slate-400">Network / CIDR:</span>
                    <span class="font-mono font-bold text-slate-800 dark:text-slate-200" x-text="activeItem.network"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Range IP:</span>
                    <span class="font-mono text-slate-800 dark:text-slate-200" x-text="activeItem.range"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Gateway:</span>
                    <span class="font-mono text-slate-800 dark:text-slate-200" x-text="activeItem.gateway"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">POP / Router:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200" x-text="activeItem.pop"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">IP Usage:</span>
                    <span class="font-mono font-semibold text-indigo-600 dark:text-indigo-400" x-text="activeItem.usage"></span>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-2">
                <button type="button" 
                        @click="$wire.toggleStatus(activeItem.id); closeQuickModal()" 
                        class="py-2.5 px-3 text-xs font-semibold rounded-lg transition flex items-center justify-center gap-1.5 cursor-pointer shadow-xs"
                        :class="activeItem.status === 'active' ? 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800 hover:bg-amber-100' : 'bg-emerald-600 hover:bg-emerald-700 text-white'">
                    <span x-text="activeItem.status === 'active' ? '⏸️ Nonaktifkan' : '▶️ Aktifkan'"></span>
                </button>
                <button type="button" 
                        @click="$wire.syncToMikrotik(activeItem.id); closeQuickModal()" 
                        class="py-2.5 px-3 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg transition flex items-center justify-center gap-1.5 cursor-pointer shadow-xs">
                    🔄 Sync MikroTik
                </button>
            </div>
        </div>

        <x-slot:utility>
            <a :href="activeItem.detail_url" class="text-blue-600 dark:text-blue-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                👁️ Detail Pool
            </a>
            <a :href="activeItem.edit_url" class="text-indigo-600 dark:text-indigo-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                ✏️ Edit Pool
            </a>
        </x-slot:utility>

        <x-slot:destructive>
            <button type="button" 
                    @click="if(confirm('Yakin ingin menghapus IP Pool ini?')) { $wire.delete(activeItem.id); closeQuickModal(); }" 
                    class="text-red-600 hover:text-red-700 hover:underline font-medium cursor-pointer">
                🗑️ Hapus
            </button>
        </x-slot:destructive>
    </x-quick-action-modal>
</div>
