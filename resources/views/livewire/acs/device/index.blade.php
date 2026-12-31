<div x-data="{
    quickModalOpen: false,
    activeItem: {},
    closeQuickModal() {
        this.quickModalOpen = false;
        this.activeItem = {};
    }
}" wire:init="pollLiveStatus" class="{{ $isNocLayout ? 'noc-bg noc-text h-full flex flex-col w-full min-w-0 max-w-full overflow-x-hidden' : 'min-w-0 max-w-full overflow-x-hidden' }}" style="{{ $isNocLayout ? 'background-color: #0a0e1a !important; min-height: 100vh;' : '' }}">
    <!-- Flash Messages -->
    <div class="mb-4 px-4 sm:px-0">
        @if(session()->has('success'))
            <div class="p-4 mb-4 text-sm text-emerald-800 rounded-lg bg-emerald-50 dark:bg-emerald-900/30 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800" role="alert">
                <span class="font-medium">Berhasil!</span> {{ session('success') }}
            </div>
        @endif
        @if(session()->has('error'))
            <div class="p-4 mb-4 text-sm text-rose-800 rounded-lg bg-rose-50 dark:bg-rose-900/30 dark:text-rose-400 border border-rose-200 dark:border-rose-800" role="alert">
                <span class="font-medium">Gagal!</span> {{ session('error') }}
            </div>
        @endif
        @if(session()->has('info'))
            <div class="p-4 mb-4 text-sm text-blue-800 rounded-lg bg-blue-50 dark:bg-blue-900/30 dark:text-blue-400 border border-blue-200 dark:border-blue-800" role="alert">
                <span class="font-medium">Info:</span> {{ session('info') }}
            </div>
        @endif
    </div>
  @include('livewire.acs._tabs')

  <div wire:poll.20s="pollLiveStatus" class="{{ $isNocLayout ? 'h-full flex flex-col' : 'space-y-5 pb-10' }}">
    
    {{-- TOOLBAR & FILTER --}}
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 bg-white dark:bg-slate-800 p-3 sm:p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm">
        <div class="flex items-center gap-1.5 sm:gap-2 pb-1 sm:pb-0 w-full lg:w-auto">
            <button wire:click="syncDevices" wire:loading.attr="disabled" class="inline-flex items-center justify-center px-2.5 sm:px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg shadow-sm shadow-indigo-200 dark:shadow-none transition-all whitespace-nowrap" title="Sinkronisasi Perangkat">
                <span wire:loading.remove wire:target="syncDevices" class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:18px">sync</span>
                <span wire:loading wire:target="syncDevices" class="material-symbols-outlined notranslate sm:mr-1.5 animate-spin" translate="no" style="font-size:18px">sync</span>
                <span class="hidden sm:inline">Sinkronisasi</span>
            </button>
            <button wire:click="export" class="inline-flex items-center justify-center px-2.5 sm:px-4 py-2 {{ $isNocLayout ? 'noc-panel-bg noc-text noc-border hover:brightness-110' : 'bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300' }} text-sm font-medium rounded-lg shadow-sm transition-all whitespace-nowrap" title="Export Data">
                <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:18px">download</span>
                <span class="hidden sm:inline">Export</span>
            </button>
            <button wire:click="deleteAllOfflineDevices" wire:confirm="Yakin ingin menghapus semua device ACS yang berstatus offline secara permanen dari aplikasi?" class="inline-flex items-center justify-center px-2.5 sm:px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white text-sm font-medium rounded-lg shadow-sm shadow-rose-200 dark:shadow-none transition-all whitespace-nowrap" title="Hapus Semua Perangkat Offline">
                <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:18px">delete_sweep</span>
                <span class="hidden sm:inline">Hapus Offline</span>
            </button>
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 text-xs font-semibold border border-emerald-200 dark:border-emerald-800" title="Status online/offline otomatis diperbarui setiap saat langsung dari GenieACS">
                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                <span class="hidden sm:inline">Live Otomatis</span>
            </span>
        </div>
        
        <div class="flex flex-col sm:flex-row sm:items-center gap-2.5 w-full lg:w-auto">
            {{-- Search --}}
            <div class="relative w-full sm:w-64">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">search</span>
                </span>
                <input type="text" wire:model.live.debounce.300ms="search"
                       placeholder="Cari SN, MAC, Model, IP PPPoE/TR069..."
                       class="w-full pl-9 pr-4 py-2 {{ $isNocLayout ? 'noc-panel-bg noc-text noc-border placeholder-gray-500 focus:ring-emerald-500 focus:border-transparent' : 'bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 placeholder-slate-400 focus:ring-indigo-500 focus:border-transparent dark:bg-slate-900 dark:text-slate-100' }} rounded-lg text-sm focus:outline-none focus:ring-2 transition-all">
            </div>
            
            {{-- Status Filter & PerPage --}}
            <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 w-full sm:w-auto">
                <select wire:model.live="filters.status"
                        class="w-full sm:w-auto pl-3 pr-8 py-2 {{ $isNocLayout ? 'noc-panel-bg noc-text noc-border focus:ring-emerald-500' : 'bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100' }} rounded-lg text-sm focus:outline-none focus:ring-2 cursor-pointer">
                    <option value="">Semua Status</option>
                    <option value="online">Online</option>
                    <option value="offline">Offline</option>
                </select>
                
                <select wire:model.live="perPage"
                        class="w-full sm:w-auto pl-3 pr-8 py-2 {{ $isNocLayout ? 'noc-panel-bg noc-text noc-border focus:ring-emerald-500' : 'bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100' }} rounded-lg text-sm focus:outline-none focus:ring-2 cursor-pointer">
                    <option value="20">20 / hal</option>
                    <option value="50">50 / hal</option>
                    <option value="100">100 / hal</option>
                    <option value="500">500 / hal</option>
                    <option value="999999">Semua</option>
                </select>
                
                @if($search || count(array_filter($filters)) > 0)
                <button wire:click="resetFilters"
                        title="Reset Filter"
                        class="col-span-2 sm:col-auto inline-flex items-center justify-center gap-1.5 px-2.5 sm:px-3 py-2 bg-red-50 dark:bg-red-900/30 hover:bg-red-100 dark:bg-red-900/50 dark:hover:bg-red-800/50 text-red-600 dark:text-red-400 rounded-lg text-sm font-medium transition-colors cursor-pointer whitespace-nowrap">
                    <span class="material-symbols-outlined notranslate sm:mr-1" translate="no" style="font-size:16px">filter_alt_off</span>
                    <span class="hidden sm:inline">Reset</span>
                </button>
                @endif
            </div>
        </div>
    </div>

    {{-- DATA TABLE --}}
    <div class="{{ $isNocLayout ? 'noc-panel-bg noc-border flex-1 overflow-auto noc-scroll' : 'bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm overflow-hidden' }}">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead>
                    <tr class="border-b {{ $isNocLayout ? 'noc-border noc-text bg-black/20' : 'border-slate-200 dark:border-slate-700 text-slate-500 dark:text-slate-400 bg-slate-50/80 dark:bg-slate-800/80' }} text-xs uppercase tracking-wider">
                        <th class="w-[95px] px-2 py-3 font-semibold whitespace-nowrap text-center">Aksi</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">Status</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">Nama Pelanggan</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">Serial Number</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">MAC Address</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">Model / Vendor</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">OLT / PON</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">IP Address</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">Optical Power</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">Software Ver.</th>
                    </tr>
                </thead>
                <tbody class="divide-y {{ $isNocLayout ? 'noc-divide noc-text' : 'divide-slate-100 dark:divide-slate-700/50 text-slate-700 dark:text-slate-300' }}">
                    @forelse($devices as $device)
                        @php
                            $st = strtolower($device->status ?? '');
                            $badge = match($st) {
                                'online' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400',
                                'stale' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-400',
                                default => 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-400',
                            };
                            $dot = match($st) {
                                'online' => 'bg-emerald-500',
                                'stale' => 'bg-amber-500',
                                default => 'bg-rose-500',
                            };
                            $cust = $device->resolved_customer ?? $device->customerService?->customer ?? $device->onu?->customer;
                            $uname = $device->customerService?->username ?? $device->onu?->customerService?->username;
                            $resolvedOlt = $device->olt ?? $device->onu?->olt ?? $device->resolved_olt;
                            $resolvedOnu = $device->onu ?? $device->resolved_onu;
                            $ponName = $resolvedOnu?->ponPort?->name 
                                ?? ($resolvedOnu?->pon_port ? 'PON ' . $resolvedOnu->pon_port : null);

                            $rawTr069 = $device->connection_request_url ? parse_url($device->connection_request_url, PHP_URL_HOST) : null;
                            $tr069Ip = ($rawTr069 && $rawTr069 !== '0.0.0.0' && filter_var($rawTr069, FILTER_VALIDATE_IP)) ? $rawTr069 : null;
                            $rawPpp = ($device->ip_address && $device->ip_address !== '0.0.0.0') ? $device->ip_address : null;
                            $pppoeIp = ($rawPpp && $rawPpp !== $tr069Ip) ? $rawPpp : null;
                            if (!$pppoeIp && $rawPpp && !$tr069Ip) {
                                $pppoeIp = $rawPpp;
                            }

                            $sigVal = ($device->signal !== null && $device->signal !== '') ? (float) $device->signal : null;
                            if ($sigVal === null || $sigVal == 0.0 || $sigVal > 0) {
                                $onuRecord = $device->resolved_onu ?? $device->onu ?? $device->customerService?->onu;
                                if (!empty($onuRecord?->rx_power_dbm) && (float)$onuRecord->rx_power_dbm < 0) {
                                    $sigVal = (float) $onuRecord->rx_power_dbm;
                                }
                            }
                            $sigFormatted = $sigVal !== null ? number_format($sigVal, 2) . ' dBm' : '-';

                            $vendorName = $device->vendor?->name ?? (is_string($device->vendor) ? $device->vendor : null) ?? '-';
                            $modelName = $device->model ?? '-';
                            $oltPonStr = ($resolvedOlt ? $resolvedOlt->name : '-') . ($ponName ? ' (' . $ponName . ')' : '');
                            $ipDisplay = ($pppoeIp ? 'PPP: ' . $pppoeIp : '') . ($pppoeIp && $tr069Ip ? ' | ' : '') . ($tr069Ip ? 'TR069: ' . $tr069Ip : '');
                            if (empty($ipDisplay)) {
                                $ipDisplay = '-';
                            }
                        @endphp
                        <tr wire:key="acs-dev-{{ $device->id }}" class="{{ $isNocLayout ? 'hover:bg-emerald-900/10' : 'hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50' }} transition-colors">
                            <td class="w-[95px] px-2 py-3 whitespace-nowrap text-center">
                                <button type="button"
                                        @click="activeItem = {
                                            id: {{ $device->id }},
                                            uuid: '{{ $device->uuid }}',
                                            code: '{{ $device->serial_number }}',
                                            title: '{{ addslashes($cust?->name ?? $modelName) }}',
                                            subtitle: '{{ addslashes($uname ? 'PPPoE: ' . $uname : ($device->mac_address ?? 'SN: ' . $device->serial_number)) }}',
                                            status: '{{ strtoupper($device->status ?? 'UNKNOWN') }}',
                                            status_class: '{{ $badge }}',
                                            status_dot_class: '{{ $dot }}',
                                            model: '{{ addslashes($modelName) }}',
                                            vendor: '{{ addslashes($vendorName) }}',
                                            mac: '{{ $device->mac_address ?? '-' }}',
                                            olt_pon: '{{ addslashes($oltPonStr) }}',
                                            ip: '{{ $ipDisplay }}',
                                            rx_power: '{{ $sigFormatted }}',
                                            software_version: '{{ addslashes($device->software_version ?? '-') }}',
                                            has_customer: {{ $cust ? 'true' : 'false' }},
                                            customer_name: '{{ addslashes($cust?->name ?? '') }}',
                                            detail_url: '{{ route($isNocLayout ? 'noc.acs.devices.show' : 'acs.devices.show', $device->id) }}',
                                            edit_url: '{{ route($isNocLayout ? 'noc.acs.devices.edit' : 'acs.devices.edit', $device->id) }}',
                                            onu_url: '{{ $resolvedOnu ? route('isp.onus.show', $resolvedOnu->id) : '' }}'
                                        }; quickModalOpen = true;"
                                        class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                    ⚡ Kelola
                                </button>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-medium uppercase tracking-wider {{ $badge }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $dot }}"></span>
                                    {{ $device->status }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                @if($cust)
                                    <div class="flex items-center justify-between gap-1 group">
                                        <div>
                                            <a href="{{ route('crm.customers.show', $cust->id) }}" class="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">
                                                {{ $cust->name }}
                                            </a>
                                            @if($uname)
                                                <div class="text-[11px] font-mono text-slate-500 dark:text-slate-400 flex items-center gap-1">
                                                    <span class="material-symbols-outlined notranslate text-slate-400" style="font-size:12px" translate="no">person</span>
                                                    {{ $uname }}
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                @else
                                    <span class="inline-flex items-center gap-1 text-xs text-slate-400 dark:text-slate-500 italic">
                                        <span class="material-symbols-outlined notranslate text-slate-400" style="font-size:13px" translate="no">link_off</span>
                                        Belum terikat
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-medium whitespace-nowrap">
                                <a href="{{ route($isNocLayout ? 'noc.acs.devices.show' : 'acs.devices.show', $device->id) }}"
                                   class="font-mono font-semibold {{ $isNocLayout ? 'text-emerald-400 hover:text-emerald-300' : 'text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-300' }} hover:underline transition-colors"
                                   title="Lihat Detail Perangkat">
                                    {{ $device->serial_number }}
                                </a>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs">{{ $device->mac_address ?? '-' }}</td>
                            <td class="px-4 py-3">
                                <div class="font-medium {{ $isNocLayout ? 'text-gray-100' : 'text-slate-900 dark:text-slate-100' }}">{{ $device->model ?? '-' }}</div>
                                <div class="text-[11px] {{ $isNocLayout ? 'text-gray-400' : 'text-slate-500 dark:text-slate-400' }}">{{ $device->vendor?->name ?? $device->vendor ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-3">
                                @php
                                    $resolvedOlt = $device->olt ?? $device->onu?->olt ?? $device->resolved_olt;
                                    $resolvedOnu = $device->onu ?? $device->resolved_onu;
                                    $ponName = $resolvedOnu?->ponPort?->name 
                                        ?? ($resolvedOnu?->pon_port ? 'PON ' . $resolvedOnu->pon_port : null);
                                @endphp
                                @if($resolvedOlt)
                                    <div class="font-medium text-xs {{ $isNocLayout ? 'text-gray-100' : 'text-slate-900 dark:text-slate-100' }}">
                                        <span class="inline-flex items-center gap-1">
                                            <span class="material-symbols-outlined notranslate text-indigo-500" style="font-size:14px" translate="no">hub</span>
                                            {{ $resolvedOlt->name }}
                                        </span>
                                    </div>
                                    @if($ponName)
                                        <div class="text-[11px] font-mono text-slate-500 dark:text-slate-400 mt-0.5">
                                            {{ $ponName }}
                                        </div>
                                    @endif
                                @else
                                    <span class="inline-flex items-center gap-1 text-xs text-slate-400 italic">
                                        <span class="material-symbols-outlined notranslate text-slate-400" style="font-size:13px" translate="no">router</span>
                                        -
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @php
                                    $rawTr069 = $device->connection_request_url ? parse_url($device->connection_request_url, PHP_URL_HOST) : null;
                                    $tr069Ip = ($rawTr069 && $rawTr069 !== '0.0.0.0' && filter_var($rawTr069, FILTER_VALIDATE_IP)) ? $rawTr069 : null;
                                    $rawPpp = ($device->ip_address && $device->ip_address !== '0.0.0.0') ? $device->ip_address : null;
                                    $pppoeIp = ($rawPpp && $rawPpp !== $tr069Ip) ? $rawPpp : null;
                                    if (!$pppoeIp && $rawPpp && !$tr069Ip) {
                                        $pppoeIp = $rawPpp;
                                    }
                                @endphp
                                @if($pppoeIp)
                                    <div class="font-mono text-xs font-semibold {{ $isNocLayout ? 'text-gray-100' : 'text-slate-900 dark:text-slate-100' }}" title="IP PPPoE">
                                        <span class="text-[10px] text-blue-500 font-bold uppercase mr-1">PPP:</span><x-ui.ip-link :ip="$pppoeIp" />
                                    </div>
                                @endif
                                @if($tr069Ip)
                                    <div class="font-mono text-[11px] text-slate-500 dark:text-slate-400 {{ $pppoeIp ? 'mt-0.5' : '' }}" title="IP TR-069">
                                        <span class="text-[10px] text-emerald-600 dark:text-emerald-400 font-bold uppercase mr-1">TR069:</span><x-ui.ip-link :ip="$tr069Ip" />
                                    </div>
                                @endif
                                @if(!$pppoeIp && !$tr069Ip)
                                    <span class="font-mono text-xs text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-mono text-xs">
                                @php
                                    $sigVal = ($device->signal !== null && $device->signal !== '') ? (float) $device->signal : null;
                                    // Fallback ke ONU jika signal di ACS device kosong, bernilai 0.0, atau anomali positif
                                    if ($sigVal === null || $sigVal == 0.0 || $sigVal > 0) {
                                        $onuRecord = $device->resolved_onu ?? $device->onu ?? $device->customerService?->onu;
                                        if (!empty($onuRecord?->rx_power_dbm) && (float)$onuRecord->rx_power_dbm < 0) {
                                            $sigVal = (float) $onuRecord->rx_power_dbm;
                                        }
                                    }
                                @endphp
                                @if($sigVal !== null)
                                    @php
                                        if ($sigVal < -26) {
                                            $sigBg = "bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-400 border border-rose-200 dark:border-rose-800"; // Buruk
                                        } elseif ($sigVal < -23) {
                                            $sigBg = "bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-400 border border-amber-200 dark:border-amber-800"; // Sedang
                                        } elseif ($sigVal <= -8) {
                                            $sigBg = "bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800"; // Bagus/Baik
                                        } else {
                                            $sigBg = "bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300";
                                        }
                                    @endphp
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold {{ $sigBg }}" title="Power RX (Redaman Optik)">
                                        {{ number_format($sigVal, 2) }} dBm
                                    </span>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">{{ $device->software_version ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-4 py-12 text-center">
                                <div class="flex flex-col items-center justify-center {{ $isNocLayout ? 'text-gray-400' : 'text-slate-500 dark:text-slate-400' }}">
                                    <span class="material-symbols-outlined notranslate {{ $isNocLayout ? 'text-gray-500' : 'text-slate-300 dark:text-slate-600 dark:text-slate-400' }} mb-3" translate="no" style="font-size:48px">router</span>
                                    <div class="text-sm font-medium {{ $isNocLayout ? 'text-gray-200' : 'text-slate-900 dark:text-slate-100' }}">Belum ada data Device</div>
                                    <div class="text-xs mt-1">Tambahkan device TR-069 baru untuk mulai monitoring.</div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($devices->hasPages())
            <div class="px-4 py-3 border-t {{ $isNocLayout ? 'noc-border noc-panel-bg' : 'border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/80' }}">
                {{ $devices->links() }}
            </div>
        @endif
    </div>
  </div>

    {{-- Quick Action Modal --}}
    <x-quick-action-modal
        model="quickModalOpen"
        on-close="closeQuickModal()"
    >
        <div class="space-y-3">
            {{-- Quick Action Buttons --}}
            <div class="grid grid-cols-2 gap-2">
                <button type="button"
                        @click="$wire.summon(activeItem.uuid); closeQuickModal();"
                        class="flex items-center justify-center gap-1.5 py-2 px-3 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg transition shadow-xs whitespace-nowrap cursor-pointer">
                    <span class="material-symbols-outlined notranslate text-base" translate="no">sensors</span>
                    <span>Summon</span>
                </button>
                <button type="button"
                        @click="if(confirm('Yakin ingin restart / reboot modem ' + activeItem.code + ' via TR-069?')) { $wire.reboot(activeItem.uuid); closeQuickModal(); }"
                        class="flex items-center justify-center gap-1.5 py-2 px-3 text-xs font-semibold text-amber-700 dark:text-amber-300 bg-amber-50 dark:bg-amber-900/30 hover:bg-amber-100 dark:hover:bg-amber-900/50 border border-amber-200 dark:border-amber-800 rounded-lg transition whitespace-nowrap cursor-pointer">
                    <span class="material-symbols-outlined notranslate text-base" translate="no">restart_alt</span>
                    <span>Reboot</span>
                </button>
            </div>

            <template x-if="activeItem.has_customer">
                <button type="button"
                        @click="if(confirm('Lepaskan kaitan pelanggan ' + activeItem.customer_name + ' dari perangkat ACS ini?')) { $wire.unlinkCustomer(activeItem.id); closeQuickModal(); }"
                        class="w-full flex items-center justify-center gap-1.5 py-1.5 px-3 text-xs font-medium text-rose-700 dark:text-rose-400 bg-rose-50 dark:bg-rose-950/40 hover:bg-rose-100 dark:hover:bg-rose-900/40 border border-rose-200 dark:border-rose-900/60 rounded-lg transition whitespace-nowrap cursor-pointer">
                    <span class="material-symbols-outlined notranslate text-sm" translate="no">link_off</span>
                    <span>Lepas Kaitan</span>
                </button>
            </template>

            {{-- Device Specs & Telemetry Summary --}}
            <div class="p-2.5 sm:p-3 bg-slate-50 dark:bg-slate-900/60 rounded-lg border border-slate-200 dark:border-slate-800 text-xs space-y-1.5">
                <div class="flex justify-between items-center gap-2 min-w-0">
                    <span class="text-slate-500 dark:text-slate-400 shrink-0">Model:</span>
                    <span class="font-semibold text-slate-800 dark:text-slate-200 truncate text-right" x-text="(activeItem.model || '-') + ' / ' + (activeItem.vendor || '-')"></span>
                </div>
                <div class="flex justify-between items-center gap-2 min-w-0">
                    <span class="text-slate-500 dark:text-slate-400 shrink-0">MAC:</span>
                    <span class="font-mono text-slate-800 dark:text-slate-200 truncate text-right" x-text="activeItem.mac || '-'"></span>
                </div>
                <div class="flex justify-between items-center gap-2 min-w-0">
                    <span class="text-slate-500 dark:text-slate-400 shrink-0">OLT / PON:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200 truncate text-right" x-text="activeItem.olt_pon || '-'"></span>
                </div>
                <div class="flex justify-between items-center gap-2 min-w-0">
                    <span class="text-slate-500 dark:text-slate-400 shrink-0">IP:</span>
                    <span class="font-mono text-slate-800 dark:text-slate-200 truncate text-right" x-text="activeItem.ip || '-'"></span>
                </div>
                <div class="flex justify-between items-center gap-2 min-w-0">
                    <span class="text-slate-500 dark:text-slate-400 shrink-0">RX Power:</span>
                    <span class="font-bold text-slate-800 dark:text-slate-200 truncate text-right" x-text="activeItem.rx_power || '-'"></span>
                </div>
                <div class="flex justify-between items-center gap-2 min-w-0">
                    <span class="text-slate-500 dark:text-slate-400 shrink-0">Firmware:</span>
                    <span class="font-mono text-slate-700 dark:text-slate-300 truncate text-right" x-text="activeItem.software_version || '-'"></span>
                </div>
            </div>
        </div>

        <x-slot:utility>
            <a :href="activeItem.detail_url" class="text-blue-600 dark:text-blue-400 hover:underline font-medium inline-flex items-center gap-1 whitespace-nowrap cursor-pointer">
                👁️ Detail
            </a>
            <a :href="activeItem.edit_url" class="text-slate-600 dark:text-slate-400 hover:underline font-medium inline-flex items-center gap-1 whitespace-nowrap cursor-pointer">
                ✏️ Edit
            </a>
            <template x-if="activeItem.onu_url">
                <a :href="activeItem.onu_url" class="text-indigo-600 dark:text-indigo-400 hover:underline font-medium inline-flex items-center gap-1 whitespace-nowrap cursor-pointer">
                    📟 ONU
                </a>
            </template>
        </x-slot:utility>

        <x-slot:destructive>
            <button type="button"
                    @click="if(confirm('Yakin ingin menghapus device ' + activeItem.code + ' dari dsBilling dan GenieACS?')) { $wire.delete(activeItem.id); closeQuickModal(); }"
                    class="text-red-600 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300 hover:underline font-medium whitespace-nowrap cursor-pointer">
                🗑️ Hapus
            </button>
        </x-slot:destructive>
    </x-quick-action-modal>
</div>

