@section('page_title')
    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:24px">router</span>
    <span class="text-lg">Data ONU</span>
@endsection

<div class="space-y-4 sm:space-y-5 pb-20 sm:pb-10 min-w-0 max-w-full overflow-x-hidden" x-data="{ quickModalOpen: false, activeItem: {}, closeQuickModal() { this.quickModalOpen = false; this.activeItem = {}; } }">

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

    {{-- STATISTIK & FILTER CEPAT ONU (SERAGAM DENGAN PORTAL ADMIN) --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2 sm:gap-3.5">
        <button type="button" wire:click="$set('statusFilter', 'all')" class="text-left min-w-0 bg-white dark:bg-slate-800 p-2.5 sm:p-3.5 rounded-xl border {{ $statusFilter === 'all' ? 'border-indigo-500 ring-2 ring-indigo-500/20' : 'border-slate-200 dark:border-slate-700 hover:border-indigo-300 dark:hover:border-indigo-600' }} shadow-sm transition-all flex items-center justify-between gap-2 cursor-pointer">
            <div class="min-w-0">
                <p class="text-[10px] sm:text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider truncate">Total ONU</p>
                <div class="text-lg sm:text-2xl font-black text-slate-800 dark:text-slate-100 mt-0.5">{{ number_format($summary['total'] ?? 0) }}</div>
            </div>
            <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg sm:rounded-xl bg-indigo-50 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined notranslate text-[18px] sm:text-[22px]" translate="no">router</span>
            </div>
        </button>

        <button type="button" wire:click="$set('statusFilter', 'online')" class="text-left min-w-0 bg-white dark:bg-slate-800 p-2.5 sm:p-3.5 rounded-xl border {{ $statusFilter === 'online' ? 'border-emerald-500 ring-2 ring-emerald-500/20' : 'border-slate-200 dark:border-slate-700 hover:border-emerald-300 dark:hover:border-emerald-600' }} shadow-sm transition-all flex items-center justify-between gap-2 cursor-pointer">
            <div class="min-w-0">
                <p class="text-[10px] sm:text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider truncate">Online</p>
                <div class="text-lg sm:text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-0.5">{{ number_format($summary['online'] ?? 0) }}</div>
            </div>
            <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg sm:rounded-xl bg-emerald-50 dark:bg-emerald-900/40 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined notranslate text-[18px] sm:text-[22px]" translate="no">wifi</span>
            </div>
        </button>

        <button type="button" wire:click="$set('statusFilter', 'offline')" class="text-left min-w-0 bg-white dark:bg-slate-800 p-2.5 sm:p-3.5 rounded-xl border {{ $statusFilter === 'offline' ? 'border-slate-500 ring-2 ring-slate-500/20' : 'border-slate-200 dark:border-slate-700 hover:border-slate-300 dark:hover:border-slate-600' }} shadow-sm transition-all flex items-center justify-between gap-2 cursor-pointer">
            <div class="min-w-0">
                <p class="text-[10px] sm:text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider truncate">Offline</p>
                <div class="text-lg sm:text-2xl font-black text-slate-700 dark:text-slate-200 mt-0.5">{{ number_format($summary['offline'] ?? 0) }}</div>
            </div>
            <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg sm:rounded-xl bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined notranslate text-[18px] sm:text-[22px]" translate="no">wifi_off</span>
            </div>
        </button>

        <button type="button" wire:click="$set('statusFilter', 'los')" class="text-left min-w-0 bg-white dark:bg-slate-800 p-2.5 sm:p-3.5 rounded-xl border {{ $statusFilter === 'los' ? 'border-red-500 ring-2 ring-red-500/20' : 'border-slate-200 dark:border-slate-700 hover:border-red-300 dark:hover:border-red-600' }} shadow-sm transition-all flex items-center justify-between gap-2 cursor-pointer">
            <div class="min-w-0">
                <p class="text-[10px] sm:text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider truncate">LOS / Crit</p>
                <div class="text-lg sm:text-2xl font-black text-red-600 dark:text-red-400 mt-0.5">{{ number_format($summary['los'] ?? 0) }}</div>
            </div>
            <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg sm:rounded-xl bg-red-50 dark:bg-red-900/40 text-red-600 dark:text-red-400 flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined notranslate text-[18px] sm:text-[22px]" translate="no">signal_disconnected</span>
            </div>
        </button>

        <button type="button" wire:click="$set('statusFilter', 'low_rx')" class="col-span-2 sm:col-span-1 text-left min-w-0 bg-white dark:bg-slate-800 p-2.5 sm:p-3.5 rounded-xl border {{ $statusFilter === 'low_rx' ? 'border-amber-500 ring-2 ring-amber-500/20' : 'border-slate-200 dark:border-slate-700 hover:border-amber-300 dark:hover:border-amber-600' }} shadow-sm transition-all flex items-center justify-between gap-2 cursor-pointer">
            <div class="min-w-0">
                <p class="text-[10px] sm:text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider truncate">Low RX</p>
                <div class="text-lg sm:text-2xl font-black text-amber-600 dark:text-amber-400 mt-0.5">{{ number_format($summary['low_rx'] ?? 0) }}</div>
            </div>
            <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg sm:rounded-xl bg-amber-50 dark:bg-amber-900/40 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined notranslate text-[18px] sm:text-[22px]" translate="no">warning</span>
            </div>
        </button>
    </div>

    {{-- TOOLBAR & FILTER (RAPI 2-BARIS SERAGAM DENGAN PORTAL ADMIN) --}}
    <div class="bg-white dark:bg-slate-800 p-2.5 sm:p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm space-y-2.5">
        {{-- Baris 1: Tombol Navigasi / Aksi & Info Wilayah --}}
        <div class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center sm:justify-between gap-2">
            <div class="grid grid-cols-2 sm:flex sm:flex-wrap sm:items-center gap-1.5 sm:gap-2 w-full sm:w-auto">
                <a href="{{ route('reseller-portal.network.olts.index') }}" class="inline-flex items-center justify-center gap-1.5 px-2.5 py-2 sm:px-3.5 sm:py-2 bg-slate-50 hover:bg-slate-100 dark:bg-slate-700/50 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-700 dark:text-slate-300 text-xs sm:text-sm font-medium rounded-lg shadow-sm transition-all whitespace-nowrap">
                    <span class="material-symbols-outlined notranslate text-indigo-500 shrink-0" translate="no" style="font-size:16px">dns</span>
                    <span class="truncate">Data OLT</span>
                </a>
                <a href="{{ route('reseller-portal.network.acs-devices.index') }}" class="inline-flex items-center justify-center gap-1.5 px-2.5 py-2 sm:px-3.5 sm:py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs sm:text-sm font-medium rounded-lg shadow-sm transition-all whitespace-nowrap">
                    <span class="material-symbols-outlined notranslate shrink-0" translate="no" style="font-size:16px">settings_remote</span>
                    <span class="truncate">Devices GenieACS</span>
                </a>
                <a href="{{ route('reseller-portal.network.swap-ont') }}" class="inline-flex items-center justify-center gap-1.5 px-2.5 py-2 sm:px-3.5 sm:py-2 bg-teal-600 hover:bg-teal-700 text-white text-xs sm:text-sm font-medium rounded-lg shadow-sm transition-all whitespace-nowrap">
                    <span class="material-symbols-outlined notranslate shrink-0" translate="no" style="font-size:16px">sync_alt</span>
                    <span class="truncate">Ganti ONT</span>
                </a>

                {{-- TOMBOL SINKRONISASI OLT --}}
                <button type="button" 
                        wire:click="syncFromOlt" 
                        wire:loading.attr="disabled" 
                        class="inline-flex items-center justify-center gap-1.5 px-2.5 py-2 sm:px-3.5 sm:py-2 bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-900/40 dark:hover:bg-indigo-900/60 border border-indigo-200 dark:border-indigo-700 text-indigo-700 dark:text-indigo-300 text-xs sm:text-sm font-medium rounded-lg shadow-sm transition-all cursor-pointer whitespace-nowrap"
                        title="Sinkronkan status & redaman ONU dari perangkat OLT">
                    <span class="material-symbols-outlined notranslate text-indigo-600 dark:text-indigo-400 shrink-0" wire:loading.class="animate-spin" wire:target="syncFromOlt,syncAll,syncOlt" translate="no" style="font-size:16px">sync</span>
                    <span class="truncate" wire:loading.remove wire:target="syncFromOlt,syncAll,syncOlt">Sinkron OLT</span>
                    <span class="truncate" wire:loading wire:target="syncFromOlt,syncAll,syncOlt">Proses...</span>
                </button>

                {{-- TOMBOL TAUTKAN PELANGGAN OTOMATIS --}}
                <button type="button" 
                        wire:click="autoLinkCustomers" 
                        wire:loading.attr="disabled" 
                        class="inline-flex items-center justify-center gap-1.5 px-2.5 py-2 sm:px-3.5 sm:py-2 bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/40 dark:hover:bg-emerald-900/50 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 text-xs sm:text-sm font-medium rounded-lg shadow-sm transition-all cursor-pointer whitespace-nowrap {{ ($summary['offline'] ?? 0) > 0 ? '' : 'col-span-2 sm:col-auto' }}"
                        title="Cocokkan otomatis ONU yang belum tertaut dengan PPPoE/Pelanggan">
                    <span class="material-symbols-outlined notranslate shrink-0" wire:loading.class="animate-spin" wire:target="autoLinkCustomers" translate="no" style="font-size:16px">link</span>
                    <span class="truncate" wire:loading.remove wire:target="autoLinkCustomers">Tautkan Otomatis</span>
                    <span class="truncate" wire:loading wire:target="autoLinkCustomers">Proses...</span>
                </button>
                @if(($summary['offline'] ?? 0) > 0)
                    <button type="button" 
                            wire:click="deleteAllOfflineOnu" 
                            wire:confirm="Yakin ingin menghapus SEMUA ONU Offline ({{ $summary['offline'] }} ONU)? Registrasi di OLT fisik juga akan dibersihkan." 
                            class="inline-flex items-center justify-center gap-1.5 px-2.5 py-2 sm:px-3.5 sm:py-2 bg-red-50 hover:bg-red-100 dark:bg-red-950/40 dark:hover:bg-red-900/50 text-red-600 dark:text-red-400 border border-red-200 dark:border-red-800/60 text-xs sm:text-sm font-medium rounded-lg shadow-sm transition-all cursor-pointer whitespace-nowrap"
                            title="Hapus seluruh ONU offline milik Anda">
                        <span class="material-symbols-outlined notranslate shrink-0" translate="no" style="font-size:16px">delete_sweep</span>
                        <span class="truncate">Hapus Offline</span>
                    </button>
                @endif
            </div>

            @if(!empty($territory['label']))
                <span class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold w-full sm:w-auto {{ ($territory['has_territory'] ?? false) ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300 border border-indigo-100 dark:border-indigo-800/50' : 'bg-slate-100 text-slate-500 dark:bg-slate-700 dark:text-slate-400' }}">
                    <span class="material-symbols-outlined notranslate shrink-0" style="font-size: 16px" translate="no">location_on</span>
                    <span class="truncate">{{ $territory['label'] }}</span>
                </span>
            @endif
        </div>

        {{-- Baris 2: Pencarian & Dropdown Filter --}}
        <div class="flex flex-col lg:flex-row lg:items-center gap-2.5 pt-2.5 border-t border-slate-100 dark:border-slate-700/60">
            {{-- Kotak Pencarian Responsif --}}
            <div class="relative w-full lg:flex-1 lg:min-w-[220px]">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">search</span>
                </span>
                <input type="text" wire:model.live.debounce.400ms="search"
                       placeholder="Cari SN, MAC, Nama ONU, Pelanggan..."
                       class="w-full pl-9 pr-9 py-2 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-200 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all">
                @if(!empty($search))
                    <button type="button" wire:click="$set('search', '')" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition-colors" title="Hapus Pencarian">
                        <span class="material-symbols-outlined notranslate" style="font-size:18px">close</span>
                    </button>
                @endif
            </div>

            {{-- Filter OLT, PON, Status, Per Halaman, & Reset --}}
            <div class="grid grid-cols-2 sm:flex sm:flex-wrap sm:items-center gap-2 w-full lg:w-auto">
                <select wire:model.live="oltFilter"
                        class="w-full sm:w-auto pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                    <option value="">Semua OLT</option>
                    @foreach($olts as $olt)
                        <option value="{{ $olt->id }}">{{ $olt->name }}</option>
                    @endforeach
                </select>

                @if(!empty($oltFilter) && $oltFilter !== 'all')
                    <select wire:model.live="ponFilter"
                            class="w-full sm:w-auto pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                        <option value="">Semua PON</option>
                        @foreach($ponPorts as $pon)
                            <option value="{{ $pon->id }}">{{ $pon->name }}</option>
                        @endforeach
                    </select>
                @endif

                <select wire:model.live="statusFilter"
                        class="w-full sm:w-auto pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                    <option value="all">Semua Status</option>
                    <option value="online">Online</option>
                    <option value="offline">Offline</option>
                    <option value="los">LOS / Critical RX</option>
                    <option value="low_rx">Low RX (-30 s/d -27)</option>
                </select>

                <select wire:model.live="perPage" aria-label="Jumlah data per halaman"
                        class="w-full sm:w-auto pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                    <option value="20">20 / hal</option>
                    <option value="50">50 / hal</option>
                    <option value="100">100 / hal</option>
                    <option value="0">Semua</option>
                </select>

                @if($search !== '' || $statusFilter !== 'all' || $oltFilter !== '' || $ponFilter !== '')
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

    {{-- DATA TABLE (9 KOLOM SERAGAM 100% DENGAN PORTAL ADMIN) --}}
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm overflow-hidden">
        <div class="overflow-x-auto w-full">
            <table class="min-w-[850px] w-full divide-y divide-slate-200 dark:divide-slate-700">
                <thead class="bg-slate-50/80 dark:bg-slate-800/80">
                    <tr class="border-b border-slate-200 dark:border-slate-700 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        <th scope="col" class="w-[95px] px-2 py-3 text-center whitespace-nowrap">Aksi</th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap cursor-pointer" wire:click="sort('status')">
                            Status {!! $sortField === 'status' ? ($sortDirection === 'asc' ? '&uarr;' : '&darr;') : '' !!}
                        </th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap cursor-pointer" wire:click="sort('serial_number')">
                            SN & Nama ONU {!! $sortField === 'serial_number' ? ($sortDirection === 'asc' ? '&uarr;' : '&darr;') : '' !!}
                        </th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">MAC / IP Host</th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">OLT / PON</th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">Cabang</th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">Pelanggan</th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap cursor-pointer" wire:click="sort('rx_power_dbm')">
                            Redaman (RX / TX) {!! $sortField === 'rx_power_dbm' ? ($sortDirection === 'asc' ? '&uarr;' : '&darr;') : '' !!}
                        </th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap cursor-pointer" wire:click="sort('last_seen_at')">
                            Terakhir Aktif {!! $sortField === 'last_seen_at' ? ($sortDirection === 'asc' ? '&uarr;' : '&darr;') : '' !!}
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-700 bg-white dark:bg-slate-800">
                    @forelse($onus as $onu)
                        @php
                            $st = $this->getOnuStatus($onu);
                            $badgeClass = match($st) {
                                'ONLINE' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400',
                                'LOW_RX' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-400',
                                'LOS'    => 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-400',
                                default  => 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-400',
                            };
                            $dotClass = match($st) {
                                'ONLINE' => 'bg-emerald-500',
                                'LOW_RX' => 'bg-amber-500',
                                'LOS'    => 'bg-red-500',
                                default  => 'bg-slate-400',
                            };
                            $rxClass = $onu->rx_power_dbm !== null
                                ? ($onu->rx_power_dbm < -30 ? 'text-red-600 dark:text-red-400' : ($onu->rx_power_dbm < -27 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400'))
                                : 'text-slate-400';

                            $onuQuickPayload = [
                                'id' => $onu->id,
                                'code' => $onu->serial_number ?: ($onu->code ?: ('ONU-' . $onu->id)),
                                'title' => $onu->name ?: ($onu->customerService?->customer?->name ?? ($onu->serial_number ?: 'ONU')),
                                'subtitle' => ($onu->olt?->name ?? '-') . ' • PON ' . ($onu->ponPort?->name ?? ($onu->pon_port ?? '-')),
                                'status_badge_class' => $badgeClass,
                                'status_dot_class' => $dotClass,
                                'status_label' => str_replace('_', ' ', $st),
                                'serial_number' => $onu->serial_number ?: null,
                                'onu_name' => (string) ($onu->name ?? ''),
                                'mac_address' => $onu->mac_address ?? $onu->acsDevice?->mac_address ?? '-',
                                'ip_address' => $onu->ip_address ?? $onu->acsDevice?->ip_address ?? '-',
                                'olt_pon' => ($onu->olt?->name ?? '-') . ' / ' . ($onu->ponPort?->name ?? ($onu->pon_port ?? '-')),
                                'branch_name' => $onu->branch?->name ?? 'Global',
                                'customer_id' => (string) ($onu->customerService?->customer_id ?? ''),
                                'customer_name' => $onu->customerService?->customer?->name ?? '-',
                                'rx_power' => $onu->rx_power_dbm !== null ? number_format($onu->rx_power_dbm, 2) . ' dBm' : '-',
                                'tx_power' => $onu->tx_power_dbm !== null ? number_format($onu->tx_power_dbm, 2) . ' dBm' : '-',
                                'last_seen' => $onu->last_seen_at ? $onu->last_seen_at->diffForHumans() : '-',
                                'acs_url' => $onu->serial_number ? route('reseller-portal.network.acs-devices.index', ['search' => $onu->serial_number]) : null,
                                'swap_url' => $onu->serial_number ? route('reseller-portal.network.swap-ont', ['onu_id' => $onu->id]) : null,
                            ];
                        @endphp
                        <tr wire:key="onu-{{ $onu->id }}" class="hover:bg-slate-50 dark:hover:bg-slate-700/50 transition-colors">
                            <td class="w-[95px] px-2 py-3.5 whitespace-nowrap text-center">
                                <button type="button"
                                        @click="activeItem = {{ \Illuminate\Support\Js::from($onuQuickPayload) }}; quickModalOpen = true;"
                                        class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                    ⚡ Kelola
                                </button>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class="px-2.5 py-1 inline-flex items-center gap-1.5 text-xs font-semibold rounded-full {{ $badgeClass }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $dotClass }}"></span>
                                    {{ str_replace('_', ' ', $st) }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <div class="text-sm font-mono font-semibold text-slate-800 dark:text-slate-100">
                                    {{ $onu->serial_number ?: ($onu->code ?: '-') }}
                                </div>
                                @if($editOnuId === $onu->id)
                                    <div class="flex items-center gap-1 mt-1">
                                        <input type="text" wire:model="editOnuName" class="px-2 py-1 bg-white dark:bg-slate-900 border border-indigo-300 dark:border-indigo-700 rounded text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-1 focus:ring-indigo-500 w-36" @keydown.enter="$wire.saveName()" @keydown.escape="$wire.cancelEditName()">
                                        <button type="button" wire:click="saveName" class="inline-flex items-center justify-center w-6 h-6 bg-emerald-50 hover:bg-emerald-100 text-emerald-600 rounded cursor-pointer" title="Simpan">
                                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">check</span>
                                        </button>
                                        <button type="button" wire:click="cancelEditName" class="inline-flex items-center justify-center w-6 h-6 bg-red-50 hover:bg-red-100 text-red-600 rounded cursor-pointer" title="Batal">
                                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">close</span>
                                        </button>
                                    </div>
                                @elseif($onu->name)
                                    <div class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">{{ $onu->name }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <div class="text-xs font-mono text-slate-700 dark:text-slate-200">{{ $onu->mac_address ?? $onu->acsDevice?->mac_address ?? '-' }}</div>
                                <div class="text-xs font-mono text-slate-500 dark:text-slate-400 mt-0.5"><x-ui.ip-link :ip="$onu->ip_address ?? $onu->acsDevice?->ip_address" /></div>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <div class="text-sm font-medium text-slate-700 dark:text-slate-200">{{ $onu->olt?->name ?? '-' }}</div>
                                <div class="text-xs font-mono text-slate-500 dark:text-slate-400">PON: {{ $onu->ponPort?->name ?? ($onu->pon_port ?? '-') }}</div>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                @if($onu->branch)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-xs font-medium bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300">
                                        {{ $onu->branch->name }}
                                    </span>
                                @else
                                    <span class="text-xs text-slate-400">Global</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <button type="button"
                                        class="inline-flex items-center gap-1.5 group cursor-pointer text-sm text-slate-700 dark:text-slate-200 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors"
                                        wire:click="editCustomer({{ $onu->id }}, '{{ $onu->customerService?->customer_id ?? '' }}')"
                                        title="Klik untuk mencari & menautkan pelanggan Anda">
                                    <span>{{ $onu->customerService?->customer?->name ?? '-' }}</span>
                                    <span class="material-symbols-outlined notranslate opacity-60 sm:opacity-0 sm:group-hover:opacity-100 text-slate-400 group-hover:text-indigo-500 transition-opacity" translate="no" style="font-size:14px">edit</span>
                                </button>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <div class="text-sm font-mono font-semibold {{ $rxClass }}">
                                    RX: {{ $onu->rx_power_dbm !== null ? number_format($onu->rx_power_dbm, 2) . ' dBm' : '-' }}
                                </div>
                                <div class="text-xs font-mono text-slate-500 dark:text-slate-400">
                                    TX: {{ $onu->tx_power_dbm !== null ? number_format($onu->tx_power_dbm, 2) . ' dBm' : '-' }}
                                    @if($onu->temperature)
                                        &bull; {{ $onu->temperature }}
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap text-xs text-slate-500 dark:text-slate-400">
                                {{ $onu->last_seen_at ? $onu->last_seen_at->diffForHumans() : '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-6 py-14 text-center">
                                <div class="flex flex-col items-center justify-center">
                                    <div class="w-14 h-14 bg-slate-100 dark:bg-slate-700/60 rounded-full flex items-center justify-center mb-3">
                                        <span class="material-symbols-outlined notranslate text-slate-400" translate="no" style="font-size:28px">router</span>
                                    </div>
                                    <h3 class="text-base font-semibold text-slate-800 dark:text-slate-100 mb-1">Belum ada data ONU</h3>
                                    <p class="text-sm text-slate-500 dark:text-slate-400">Tidak ada perangkat ONU yang ditemukan sesuai filter di cakupan wilayah Anda.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if(method_exists($onus, 'hasPages') && $onus->hasPages())
            <div class="bg-white dark:bg-slate-800 px-4 py-3 border-t border-slate-200 dark:border-slate-700 flex justify-center sm:justify-start overflow-x-auto">
                {{ $onus->links(data: ['scrollTo' => false]) }}
            </div>
        @endif
    </div>

    {{-- Modal Tautkan Pelanggan ke ONU (Popup Mode, seragam dengan Portal Admin) --}}
    @if($editingCustomerOnuId)
        @php
            $customerOptions = $this->myCustomers->map(fn ($c) => [
                'id' => (string) $c->id,
                'name' => (string) $c->name,
                'code' => (string) ($c->code ?? ''),
                'phone' => (string) ($c->phone ?? ''),
            ])->values()->all();
            $targetOnu = $this->editingCustomerOnu;
        @endphp
        <div
            wire:key="assign-customer-modal-{{ $editingCustomerOnuId }}"
            class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-3 sm:p-4"
            x-data="{
                search: '',
                selected: @entangle('selectedCustomerId'),
                customers: {{ \Illuminate\Support\Js::from($customerOptions) }},
                get matched() {
                    const q = (this.search || '').trim().toLowerCase();
                    if (!q) return this.customers;
                    return this.customers.filter(c =>
                        (c.name || '').toLowerCase().includes(q) ||
                        (c.code || '').toLowerCase().includes(q) ||
                        (c.phone || '').toLowerCase().includes(q)
                    );
                },
                get filtered() {
                    return this.matched.slice(0, 50);
                },
                get selectedCustomer() {
                    if (!this.selected) return null;
                    return this.customers.find(c => String(c.id) === String(this.selected)) || null;
                }
            }"
            x-init="$nextTick(() => $refs.custSearchInput?.focus())"
            @keydown.escape.window="$wire.cancelEditCustomer()"
        >
            <div class="fixed inset-0" wire:click="cancelEditCustomer"></div>
            <div class="relative z-10 w-full max-w-lg max-h-[90vh] flex flex-col bg-white dark:bg-slate-800 rounded-2xl shadow-2xl border border-slate-200 dark:border-slate-700 overflow-hidden" style="max-height: 90vh;">
                {{-- Header --}}
                <div class="px-4 sm:px-5 py-3.5 sm:py-4 border-b border-slate-100 dark:border-slate-700/60 flex items-center justify-between gap-3 bg-slate-50/50 dark:bg-slate-800/80 shrink-0">
                    <div class="min-w-0">
                        <h3 class="text-sm sm:text-base font-semibold text-slate-800 dark:text-slate-100 flex items-center gap-2">
                            <span class="material-symbols-outlined notranslate text-indigo-500 shrink-0" translate="no" style="font-size:20px">link</span>
                            <span class="truncate">Tautkan Pelanggan ke ONU</span>
                        </h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 truncate">
                            ONU SN: <span class="font-mono font-medium text-slate-700 dark:text-slate-300">{{ $targetOnu?->serial_number ?: ($targetOnu?->code ?: ('ONU #' . $editingCustomerOnuId)) }}</span>
                            @if($targetOnu?->name)
                                &bull; <span class="font-medium text-slate-700 dark:text-slate-300">{{ $targetOnu->name }}</span>
                            @endif
                        </p>
                    </div>
                    <button type="button"
                            wire:click="cancelEditCustomer"
                            class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors shrink-0 cursor-pointer">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">close</span>
                    </button>
                </div>

                {{-- Status Terpilih Saat Ini --}}
                <div class="px-4 sm:px-5 py-2.5 sm:py-3 bg-indigo-50/40 dark:bg-indigo-950/20 border-b border-indigo-100/50 dark:border-indigo-900/30 flex items-center justify-between gap-3 shrink-0">
                    <div class="text-xs truncate min-w-0">
                        <span class="text-slate-500 dark:text-slate-400">Pilihan saat ini:</span>
                        <template x-if="selectedCustomer">
                            <span class="font-semibold text-indigo-700 dark:text-indigo-300 ml-1">
                                <span x-text="selectedCustomer.name"></span>
                                <span class="font-mono text-[11px] opacity-75" x-text="selectedCustomer.code ? '(' + selectedCustomer.code + ')' : ''"></span>
                            </span>
                        </template>
                        <template x-if="!selectedCustomer && !selected">
                            <span class="font-medium text-slate-400 italic ml-1">Tidak ada (ONU belum tertaut)</span>
                        </template>
                    </div>
                    <button type="button"
                            x-show="selected"
                            @click="selected = ''"
                            class="text-[11px] text-red-600 dark:text-red-400 hover:underline shrink-0 flex items-center gap-1 font-medium cursor-pointer">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:13px">link_off</span>
                        <span>Lepas Tautan</span>
                    </button>
                </div>

                {{-- Search Box --}}
                <div class="p-3 sm:p-4 border-b border-slate-100 dark:border-slate-700/60 bg-white dark:bg-slate-800 shrink-0">
                    <div class="relative flex items-center">
                        <span class="material-symbols-outlined notranslate absolute left-3 text-slate-400 pointer-events-none" translate="no" style="font-size:18px">search</span>
                        <input
                            x-ref="custSearchInput"
                            type="text"
                            x-model="search"
                            placeholder="Cari nama, ID pelanggan, atau nomor telepon..."
                            class="w-full pl-9 pr-8 py-2 text-sm bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-all"
                        >
                        <button type="button"
                                x-show="search !== ''"
                                @click="search = ''; $refs.custSearchInput?.focus()"
                                class="absolute right-2.5 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer"
                                title="Hapus pencarian">
                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">cancel</span>
                        </button>
                    </div>
                </div>

                {{-- Customer List --}}
                <div class="flex-1 min-h-0 overflow-y-auto p-2 divide-y divide-slate-100 dark:divide-slate-700/40 max-h-72" style="max-height: min(45vh, 18rem);">
                    <template x-for="c in filtered" :key="c.id">
                        <div @click="selected = String(c.id)"
                             class="p-2.5 rounded-xl cursor-pointer transition-all flex items-center justify-between gap-3"
                             :class="String(selected) === String(c.id) ? 'bg-indigo-50 dark:bg-indigo-950/60 border border-indigo-200 dark:border-indigo-800 text-indigo-700 dark:text-indigo-300' : 'hover:bg-slate-50 dark:hover:bg-slate-700/40 text-slate-700 dark:text-slate-200'">
                            <div class="min-w-0 flex-1">
                                <div class="font-medium text-sm text-slate-800 dark:text-slate-100 truncate" x-text="c.name"></div>
                                <div class="flex items-center gap-3 text-xs text-slate-500 dark:text-slate-400 mt-0.5 truncate">
                                    <span class="font-mono text-indigo-600 dark:text-indigo-400 font-medium" x-show="c.code" x-text="c.code"></span>
                                    <span x-show="c.phone" x-text="c.phone"></span>
                                </div>
                            </div>
                            <div class="shrink-0">
                                <span x-show="String(selected) === String(c.id)" class="w-6 h-6 rounded-full bg-indigo-600 text-white flex items-center justify-center">
                                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:15px">check</span>
                                </span>
                                <span x-show="String(selected) !== String(c.id)" class="block w-6 h-6 rounded-full border border-slate-300 dark:border-slate-600"></span>
                            </div>
                        </div>
                    </template>

                    <div x-show="filtered.length === 0" class="py-8 text-center text-slate-400 text-sm">
                        <span class="material-symbols-outlined notranslate text-3xl mb-1 text-slate-300 dark:text-slate-600 block" translate="no">search_off</span>
                        <p>Pelanggan tidak ditemukan untuk "<span class="font-semibold" x-text="search"></span>"</p>
                    </div>

                    <div x-show="matched.length > 50" class="py-2 px-3 text-center text-[11px] text-slate-400 dark:text-slate-500">
                        Menampilkan 50 dari <span class="font-semibold" x-text="matched.length"></span> pelanggan. Ketik untuk menyaring lebih spesifik.
                    </div>
                </div>

                {{-- Footer Action Buttons --}}
                <div class="px-4 sm:px-5 py-3 sm:py-3.5 border-t border-slate-100 dark:border-slate-700/60 bg-slate-50/50 dark:bg-slate-800/80 flex items-center justify-end gap-2.5 shrink-0">
                    <button type="button"
                            wire:click="cancelEditCustomer"
                            class="px-4 py-2 text-xs sm:text-sm font-medium text-slate-600 dark:text-slate-300 hover:bg-slate-200/60 dark:hover:bg-slate-700 rounded-xl transition-colors cursor-pointer">
                        Batal
                    </button>
                    <button type="button"
                            wire:click="assignCustomer({{ $editingCustomerOnuId }})"
                            wire:loading.attr="disabled"
                            class="inline-flex items-center gap-1.5 px-4 py-2 text-xs sm:text-sm font-medium text-white bg-indigo-600 hover:bg-indigo-700 active:bg-indigo-800 rounded-xl shadow-xs transition-colors cursor-pointer disabled:opacity-50">
                        <span wire:loading.remove wire:target="assignCustomer" class="material-symbols-outlined notranslate" translate="no" style="font-size:17px">save</span>
                        <span wire:loading wire:target="assignCustomer" class="material-symbols-outlined notranslate animate-spin" translate="no" style="font-size:17px">refresh</span>
                        <span>Simpan Perubahan</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- Quick Action Modal --}}
    <x-quick-action-modal model="quickModalOpen" on-close="closeQuickModal()">
        <div class="space-y-3">
            <button type="button"
                    @click="$wire.syncSingleOnu(activeItem.id); closeQuickModal();"
                    class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-sm transition cursor-pointer">
                <span>🔄</span>
                <span>Sinkronkan Status & Redaman ONU</span>
            </button>

            <div class="grid grid-cols-2 gap-2.5 text-xs bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700/80 rounded-xl p-3">
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">OLT / PON</div>
                    <div class="font-semibold text-slate-800 dark:text-slate-100 mt-0.5" x-text="activeItem.olt_pon || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Pelanggan</div>
                    <div class="font-semibold text-slate-800 dark:text-slate-100 mt-0.5" x-text="activeItem.customer_name || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">MAC Address</div>
                    <div class="font-mono text-slate-700 dark:text-slate-200 mt-0.5" x-text="activeItem.mac_address || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">IP Host</div>
                    <div class="font-mono text-slate-700 dark:text-slate-200 mt-0.5" x-text="activeItem.ip_address || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Redaman (RX / TX)</div>
                    <div class="font-mono font-semibold text-slate-800 dark:text-slate-100 mt-0.5" x-text="(activeItem.rx_power || '-') + ' / ' + (activeItem.tx_power || '-')"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Terakhir Aktif</div>
                    <div class="text-slate-700 dark:text-slate-200 mt-0.5" x-text="activeItem.last_seen || '-'"></div>
                </div>
            </div>
        </div>

        <x-slot:utility>
            <template x-if="activeItem.acs_url">
                <a :href="activeItem.acs_url"
                   class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium text-indigo-700 bg-indigo-50 border border-indigo-200 rounded-xl hover:bg-indigo-100 transition dark:text-indigo-300 dark:bg-indigo-900/30 dark:border-indigo-800/60">
                    <span>🛠️</span>
                    <span>TR-069 (GenieACS)</span>
                </a>
            </template>
            <template x-if="activeItem.swap_url">
                <a :href="activeItem.swap_url"
                   class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium text-teal-700 bg-teal-50 border border-teal-200 rounded-xl hover:bg-teal-100 transition dark:text-teal-300 dark:bg-teal-900/30 dark:border-teal-800/60">
                    <span>🔁</span>
                    <span>Swap ONT</span>
                </a>
            </template>
            <button type="button"
                    @click="$wire.startEditName(activeItem.id, activeItem.onu_name || ''); closeQuickModal();"
                    class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-xl hover:bg-emerald-100 transition dark:text-emerald-300 dark:bg-emerald-900/30 dark:border-emerald-800/60 cursor-pointer">
                <span>✏️</span>
                <span>Ubah Nama</span>
            </button>
            <button type="button"
                    @click="$wire.editCustomer(activeItem.id, activeItem.customer_id || ''); closeQuickModal();"
                    class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium text-sky-700 bg-sky-50 border border-sky-200 rounded-xl hover:bg-sky-100 transition dark:text-sky-300 dark:bg-sky-900/30 dark:border-sky-800/60 cursor-pointer">
                <span>👤</span>
                <span>Tautkan Pelanggan</span>
            </button>
        </x-slot:utility>

        <x-slot:destructive>
            <button type="button"
                    @click="if (confirm('Yakin ingin menghapus ONU ' + (activeItem.serial_number || ('#' + activeItem.id)) + '? Data di dsBilling dan registrasi di perangkat fisik OLT akan dihapus bersamaan.')) { $wire.deleteOnu(activeItem.id); closeQuickModal(); }"
                    class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium text-rose-700 bg-rose-50 border border-rose-200 rounded-xl hover:bg-rose-100 transition dark:text-rose-300 dark:bg-rose-900/30 dark:border-rose-800/60 cursor-pointer">
                <span>🗑️</span>
                <span>Hapus ONU</span>
            </button>
        </x-slot:destructive>
    </x-quick-action-modal>
</div>
