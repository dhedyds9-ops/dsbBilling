@section('page_title')
    <div class="flex items-center gap-3">
        <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:24px">inventory_2</span>
        <span class="text-lg">Profil Paket Internet</span>
    </div>
@endsection

<div x-data="{
    quickModalOpen: false,
    activeItem: {},
    openQuickModal(item) { this.activeItem = item; this.quickModalOpen = true; },
    closeQuickModal() { this.quickModalOpen = false; this.activeItem = {}; }
}" class="space-y-5 pb-10">
    {{-- Flash Messages --}}
    @if(session()->has('success'))
        <div class="mb-3 px-4 py-3 bg-emerald-50 dark:bg-emerald-900/30 border border-emerald-200 dark:border-emerald-700 text-emerald-800 dark:text-emerald-300 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session()->has('error'))
        <div class="mb-3 px-4 py-3 bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-700 text-red-800 dark:text-red-300 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900 dark:text-slate-100">Paket Internet</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Kelola seluruh paket layanan internet</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('isp.service-profiles.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded-xl transition-colors text-sm font-medium shadow-sm">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Tambah Paket
            </a>
        </div>
    </div>

    {{-- Bulk Action Bar --}}
    @if(!empty($selectedPackages))
        <div class="mb-3 px-4 py-3 bg-primary-50 dark:bg-primary-900/30 border border-primary-200 dark:border-primary-700 rounded-xl flex flex-wrap items-center gap-3">
            <span class="px-2.5 py-1 bg-primary-100 dark:bg-primary-800 text-primary-800 dark:text-primary-200 rounded-full text-sm font-medium">
                {{ count($selectedPackages) }} Paket Dipilih
            </span>
            <button wire:click="$set('selectedPackages', [])" class="text-sm text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:text-slate-300 dark:hover:text-slate-200">
                Batal
            </button>
            <div class="flex items-center gap-2 ml-auto">
                <button wire:click="confirmBulkActivate" wire:loading.attr="disabled" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg> Aktifkan
                </button>
                <button wire:click="confirmBulkDeactivate" wire:loading.attr="disabled" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm bg-amber-500 text-white rounded-lg hover:bg-amber-600 transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 9v6m4-6v6m7-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg> Nonaktifkan
                </button>
                <button wire:click="confirmBulkDelete" wire:loading.attr="disabled" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg> Hapus
                </button>
            </div>
        </div>
    @endif

    {{-- TOOLBAR --}}
    <div class="flex flex-col lg:flex-row gap-3 items-stretch lg:items-center justify-between bg-white dark:bg-slate-800 p-3 sm:p-4 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 mb-4">
        {{-- Search --}}
        <div class="relative w-full lg:w-72">
            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </span>
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari nama paket atau bandwidth..." class="w-full pl-9 pr-4 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-primary-500 transition-all dark:bg-slate-900 dark:text-slate-100">
        </div>

        {{-- Filters --}}
        <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 w-full lg:w-auto">
            <select wire:model.live="filters.service_type" class="w-full sm:w-auto bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-sm rounded-lg focus:ring-primary-500 focus:border-primary-500 block pl-3 pr-8 py-2 dark:bg-slate-900 dark:text-slate-100">
                <option value="">Semua Jenis</option>
                <option value="pppoe">PPPoE</option>
                <option value="hotspot">Hotspot</option>
                <option value="voucher">Voucher</option>
            </select>
            <select wire:model.live="filters.status" class="w-full sm:w-auto bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-sm rounded-lg focus:ring-primary-500 focus:border-primary-500 block pl-3 pr-8 py-2 dark:bg-slate-900 dark:text-slate-100">
                <option value="">Semua Status</option>
                <option value="active">Aktif</option>
                <option value="inactive">Nonaktif</option>
            </select>
            @php $isAdministrator = auth()->user()->hasRole('administrator') ?? false; @endphp
            @if($isAdministrator)
                <select wire:model.live="filters.owner_id" class="w-full sm:w-auto bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-sm rounded-lg focus:ring-primary-500 focus:border-primary-500 block pl-3 pr-8 py-2 dark:bg-slate-900 dark:text-slate-100">
                    <option value="">Semua Owner</option>
                    @foreach($owners ?? [] as $user)
                        <option value="{{ $user->id }}">{{ $user->name }}</option>
                    @endforeach
                </select>
            @endif
            <select wire:model.live="perPage" class="w-full sm:w-auto bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-sm rounded-lg focus:ring-primary-500 focus:border-primary-500 block pl-3 pr-8 py-2 dark:bg-slate-900 dark:text-slate-100">
                <option value="10">10 Baris</option>
                <option value="25">25 Baris</option>
                <option value="50">50 Baris</option>
                <option value="100">100 Baris</option>
            </select>
            <button wire:click="resetFilters" title="Reset Filter" class="col-span-2 sm:col-auto inline-flex items-center justify-center p-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:text-slate-300 dark:hover:text-slate-200 hover:bg-slate-100 dark:bg-slate-800 dark:hover:bg-slate-700 rounded-lg transition-colors">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                <span class="sm:hidden text-xs font-medium ml-1.5">Reset Filter</span>
            </button>
        </div>
    </div>

    {{-- TABLE --}}
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm overflow-hidden overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead>
                <tr class="border-b border-slate-200 dark:border-slate-700 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 bg-slate-50 dark:bg-slate-900/80">
                    <th class="px-4 py-3 font-semibold w-10 text-center">
                        <input type="checkbox" wire:model.live="selectAll" class="w-4 h-4 text-primary-600 border-slate-300 dark:border-slate-600 rounded dark:bg-slate-900 dark:text-slate-100">
                    </th>
                    <th class="w-[95px] px-2 py-3 font-semibold whitespace-nowrap text-center">Aksi</th>
                    <th class="px-4 py-3 font-semibold whitespace-nowrap">Status</th>
                    <th class="px-4 py-3 font-semibold whitespace-nowrap">Nama Paket</th>
                    <th class="px-4 py-3 font-semibold whitespace-nowrap">Jenis</th>
                    <th class="px-4 py-3 font-semibold whitespace-nowrap">Bandwidth</th>
                    <th class="px-4 py-3 font-semibold whitespace-nowrap">Tipe</th>
                    <th class="px-4 py-3 font-semibold whitespace-nowrap text-center">Shared</th>
                    @if($isAdministrator)
                        <th class="px-4 py-3 font-semibold whitespace-nowrap text-right">Harga Reseller</th>
                    @endif
                    <th class="px-4 py-3 font-semibold whitespace-nowrap text-right">Harga Jual</th>
                    @if($isAdministrator)
                        <th class="px-4 py-3 font-semibold whitespace-nowrap text-right">Komisi Reseller</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">Owner</th>
                    @endif
                    <th class="px-4 py-3 font-semibold whitespace-nowrap text-center">Landing & Login</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                @forelse($profiles as $profile)
                    <tr wire:key="{{ $profile->id }}" class="hover:bg-slate-50 dark:hover:bg-slate-800/50 transition-colors {{ $profile->trashed() ? 'bg-red-50 dark:bg-red-900/10 opacity-75' : '' }}">
                        <td class="px-4 py-3 text-center">
                            <input type="checkbox" wire:model.live="selectedPackages" value="{{ $profile->id }}" class="w-4 h-4 text-primary-600 border-slate-300 dark:border-slate-600 rounded" @disabled($profile->trashed())>
                        </td>
                        <td class="w-[95px] px-2 py-3 text-center whitespace-nowrap">
                            <button type="button" 
                                    @click="openQuickModal({
                                        id: {{ $profile->id }},
                                        code: '{{ addslashes($profile->code ?? 'PKG-'.$profile->id) }}',
                                        title: '{{ addslashes($profile->name) }}',
                                        service_type: '{{ strtoupper($profile->service_type ?? 'PPPOE') }}',
                                        bandwidth: '{{ ($profile->download_speed ?? 0) }} Mbps / {{ ($profile->upload_speed ?? 0) }} Mbps',
                                        harga_jual: '{{ 'Rp ' . number_format($profile->base_price ?? 0, 0, ',', '.') }}',
                                        harga_reseller: '{{ 'Rp ' . number_format($profile->reseller_price ?? 0, 0, ',', '.') }}',
                                        is_trashed: {{ $profile->trashed() ? 'true' : 'false' }},
                                        status: '{{ $profile->status }}',
                                        status_label: '{{ $profile->trashed() ? 'Dihapus' : ($profile->status === 'active' ? 'Aktif' : 'Nonaktif') }}',
                                        status_badge_class: '{{ $profile->trashed() ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-400' : ($profile->status === 'active' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-400') }}',
                                        status_class: '{{ $profile->trashed() ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-400' : ($profile->status === 'active' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-400') }}',
                                        status_dot_class: '{{ $profile->trashed() ? 'bg-red-500' : ($profile->status === 'active' ? 'bg-emerald-500' : 'bg-slate-400') }}',
                                        edit_url: '{{ route('isp.service-profiles.edit', $profile->id) }}'
                                    })"
                                    class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                ⚡ Kelola
                            </button>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            @if($profile->trashed())
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 dark:bg-red-900/40 text-red-700 dark:text-red-400">Dihapus</span>
                            @elseif($profile->status === 'active')
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-400">Aktif</span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-400">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-medium text-slate-900 dark:text-slate-100">{{ $profile->name }}</div>
                            @if($profile->description)
                                <div class="text-xs text-slate-400 truncate max-w-40">{{ $profile->description }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            @if(strtolower($profile->service_type) === 'hotspot')
                                <span class="inline-flex items-center px-2 py-1 rounded-md text-[10px] font-bold tracking-wide bg-orange-100 text-orange-700 dark:bg-orange-900/30 dark:text-orange-400 uppercase">HOTSPOT</span>
                            @elseif(strtolower($profile->service_type) === 'pppoe')
                                <span class="inline-flex items-center px-2 py-1 rounded-md text-[10px] font-bold tracking-wide bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400 uppercase">PPPOE</span>
                            @elseif(strtolower($profile->service_type) === 'voucher')
                                <span class="inline-flex items-center px-2 py-1 rounded-md text-[10px] font-bold tracking-wide bg-purple-100 text-purple-700 dark:bg-purple-900/30 dark:text-purple-400 uppercase">VOUCHER</span>
                            @else
                                <span class="inline-flex items-center px-2 py-1 rounded-md text-[10px] font-bold tracking-wide bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300 uppercase">{{ $profile->service_type }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-slate-600 dark:text-slate-400 whitespace-nowrap">{{ $profile->download_speed }}/{{ $profile->upload_speed }} Mbps</td>
                        <td class="px-4 py-3 text-slate-600 dark:text-slate-400">{{ $profile->package_type ?? '-' }}</td>
                        <td class="px-4 py-3 text-center whitespace-nowrap">
                            @if($profile->max_devices)
                                <span class="inline-flex items-center px-2 py-1 rounded-md text-[10px] font-bold tracking-wide bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-400">
                                    <span class="material-symbols-outlined notranslate text-[12px] mr-1" style="font-size: 14px;">devices</span>
                                    {{ $profile->max_devices }} Device
                                </span>
                            @else
                                <span class="inline-flex items-center px-2 py-1 rounded-md text-[10px] font-bold tracking-wide bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                                    Unlimited
                                </span>
                            @endif
                        </td>
                        @if($isAdministrator)
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-400 text-right whitespace-nowrap">Rp {{ number_format($profile->reseller_price ?? 0, 0, ',', '.') }}</td>
                        @endif
                        <td class="px-4 py-3 font-semibold text-slate-800 dark:text-slate-200 text-right whitespace-nowrap">Rp {{ number_format($profile->base_price, 0, ',', '.') }}</td>
                        @if($isAdministrator)
                            <td class="px-4 py-3 font-semibold text-emerald-600 dark:text-emerald-400 text-right whitespace-nowrap">Rp {{ number_format(max(0, ($profile->base_price ?? 0) - ($profile->reseller_price ?? 0)), 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-400 text-sm">{{ $profile->owner->name ?? 'System' }}</td>
                        @endif
                        <td class="px-4 py-3 text-center whitespace-nowrap">
                            <button type="button"
                                wire:click="toggleLanding({{ $profile->id }})"
                                wire:loading.attr="disabled"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold transition-all shadow-sm {{ $profile->show_on_landing ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300 hover:bg-indigo-200' : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400 hover:bg-slate-200' }}"
                                title="Klik untuk {{ $profile->show_on_landing ? 'Sembunyikan dari' : 'Tampilkan di' }} Landing & Login Page">
                                <span class="material-symbols-outlined notranslate text-[14px]">
                                    {{ $profile->show_on_landing ? 'visibility' : 'visibility_off' }}
                                </span>
                                <span>{{ $profile->show_on_landing ? 'Tampil' : 'Sembunyi' }}</span>
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $isAdministrator ? 13 : 10 }}" class="px-6 py-16 text-center">
                            <div class="flex flex-col items-center justify-center">
                                <div class="w-16 h-16 bg-slate-100 dark:bg-slate-700 rounded-full flex items-center justify-center mb-4">
                                    <svg class="w-8 h-8 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                                </div>
                                <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100 mb-1">Belum ada Paket Internet</h3>
                                <p class="text-sm text-slate-500 dark:text-slate-400 mb-5">Silakan tambahkan paket internet pertama.</p>
                                <a href="{{ route('isp.service-profiles.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 transition-colors text-sm font-medium">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                                    Tambah Paket
                                </a>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        {{-- Pagination --}}
        @if($profiles->hasPages())
            <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700">
                {{ $profiles->links() }}
            </div>
        @endif
    </div>

    {{-- Import Modal --}}
    @if($showImportModal)
        <div class="fixed inset-0 z-50 overflow-y-auto bg-slate-500/75 dark:bg-slate-900/80">
            <div class="flex items-center justify-center min-h-screen p-4">
                <div class="w-full max-w-lg bg-white dark:bg-slate-800 rounded-xl shadow-xl p-5">
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="text-lg font-semibold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                            <span class="material-symbols-outlined notranslate text-primary-600 dark:text-primary-400" translate="no" style="font-size:22px">upload_file</span>
                            Import Paket Internet
                        </h3>
                        <button wire:click="closeImportModal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">close</span>
                        </button>
                    </div>

                    <p class="text-sm text-slate-500 dark:text-slate-400 mb-4">Pilih file Excel (.xlsx, .xls) atau CSV untuk diimpor ke sistem.</p>
                    
                    {{-- Download Template Section --}}
                    <div class="p-3 mb-4 rounded-xl bg-primary-50/70 dark:bg-primary-950/40 border border-primary-100 dark:border-primary-900/50 flex items-center justify-between gap-3">
                        <div class="text-xs text-primary-900 dark:text-primary-200">
                            <p class="font-semibold">Format kolom paket internet</p>
                            <p class="text-slate-500 dark:text-slate-400 mt-0.5">Gunakan template resmi agar tipe dan kecepatan valid.</p>
                        </div>
                        <button type="button" wire:click="downloadTemplate" class="inline-flex items-center px-3 py-1.5 bg-primary-600 hover:bg-primary-700 text-white text-xs font-semibold rounded-lg shadow-sm transition-all whitespace-nowrap shrink-0">
                            <span class="material-symbols-outlined notranslate mr-1" translate="no" style="font-size:16px">download</span>
                            Template (.xlsx)
                        </button>
                    </div>

                    {{-- Panduan Kolom Ringkas --}}
                    <div class="mb-4 text-xs space-y-1 bg-slate-50 dark:bg-slate-900/50 p-3 rounded-lg border border-slate-200 dark:border-slate-700">
                        <p class="font-semibold text-slate-700 dark:text-slate-200 mb-1">Panduan Kolom Excel:</p>
                        <p class="text-slate-600 dark:text-slate-400"><span class="font-semibold text-emerald-600 dark:text-emerald-400">Wajib:</span> <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">nama_paket</code>, <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">download_speed</code>, <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">upload_speed</code></p>
                        <p class="text-slate-600 dark:text-slate-400"><span class="font-semibold text-slate-500">Opsional:</span> <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">jenis_layanan</code> (pppoe/hotspot), <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">harga_dasar</code>, <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">masa_aktif</code></p>
                    </div>

                    <div class="space-y-4">
                        <input type="file" wire:model="importFile" class="block w-full text-sm text-slate-500 dark:text-slate-400 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100 dark:bg-slate-900 dark:text-slate-100">
                        @error('importFile') <span class="text-red-500 text-sm">{{ $message }}</span> @enderror
                    </div>
                    <div class="flex justify-end gap-3 mt-5">
                        <button wire:click="closeImportModal" type="button" class="px-4 py-2 text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-700 border border-slate-300 dark:border-slate-600 rounded-lg hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-600 transition-colors text-sm font-medium">Batal</button>
                        <button wire:click="import" wire:loading.attr="disabled" type="button" class="px-4 py-2 text-white bg-primary-600 rounded-lg hover:bg-primary-700 transition-colors text-sm font-medium">
                            <span wire:loading.remove>Import</span>
                            <span wire:loading>Memproses...</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Bulk Edit Modal --}}
    @if($showBulkEditModal)
        <div class="fixed inset-0 z-50 overflow-y-auto bg-slate-500/75 dark:bg-slate-900/80">
            <div class="flex items-center justify-center min-h-screen p-4">
                <div class="w-full max-w-2xl bg-white dark:bg-slate-800 rounded-xl shadow-xl p-4">
                    <h3 class="text-lg font-semibold text-slate-900 dark:text-slate-100 mb-1">Edit Massal {{ count($selectedPackages) }} Paket</h3>
                    <p class="text-sm text-slate-500 dark:text-slate-400 mb-4">Isi hanya kolom yang ingin diubah.</p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Download Speed (Mbps)</label>
                            <input type="number" wire:model="bulkEditData.download_speed" class="w-full px-3 py-2 border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 dark:bg-slate-700 text-slate-900 dark:text-slate-100 rounded-lg focus:ring-2 focus:ring-primary-500 text-sm dark:bg-slate-900 dark:text-slate-100" placeholder="Kosongkan jika tidak diubah">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Upload Speed (Mbps)</label>
                            <input type="number" wire:model="bulkEditData.upload_speed" class="w-full px-3 py-2 border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 dark:bg-slate-700 text-slate-900 dark:text-slate-100 rounded-lg focus:ring-2 focus:ring-primary-500 text-sm dark:bg-slate-900 dark:text-slate-100" placeholder="Kosongkan jika tidak diubah">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Harga Jual</label>
                            <input type="number" wire:model="bulkEditData.base_price" class="w-full px-3 py-2 border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 dark:bg-slate-700 text-slate-900 dark:text-slate-100 rounded-lg focus:ring-2 focus:ring-primary-500 text-sm dark:bg-slate-900 dark:text-slate-100" placeholder="Kosongkan jika tidak diubah">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Harga Reseller</label>
                            <input type="number" wire:model="bulkEditData.reseller_price" class="w-full px-3 py-2 border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 dark:bg-slate-700 text-slate-900 dark:text-slate-100 rounded-lg focus:ring-2 focus:ring-primary-500 text-sm dark:bg-slate-900 dark:text-slate-100" placeholder="Kosongkan jika tidak diubah">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Status</label>
                            <select wire:model="bulkEditData.status" class="w-full px-3 py-2 border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 dark:bg-slate-700 text-slate-900 dark:text-slate-100 rounded-lg focus:ring-2 focus:ring-primary-500 text-sm dark:bg-slate-900 dark:text-slate-100">
                                <option value="">-- Pilih Status --</option>
                                <option value="active">Aktif</option>
                                <option value="inactive">Nonaktif</option>
                            </select>
                        </div>
                        @if($isAdministrator)
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Owner</label>
                                <select wire:model="bulkEditData.owner_id" class="w-full px-3 py-2 border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 dark:bg-slate-700 text-slate-900 dark:text-slate-100 rounded-lg focus:ring-2 focus:ring-primary-500 text-sm dark:bg-slate-900 dark:text-slate-100">
                                    <option value="">-- Pilih Owner --</option>
                                    @foreach($owners ?? [] as $user)
                                        <option value="{{ $user->id }}">{{ $user->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                    </div>
                    <div class="flex justify-end gap-3 mt-6">
                        <button wire:click="closeBulkEditModal" type="button" class="px-4 py-2 text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-700 border border-slate-300 dark:border-slate-600 rounded-lg hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-600 transition-colors text-sm font-medium">Batal</button>
                        <button wire:click="bulkEdit" wire:loading.attr="disabled" type="button" class="px-4 py-2 text-white bg-primary-600 rounded-lg hover:bg-primary-700 transition-colors text-sm font-medium">
                            <span wire:loading.remove>Simpan Perubahan</span>
                            <span wire:loading>Menyimpan...</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Quick Action Modal Service Profile --}}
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
                    <span class="text-slate-500 dark:text-slate-400">Jenis Layanan:</span>
                    <span class="font-semibold text-slate-800 dark:text-slate-200" x-text="activeItem.service_type"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Bandwidth:</span>
                    <span class="font-mono text-slate-800 dark:text-slate-200" x-text="activeItem.bandwidth"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Harga Jual:</span>
                    <span class="font-bold text-emerald-600 dark:text-emerald-400" x-text="activeItem.harga_jual"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Harga Reseller:</span>
                    <span class="font-medium text-slate-700 dark:text-slate-300" x-text="activeItem.harga_reseller"></span>
                </div>
            </div>

            <div class="space-y-2">
                <button type="button" 
                        x-show="!activeItem.is_trashed"
                        @click="$wire.toggleStatus(activeItem.id); closeQuickModal()" 
                        class="w-full py-2.5 px-3 text-xs font-semibold rounded-lg transition flex items-center justify-center gap-2 cursor-pointer shadow-xs"
                        :class="activeItem.status === 'active' ? 'text-amber-700 bg-amber-50 hover:bg-amber-100 border border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800' : 'text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-300 dark:border-emerald-800'">
                    <span x-text="activeItem.status === 'active' ? '⏸️ Nonaktifkan Paket' : '▶️ Aktifkan Paket'"></span>
                </button>

                <button type="button" 
                        x-show="!activeItem.is_trashed"
                        @click="$wire.duplicate(activeItem.id); closeQuickModal()" 
                        class="w-full py-2.5 px-3 text-xs font-semibold text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200 dark:bg-blue-900/30 dark:text-blue-300 dark:border-blue-800 rounded-lg transition flex items-center justify-center gap-2 cursor-pointer shadow-xs">
                    📋 Duplikat Paket Ini
                </button>

                <button type="button" 
                        x-show="activeItem.is_trashed"
                        @click="$wire.restore(activeItem.id); closeQuickModal()" 
                        class="w-full py-2.5 px-3 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg transition flex items-center justify-center gap-2 cursor-pointer shadow-xs">
                    ♻️ Pulihkan Paket Ini
                </button>
            </div>
        </div>

        <x-slot:utility>
            <a x-show="!activeItem.is_trashed" :href="activeItem.edit_url" class="text-indigo-600 dark:text-indigo-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                ✏️ Edit Paket
            </a>
        </x-slot:utility>

        <x-slot:destructive>
            <button type="button" 
                    x-show="!activeItem.is_trashed"
                    @click="if(confirm('Yakin ingin menghapus paket ini?')) { $wire.delete(activeItem.id); closeQuickModal(); }" 
                    class="text-red-600 hover:text-red-700 hover:underline font-medium cursor-pointer">
                🗑️ Hapus
            </button>
        </x-slot:destructive>
    </x-quick-action-modal>
</div>
