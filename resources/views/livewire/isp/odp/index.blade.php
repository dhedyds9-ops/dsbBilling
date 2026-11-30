@section('page_title')
    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:24px">share</span>
    <span class="text-lg">Data ODP</span>
@endsection

<div x-data="{
    quickModalOpen: false,
    activeItem: {},
    openQuickModal(item) { this.activeItem = item; this.quickModalOpen = true; },
    closeQuickModal() { this.quickModalOpen = false; this.activeItem = {}; }
}" class="space-y-5 pb-10">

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
    @if(session('info'))
        <div class="flex items-center gap-3 px-4 py-3 bg-blue-50 dark:bg-blue-900/30 border border-blue-200 dark:border-blue-700 rounded-xl text-blue-700 dark:text-blue-400 text-sm font-medium">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">info</span>
            {{ session('info') }}
        </div>
    @endif

    {{-- TOOLBAR & FILTER --}}
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 bg-white dark:bg-slate-800 p-3 sm:p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm">
        <div class="flex flex-wrap items-center gap-2 w-full lg:w-auto shrink-0">
            <a href="{{ route('isp.odps.create') }}" class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg shadow-sm shadow-indigo-200 dark:shadow-none transition-all whitespace-nowrap">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">add</span>
                <span>Tambah ODP</span>
            </a>
            <button type="button" wire:click="export" class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 bg-slate-50 hover:bg-slate-100 dark:bg-slate-700/50 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-700 dark:text-slate-300 text-sm font-medium rounded-lg shadow-sm transition-all whitespace-nowrap cursor-pointer">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">download</span>
                <span>Export</span>
            </button>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center gap-2.5 w-full lg:w-auto">
            <div class="relative w-full sm:w-60">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">search</span>
                </span>
                <input type="text" wire:model.live.debounce.300ms="search"
                       placeholder="Cari kode, nama, kecamatan..."
                       class="w-full pl-9 pr-4 py-2 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all">
            </div>
            <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 w-full sm:w-auto">
                <select wire:model.live="filters.status"
                        class="w-full sm:w-auto pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                    <option value="">Semua Status</option>
                    <option value="active">Aktif</option>
                    <option value="inactive">Nonaktif</option>
                </select>
                <select wire:model.live="perPage"
                        class="w-full sm:w-auto pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                    <option value="10">10 / hal</option>
                    <option value="25">25 / hal</option>
                    <option value="50">50 / hal</option>
                    <option value="100">100 / hal</option>
                </select>
                <label class="col-span-2 sm:col-auto inline-flex items-center justify-center gap-2 px-3 py-2 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 cursor-pointer whitespace-nowrap">
                    <input type="checkbox" wire:model.live="showTrashed" class="w-4 h-4 text-indigo-600 border-slate-300 dark:border-slate-600 rounded focus:ring-indigo-500 dark:bg-slate-800" />
                    <span>Sampah</span>
                </label>
                @if($search || ($filters['status'] ?? '') || $showTrashed)
                    <button type="button" wire:click="resetFilters"
                            title="Reset Filter"
                            class="col-span-2 sm:col-auto inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-red-50 dark:bg-red-900/30 hover:bg-red-100 dark:hover:bg-red-900/50 text-red-600 dark:text-red-400 rounded-lg text-sm font-medium transition-colors cursor-pointer whitespace-nowrap">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">filter_alt_off</span>
                        <span>Reset</span>
                    </button>
                @endif
            </div>
        </div>
    </div>

    {{-- BULK ACTION BANNER --}}
    @if(!empty($selectedOdps))
        <div class="flex flex-wrap items-center justify-between gap-2 p-3 bg-indigo-50 dark:bg-indigo-900/30 border border-indigo-200 dark:border-indigo-800 rounded-xl">
            <span class="text-sm text-indigo-800 dark:text-indigo-300 font-semibold">{{ count($selectedOdps) }} ODP dipilih</span>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" wire:click="bulkActivate" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-lg transition-colors shadow-sm cursor-pointer">Aktifkan</button>
                <button type="button" wire:click="bulkDeactivate" class="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold rounded-lg transition-colors shadow-sm cursor-pointer">Nonaktifkan</button>
                <button type="button" wire:click="bulkDelete" wire:confirm="Yakin ingin menghapus ODP terpilih?" class="px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-lg transition-colors shadow-sm cursor-pointer">Hapus Terpilih</button>
            </div>
        </div>
    @endif

    {{-- DATA TABLE --}}
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50/80 dark:bg-slate-800/80">
                    <tr class="border-b border-slate-200 dark:border-slate-700 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        <th scope="col" class="px-4 py-3 text-left w-10">
                            <input type="checkbox" wire:model.live="selectAll" class="w-4 h-4 text-indigo-600 border-slate-300 dark:border-slate-600 rounded focus:ring-indigo-500 dark:bg-slate-900" />
                        </th>
                        <th scope="col" class="w-[95px] px-2 py-3 text-center whitespace-nowrap">Aksi</th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">Status</th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">Kode & Nama ODP</th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">ODC Induk</th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">Cabang / Wilayah</th>
                        <th scope="col" class="px-4 py-3 text-center whitespace-nowrap">Port</th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">Alamat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-700 bg-white dark:bg-slate-800">
                    @forelse($odps as $odp)
                        <tr wire:key="odp-{{ $odp->id }}" class="hover:bg-slate-50 dark:hover:bg-slate-700/50 transition-colors @if($odp->trashed()) bg-red-50/60 dark:bg-red-900/20 @endif">
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <input type="checkbox" wire:model.live="selectedOdps" value="{{ $odp->id }}" class="w-4 h-4 text-indigo-600 border-slate-300 dark:border-slate-600 rounded focus:ring-indigo-500 dark:bg-slate-900" @if($odp->trashed()) disabled @endif />
                            </td>
                            <td class="w-[95px] px-2 py-3.5 whitespace-nowrap text-center">
                                <button type="button" 
                                        @click="openQuickModal({
                                            id: {{ $odp->id }},
                                            code: '{{ addslashes($odp->code) }}',
                                            title: '{{ addslashes($odp->name) }}',
                                            parent_odc: '{{ addslashes($odp->odc?->name ?? $odp->parent?->name ?? '-') }}',
                                            branch: '{{ addslashes($odp->branch?->name ?? 'Global') }}',
                                            port_count: '{{ $odp->port_count ?? '-' }}',
                                            address: '{{ addslashes($odp->address ?? '-') }}',
                                            is_trashed: {{ $odp->trashed() ? 'true' : 'false' }},
                                            status: '{{ $odp->status }}',
                                            status_label: '{{ $odp->trashed() ? 'Dihapus' : ($odp->status === 'active' ? 'Aktif' : 'Nonaktif') }}',
                                            status_badge_class: '{{ $odp->trashed() ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-400' : ($odp->status === 'active' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-400') }}',
                                            status_class: '{{ $odp->trashed() ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-400' : ($odp->status === 'active' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-400') }}',
                                            status_dot_class: '{{ $odp->trashed() ? 'bg-red-500' : ($odp->status === 'active' ? 'bg-emerald-500' : 'bg-slate-400') }}',
                                            detail_url: '{{ route('isp.odps.show', $odp->id) }}',
                                            edit_url: '{{ route('isp.odps.edit', $odp->id) }}'
                                        })"
                                        class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                    ⚡ Kelola
                                </button>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                @if($odp->trashed())
                                    <span class="px-2.5 py-1 inline-flex items-center gap-1.5 text-xs font-semibold rounded-full bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-400">
                                        <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>
                                        Dihapus
                                    </span>
                                @else
                                    <span class="px-2.5 py-1 inline-flex items-center gap-1.5 text-xs font-semibold rounded-full {{ $odp->status === 'active' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-400' }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $odp->status === 'active' ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                        {{ $odp->status === 'active' ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <div class="text-sm font-semibold text-slate-800 dark:text-slate-100">
                                    <a href="{{ route('isp.odps.show', $odp->id) }}" class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">
                                        {{ $odp->name }}
                                    </a>
                                </div>
                                <div class="text-xs font-mono text-slate-500 dark:text-slate-400 mt-0.5">{{ $odp->code }}</div>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                @if($odp->parent)
                                    <div class="text-sm font-medium text-amber-600 dark:text-amber-400 flex items-center gap-1">
                                        <span class="material-symbols-outlined notranslate text-xs">subdirectory_arrow_right</span>
                                        Cascade: {{ $odp->parent->name }}
                                    </div>
                                    <div class="text-xs text-slate-400">ODC: {{ $odp->odc?->name ?? '-' }}</div>
                                @else
                                    <div class="text-sm font-medium text-slate-700 dark:text-slate-200">{{ $odp->odc?->name ?? '-' }}</div>
                                    @if($odp->odc?->code)
                                        <div class="text-xs font-mono text-slate-400">{{ $odp->odc->code }}</div>
                                    @endif
                                @endif
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                @if($odp->branch)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-xs font-medium bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300">
                                        {{ $odp->branch->name }}
                                    </span>
                                @else
                                    <span class="text-xs text-slate-400">Global</span>
                                @endif
                                @if($odp->district || $odp->village)
                                    <div class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                        {{ collect([$odp->village, $odp->district])->filter()->implode(', ') }}
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap text-center">
                                <span class="text-sm font-mono text-slate-700 dark:text-slate-300">{{ $odp->port_count ?? '-' }}</span>
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="text-sm text-slate-600 dark:text-slate-400 truncate max-w-[220px]" title="{{ $odp->address }}">{{ $odp->address ?: '-' }}</div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-14 text-center">
                                <div class="flex flex-col items-center justify-center">
                                    <div class="w-14 h-14 bg-slate-100 dark:bg-slate-700/60 rounded-full flex items-center justify-center mb-3">
                                        <span class="material-symbols-outlined notranslate text-slate-400" translate="no" style="font-size:28px">share</span>
                                    </div>
                                    <h3 class="text-base font-semibold text-slate-800 dark:text-slate-100 mb-1">Belum ada data ODP</h3>
                                    <p class="text-sm text-slate-500 dark:text-slate-400 mb-4">Silakan tambahkan Optical Distribution Point pertama Anda.</p>
                                    <a href="{{ route('isp.odps.create') }}" class="inline-flex items-center gap-1.5 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg shadow-sm transition-colors">
                                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">add</span>
                                        <span>Tambah ODP</span>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if(method_exists($odps, 'hasPages') && $odps->hasPages())
            <div class="bg-white dark:bg-slate-800 px-4 py-3 border-t border-slate-200 dark:border-slate-700">
                {{ $odps->links() }}
            </div>
        @endif
    </div>

    {{-- Quick Action Modal ODP --}}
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
                    <span class="text-slate-500 dark:text-slate-400">ODC Induk:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200" x-text="activeItem.parent_odc"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Cabang / Wilayah:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200" x-text="activeItem.branch"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Kapasitas Port:</span>
                    <span class="font-mono font-bold text-indigo-600 dark:text-indigo-400" x-text="activeItem.port_count + ' Port'"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Alamat:</span>
                    <span class="font-medium text-slate-700 dark:text-slate-300 truncate max-w-[200px]" x-text="activeItem.address"></span>
                </div>
            </div>

            <div class="space-y-2">
                <button type="button" 
                        x-show="activeItem.is_trashed"
                        @click="$wire.restore(activeItem.id); closeQuickModal()" 
                        class="w-full py-2.5 px-3 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg transition flex items-center justify-center gap-2 cursor-pointer shadow-xs">
                    ♻️ Pulihkan ODP Ini
                </button>
            </div>
        </div>

        <x-slot:utility>
            <a x-show="!activeItem.is_trashed" :href="activeItem.detail_url" class="text-blue-600 dark:text-blue-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                👁️ Detail ODP
            </a>
            <a x-show="!activeItem.is_trashed" :href="activeItem.edit_url" class="text-indigo-600 dark:text-indigo-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                ✏️ Edit ODP
            </a>
        </x-slot:utility>

        <x-slot:destructive>
            <button type="button" 
                    x-show="!activeItem.is_trashed"
                    @click="if(confirm('Yakin ingin menghapus ODP ini?')) { $wire.delete(activeItem.id); closeQuickModal(); }" 
                    class="text-red-600 hover:text-red-700 hover:underline font-medium cursor-pointer">
                🗑️ Hapus
            </button>
        </x-slot:destructive>
    </x-quick-action-modal>
</div>
