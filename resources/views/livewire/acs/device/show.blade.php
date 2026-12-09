<div class="space-y-4 sm:space-y-5 pb-10 min-w-0 max-w-full overflow-x-hidden">
    {{-- SESSION ALERTS --}}
    @if(session('success'))
        <div class="flex items-center gap-2.5 px-3 sm:px-4 py-2.5 sm:py-3 bg-emerald-50 dark:bg-emerald-900/30 border border-emerald-200 rounded-xl text-emerald-700 dark:text-emerald-300 text-xs sm:text-sm font-medium">
            <span class="material-symbols-outlined notranslate shrink-0" translate="no" style="font-size:18px">check_circle</span>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session('warning'))
        <div class="flex items-center gap-2.5 px-3 sm:px-4 py-2.5 sm:py-3 bg-amber-50 dark:bg-amber-900/30 border border-amber-200 dark:border-amber-800 rounded-xl text-amber-800 dark:text-amber-300 text-xs sm:text-sm font-medium">
            <span class="material-symbols-outlined notranslate shrink-0" translate="no" style="font-size:18px">warning</span>
            <span>{{ session('warning') }}</span>
        </div>
    @endif
    @if(session('info'))
        <div class="flex items-center gap-2.5 px-3 sm:px-4 py-2.5 sm:py-3 bg-sky-50 dark:bg-sky-900/30 border border-sky-200 dark:border-sky-800 rounded-xl text-sky-800 dark:text-sky-300 text-xs sm:text-sm font-medium">
            <span class="material-symbols-outlined notranslate shrink-0" translate="no" style="font-size:18px">info</span>
            <span>{{ session('info') }}</span>
        </div>
    @endif
    @if(session('error') && !$showWanModal && !$showWifiModal && !$showPppoeModal && !$showSuperadminModal)
        <div class="flex items-center gap-2.5 px-3 sm:px-4 py-2.5 sm:py-3 bg-red-50 dark:bg-red-900/30 border border-red-200 rounded-xl text-red-700 text-xs sm:text-sm font-medium">
            <span class="material-symbols-outlined notranslate shrink-0" translate="no" style="font-size:18px">error</span>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    {{-- HEADER BAR --}}
    <div class="px-3 sm:px-5 py-3 sm:py-4 {{ $isNocLayout ? 'noc-panel-bg noc-border' : 'bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700' }} shadow-sm rounded-xl flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex items-start sm:items-center gap-2.5 sm:gap-3.5 min-w-0">
            <a href="{{ route('acs.devices.index') }}" class="p-1.5 sm:p-2 shrink-0 rounded-lg text-slate-500 dark:text-slate-400 hover:text-indigo-600 hover:bg-slate-100 dark:bg-slate-800 transition-colors" title="Kembali ke Daftar">
                <span class="material-symbols-outlined notranslate text-[20px] sm:text-[22px]" translate="no">arrow_back</span>
            </a>
            <div class="min-w-0 flex-1">
                <h1 class="text-base sm:text-xl font-bold text-slate-900 dark:text-slate-100 flex flex-wrap items-center gap-1.5 sm:gap-2">
                    <span class="truncate">{{ $device->serial_number ?? 'Device Detail' }}</span>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold uppercase tracking-wider {{ $device->status === 'online' ? 'bg-emerald-100 dark:bg-emerald-900/50 text-emerald-700 dark:text-emerald-300' : 'bg-rose-100 dark:bg-rose-900/50 text-rose-700' }}">
                        <span class="w-1.5 h-1.5 rounded-full {{ $device->status === 'online' ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                        {{ $device->status }}
                    </span>
                    <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider bg-purple-50 text-purple-700 dark:bg-purple-900/40 dark:text-purple-300 border border-purple-200 dark:border-purple-800">
                        {{ strtoupper($detectedVendor !== 'generic' ? $detectedVendor : ($device->vendor?->name ?? 'Generic')) }}
                    </span>
                </h1>
                <div class="text-[11px] sm:text-xs text-slate-500 dark:text-slate-400 font-mono mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                    <span>MAC: {{ $device->mac_address ?? '-' }}</span>
                    <span class="hidden sm:inline">|</span>
                    <span>IP: <x-ui.ip-link :ip="$device->ip_address" /></span>
                    <span class="hidden sm:inline">|</span>
                    <span class="truncate">{{ $hardwareMetrics['product_class'] ?? ($device->product_class ?? '-') }}</span>
                </div>
            </div>
        </div>
        <div class="grid grid-cols-2 sm:flex sm:flex-wrap sm:items-center gap-1.5 sm:gap-2 w-full lg:w-auto">
            <button wire:click="summonDevice" wire:loading.attr="disabled" class="w-full sm:w-auto min-h-[38px] inline-flex items-center justify-center px-2.5 py-2 sm:px-3 bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 dark:hover:bg-emerald-900/50 border border-emerald-200 dark:border-emerald-800 rounded-lg text-xs font-semibold transition-colors whitespace-nowrap disabled:opacity-50" title="Kirim Connection Request agar modem sinkron instan">
                <span wire:loading.remove wire:target="summonDevice" class="material-symbols-outlined notranslate mr-1 text-[16px]" translate="no">connect_without_contact</span>
                <span wire:loading wire:target="summonDevice" class="material-symbols-outlined notranslate animate-spin mr-1 text-[16px]" translate="no">refresh</span>
                <span>Summon</span>
            </button>
            <button wire:click="openWifiModal" class="w-full sm:w-auto min-h-[38px] inline-flex items-center justify-center px-2.5 py-2 sm:px-3 bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100 dark:hover:bg-indigo-900/50 border border-indigo-200 dark:border-indigo-800 rounded-lg text-xs font-semibold transition-colors whitespace-nowrap">
                <span class="material-symbols-outlined notranslate mr-1 text-[16px]" translate="no">wifi</span>
                <span>WiFi</span>
            </button>
            <button wire:click="openCreateWanModal" class="w-full sm:w-auto min-h-[38px] inline-flex items-center justify-center px-2.5 py-2 sm:px-3 bg-purple-50 dark:bg-purple-900/30 text-purple-700 dark:text-purple-300 hover:bg-purple-100 dark:hover:bg-purple-900/50 border border-purple-200 dark:border-purple-800 rounded-lg text-xs font-semibold transition-colors whitespace-nowrap">
                <span class="material-symbols-outlined notranslate mr-1 text-[16px]" translate="no">settings_ethernet</span>
                <span>WAN</span>
            </button>
            <button wire:click="rebootDevice" wire:confirm="Yakin ingin merestart modem ini dari jarak jauh?" class="w-full sm:w-auto min-h-[38px] inline-flex items-center justify-center px-2.5 py-2 sm:px-3 bg-amber-50 dark:bg-amber-900/30 text-amber-700 hover:bg-amber-100 dark:bg-amber-900/50 border border-amber-200 dark:border-amber-800 rounded-lg text-xs font-semibold transition-colors whitespace-nowrap">
                <span class="material-symbols-outlined notranslate mr-1 text-[16px]" translate="no">restart_alt</span>
                <span>Reboot</span>
            </button>
            <button wire:click="factoryResetDevice" wire:confirm="PERINGATAN! Yakin ingin FACTORY RESET modem ini? Semua konfigurasi akan hilang!" class="col-span-2 sm:col-span-1 w-full sm:w-auto min-h-[38px] inline-flex items-center justify-center px-2.5 py-2 sm:px-3 bg-rose-50 dark:bg-rose-900/30 text-rose-700 hover:bg-rose-100 dark:bg-rose-900/50 border border-rose-200 dark:border-rose-800 rounded-lg text-xs font-semibold transition-colors whitespace-nowrap">
                <span class="material-symbols-outlined notranslate mr-1 text-[16px]" translate="no">warning</span>
                <span>Reset</span>
            </button>
        </div>
    </div>

    {{-- EXECUTIVE KPI CARDS --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-2 sm:gap-3.5 min-w-0">
        {{-- RX Power --}}
        <div class="relative overflow-hidden min-w-0 rounded-xl border border-indigo-200 shadow-sm bg-gradient-to-br from-indigo-50 to-white dark:from-indigo-900/40 dark:to-slate-800 group">
            <div class="p-2.5 sm:p-3.5">
                <h3 class="text-[10px] sm:text-xs font-bold text-indigo-500 dark:text-indigo-400 uppercase tracking-wider mb-1 flex items-center gap-1 truncate">
                    <span class="material-symbols-outlined notranslate text-[14px] sm:text-[16px]" translate="no">cable</span> RX Power
                </h3>
                <div class="text-base sm:text-xl font-black {{ isset($deviceStatus['rx_power']) && floatval($deviceStatus['rx_power']) < -26 ? 'text-rose-600' : (isset($deviceStatus['rx_power']) && floatval($deviceStatus['rx_power']) !== 0.0 && floatval($deviceStatus['rx_power']) >= -24 ? 'text-emerald-600 dark:text-emerald-400' : 'text-indigo-700 dark:text-indigo-300') }} mb-0.5 truncate">
                    {{ $deviceStatus['rx_power'] ?? '-' }}
                </div>
                <div class="text-[10px] sm:text-[11px] text-slate-500 dark:text-slate-400 flex items-center justify-between gap-1">
                    <span class="truncate">Redaman</span>
                    @if(isset($deviceStatus['rx_power']) && $deviceStatus['rx_power'] !== '-')
                        @php $rxVal = floatval($deviceStatus['rx_power']); @endphp
                        @if($rxVal < -27)
                            <span class="text-[10px] font-bold text-rose-600 shrink-0">Kritis</span>
                        @elseif($rxVal < -24)
                            <span class="text-[10px] font-bold text-amber-500 shrink-0">Cukup</span>
                        @else
                            <span class="text-[10px] font-bold text-emerald-600 shrink-0">Bagus</span>
                        @endif
                    @endif
                </div>
            </div>
        </div>

        {{-- TX Power --}}
        <div class="relative overflow-hidden min-w-0 rounded-xl border border-sky-200 shadow-sm bg-gradient-to-br from-sky-50 to-white dark:from-sky-900/40 dark:to-slate-800 group">
            <div class="p-2.5 sm:p-3.5">
                <h3 class="text-[10px] sm:text-xs font-bold text-sky-500 dark:text-sky-400 uppercase tracking-wider mb-1 flex items-center gap-1 truncate">
                    <span class="material-symbols-outlined notranslate text-[14px] sm:text-[16px]" translate="no">sensors</span> TX Power
                </h3>
                <div class="text-base sm:text-xl font-black text-sky-700 dark:text-sky-300 mb-0.5 truncate">
                    {{ $deviceStatus['tx_power'] ?? '-' }}
                </div>
                <div class="text-[10px] sm:text-[11px] text-slate-500 dark:text-slate-400 truncate">Laser PON</div>
            </div>
        </div>

        {{-- PPPoE WAN --}}
        <div class="relative overflow-hidden min-w-0 rounded-xl border border-emerald-200 shadow-sm bg-gradient-to-br from-emerald-50 to-white dark:from-emerald-900/40 dark:to-slate-800 group" x-data="{ showPppoePass: false }">
            <div class="p-2.5 sm:p-3.5">
                <div class="flex items-center justify-between gap-1 mb-1">
                    <h3 class="text-[10px] sm:text-xs font-bold text-emerald-500 dark:text-emerald-400 uppercase tracking-wider flex items-center gap-1 truncate">
                        <span class="material-symbols-outlined notranslate text-[14px] sm:text-[16px]" translate="no">account_circle</span> PPPoE
                    </h3>
                    <button type="button" wire:click="openPppoeModal" class="p-0.5 sm:p-1 rounded-lg text-emerald-600 dark:text-emerald-400 hover:text-emerald-800 hover:bg-emerald-100 dark:hover:bg-emerald-900/50 transition-colors shrink-0" title="Ubah Akun PPPoE WAN">
                        <span class="material-symbols-outlined notranslate text-[14px]" translate="no">edit</span>
                    </button>
                </div>
                <div class="text-xs sm:text-sm font-bold text-emerald-700 dark:text-emerald-300 mb-0.5 truncate" title="{{ !empty($deviceStatus['pppoe_username']) && $deviceStatus['pppoe_username'] !== '-' ? $deviceStatus['pppoe_username'] : '-' }}">
                    {{ !empty($deviceStatus['pppoe_username']) && $deviceStatus['pppoe_username'] !== '-' ? $deviceStatus['pppoe_username'] : '-' }}
                </div>
                <div class="text-[10px] sm:text-[11px] text-slate-500 dark:text-slate-400 font-mono flex items-center justify-between gap-1 min-w-0">
                    <span class="shrink-0">Pass:</span>
                    @if(!empty($deviceStatus['pppoe_password']) && $deviceStatus['pppoe_password'] !== '-')
                        <div class="flex items-center gap-1 min-w-0">
                            <span x-text="showPppoePass ? '{{ $deviceStatus['pppoe_password'] }}' : '••••••••'" class="font-bold text-slate-700 dark:text-slate-300 truncate"></span>
                            <button type="button" @click="showPppoePass = !showPppoePass" class="text-emerald-600 hover:text-emerald-800 shrink-0">
                                <span class="material-symbols-outlined text-[13px]" x-text="showPppoePass ? 'visibility_off' : 'visibility'">visibility</span>
                            </button>
                        </div>
                    @else
                        <span class="font-bold text-slate-700 dark:text-slate-300">-</span>
                    @endif
                </div>
            </div>
        </div>

        {{-- Web GUI SuperAdmin --}}
        <div class="relative overflow-hidden min-w-0 rounded-xl border border-amber-200 shadow-sm bg-gradient-to-br from-amber-50 to-white dark:from-amber-900/40 dark:to-slate-800 group" x-data="{ showPass: false }">
            <div class="p-2.5 sm:p-3.5">
                <div class="flex items-center justify-between gap-1 mb-1">
                    <h3 class="text-[10px] sm:text-xs font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wider flex items-center gap-1 truncate">
                        <span class="material-symbols-outlined notranslate text-[14px] sm:text-[16px]" translate="no">admin_panel_settings</span> SuperAdmin
                    </h3>
                    <button type="button" wire:click="openSuperadminModal" class="p-0.5 sm:p-1 rounded-lg text-amber-600 dark:text-amber-400 hover:text-amber-800 hover:bg-amber-100 dark:hover:bg-amber-900/50 transition-colors shrink-0" title="Ubah Akun SuperAdmin Web">
                        <span class="material-symbols-outlined notranslate text-[14px]" translate="no">edit</span>
                    </button>
                </div>
                <div class="text-xs sm:text-sm font-black text-amber-800 dark:text-amber-200 mb-0.5 font-mono truncate" title="User: {{ $deviceStatus['superadmin_user'] ?? '-' }}">
                    {{ !empty($deviceStatus['superadmin_user']) && $deviceStatus['superadmin_user'] !== '-' ? $deviceStatus['superadmin_user'] : 'Belum terbaca' }}
                </div>
                <div class="text-[10px] sm:text-[11px] text-slate-600 dark:text-slate-400 font-mono flex items-center justify-between gap-1 min-w-0">
                    <span class="shrink-0">Pass:</span>
                    @if(!empty($deviceStatus['superadmin_password']) && $deviceStatus['superadmin_password'] !== '-')
                        <div class="flex items-center gap-1 min-w-0">
                            <span x-text="showPass ? '{{ $deviceStatus['superadmin_password'] }}' : '••••••••'" class="font-bold text-slate-800 dark:text-slate-200 truncate"></span>
                            <button type="button" @click="showPass = !showPass" class="text-amber-600 hover:text-amber-800 shrink-0">
                                <span class="material-symbols-outlined text-[13px]" x-text="showPass ? 'visibility_off' : 'visibility'">visibility</span>
                            </button>
                        </div>
                    @else
                        <span class="font-bold text-slate-600 dark:text-slate-400">Belum terbaca</span>
                    @endif
                </div>
            </div>
        </div>

        {{-- WiFi Network --}}
        <div class="col-span-2 lg:col-span-1 relative overflow-hidden min-w-0 rounded-xl border border-purple-200 shadow-sm bg-gradient-to-br from-purple-50 to-white dark:from-purple-900/40 dark:to-slate-800 group">
            <div class="p-2.5 sm:p-3.5">
                <h3 class="text-[10px] sm:text-xs font-bold text-purple-500 dark:text-purple-400 uppercase tracking-wider mb-1 flex items-center gap-1 truncate">
                    <span class="material-symbols-outlined notranslate text-[14px] sm:text-[16px]" translate="no">wifi</span> WiFi
                </h3>
                <div class="text-xs sm:text-sm font-bold text-purple-700 dark:text-purple-300 mb-0.5 truncate" title="{{ $deviceStatus['ssid_1'] ?? '-' }}">
                    {{ $deviceStatus['ssid_1'] ?? '-' }}
                </div>
                <div class="text-[10px] sm:text-[11px] text-slate-500 dark:text-slate-400 font-mono truncate" title="5G: {{ $deviceStatus['ssid_2'] ?? '-' }}">
                    5G: {{ (!empty($deviceStatus['ssid_2']) && $deviceStatus['ssid_2'] !== '-') ? $deviceStatus['ssid_2'] : 'Off' }}
                </div>
            </div>
        </div>
    </div>

    {{-- NAVIGATION TABS BAR --}}
    <div class="border-b border-slate-200 dark:border-slate-700 overflow-x-auto max-w-full min-w-0">
        <nav class="flex space-x-1 sm:space-x-3 min-w-max" aria-label="Tabs">
            @php
                $tabs = [
                    'overview' => ['label' => 'Overview', 'icon' => 'dashboard'],
                    'wan' => ['label' => 'WAN', 'icon' => 'settings_ethernet', 'badge' => count($wanConnections)],
                    'hardware' => ['label' => 'Hardware', 'icon' => 'memory'],
                    'optical' => ['label' => 'Optik', 'icon' => 'cable'],
                    'wifi' => ['label' => 'WiFi', 'icon' => 'wifi'],
                    'clients' => ['label' => 'Klien', 'icon' => 'devices', 'badge' => count($connectedDevices)],
                    'topology' => ['label' => 'Topologi', 'icon' => 'account_tree'],
                    'tasks' => ['label' => 'Tugas', 'icon' => 'history', 'badge' => count($recentTasks)],
                ];
            @endphp

            @foreach($tabs as $tabKey => $tab)
                @php $isActive = ($activeTab === $tabKey); @endphp
                <button wire:click="setTab('{{ $tabKey }}')"
                    class="group inline-flex items-center gap-1.5 py-2.5 px-2.5 sm:px-3.5 border-b-2 font-bold text-[11px] sm:text-xs whitespace-nowrap transition-colors {{ $isActive ? 'border-purple-600 text-purple-600 dark:text-purple-400 dark:border-purple-400' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 dark:text-slate-400 dark:hover:text-slate-200' }}">
                    <span class="material-symbols-outlined text-[16px] sm:text-[18px] notranslate {{ $isActive ? 'text-purple-600 dark:text-purple-400' : 'text-slate-400 group-hover:text-slate-600' }}" translate="no">{{ $tab['icon'] }}</span>
                    <span>{{ $tab['label'] }}</span>
                    @if(isset($tab['badge']) && $tab['badge'] > 0)
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold {{ $isActive ? 'bg-purple-100 text-purple-700 dark:bg-purple-900/60 dark:text-purple-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400' }}">
                            {{ $tab['badge'] }}
                        </span>
                    @endif
                </button>
            @endforeach
        </nav>
    </div>

    {{-- TAB 1: OVERVIEW --}}
    @if($activeTab === 'overview')
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 sm:gap-6 min-w-0">
        {{-- Device Details Table --}}
        <div class="xl:col-span-1 space-y-4 min-w-0">
            <div class="{{ $isNocLayout ? 'noc-panel-bg noc-border' : 'bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700' }} rounded-xl shadow-sm overflow-hidden">
                <div class="px-3.5 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 dark:border-slate-700 {{ $isNocLayout ? 'noc-panel-bg noc-text' : 'bg-slate-50 dark:bg-slate-900/50' }} font-semibold text-xs sm:text-sm text-slate-800 dark:text-slate-200 flex items-center gap-2">
                    <span class="material-symbols-outlined notranslate text-slate-400" translate="no" style="font-size:18px">info</span>
                    <span>Info Sistem</span>
                </div>
                <div class="divide-y divide-slate-100 dark:divide-slate-700 text-xs">
                    <div class="p-2.5 sm:p-3 flex justify-between items-center gap-2 min-w-0 bg-indigo-50/50 dark:bg-indigo-900/10">
                        <span class="text-slate-500 dark:text-slate-400 font-medium shrink-0">Pelanggan</span>
                        <span class="font-bold text-indigo-700 dark:text-indigo-400 truncate text-right" title="{{ $deviceStatus['customer_name'] ?? '-' }}">{{ $deviceStatus['customer_name'] ?? '-' }}</span>
                    </div>
                    <div class="p-2.5 sm:p-3 flex justify-between items-center gap-2 min-w-0">
                        <span class="text-slate-500 dark:text-slate-400 shrink-0">Vendor</span>
                        <span class="font-medium text-slate-900 dark:text-slate-100 truncate text-right">{{ $hardwareMetrics['manufacturer'] ?? ($device->manufacturer ?? '-') }}</span>
                    </div>
                    <div class="p-2.5 sm:p-3 flex justify-between items-center gap-2 min-w-0">
                        <span class="text-slate-500 dark:text-slate-400 shrink-0">Model</span>
                        <span class="font-medium text-slate-900 dark:text-slate-100 truncate text-right">{{ $hardwareMetrics['product_class'] ?? ($device->product_class ?? '-') }}</span>
                    </div>
                    <div class="p-2.5 sm:p-3 flex justify-between items-center gap-2 min-w-0">
                        <span class="text-slate-500 dark:text-slate-400 shrink-0">Hardware</span>
                        <span class="font-medium text-slate-900 dark:text-slate-100 truncate text-right">{{ $hardwareMetrics['hardware_version'] ?? ($device->hardware_version ?? '-') }}</span>
                    </div>
                    <div class="p-2.5 sm:p-3 flex justify-between items-center gap-2 min-w-0">
                        <span class="text-slate-500 dark:text-slate-400 shrink-0">Firmware</span>
                        <span class="font-medium text-slate-900 dark:text-slate-100 font-mono truncate text-right">{{ $hardwareMetrics['software_version'] ?? ($device->software_version ?? '-') }}</span>
                    </div>
                    <div class="p-2.5 sm:p-3 flex justify-between items-center gap-2 min-w-0">
                        <span class="text-slate-500 dark:text-slate-400 shrink-0">Uptime</span>
                        <span class="font-medium text-slate-900 dark:text-slate-100 font-mono truncate text-right">{{ $hardwareMetrics['uptime_display'] ?? '-' }}</span>
                    </div>
                    <div class="p-2.5 sm:p-3 flex justify-between items-center gap-2 min-w-0">
                        <span class="text-slate-500 dark:text-slate-400 shrink-0">Last Inform</span>
                        <span class="font-medium text-slate-900 dark:text-slate-100 truncate text-right">{{ $device->last_inform?->format('d/m/Y H:i') ?? '-' }}</span>
                    </div>
                    <div class="p-2.5 sm:p-3 flex justify-between items-center gap-2 min-w-0 bg-indigo-50/50 dark:bg-indigo-900/10">
                        <span class="text-slate-500 dark:text-slate-400 font-medium shrink-0">WAN IP</span>
                        <span class="font-bold text-indigo-700 dark:text-indigo-400 truncate text-right">{{ $deviceStatus['wan_ip'] ?? '-' }}</span>
                    </div>
                    <div class="p-2.5 sm:p-3 flex justify-between items-center gap-2 min-w-0 bg-indigo-50/50 dark:bg-indigo-900/10">
                        <span class="text-slate-500 dark:text-slate-400 font-medium shrink-0">WAN MAC</span>
                        <span class="font-mono text-xs font-bold text-slate-700 dark:text-slate-300 truncate text-right">{{ $deviceStatus['wan_mac'] ?? '-' }}</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Connected Clients Snapshot --}}
        <div class="xl:col-span-2 space-y-4 min-w-0">
            <div class="{{ $isNocLayout ? 'noc-panel-bg noc-border' : 'bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700' }} rounded-xl shadow-sm overflow-hidden flex flex-col h-full">
                <div class="px-3.5 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 dark:border-slate-700 {{ $isNocLayout ? 'noc-panel-bg noc-text' : 'bg-slate-50 dark:bg-slate-900/50' }} font-semibold text-xs sm:text-sm text-slate-800 dark:text-slate-200 flex items-center justify-between gap-2">
                    <div class="flex items-center gap-1.5 min-w-0">
                        <span class="material-symbols-outlined notranslate text-emerald-500 dark:text-emerald-400 shrink-0" translate="no" style="font-size:18px">devices</span>
                        <span class="truncate">Klien Tersambung</span>
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300 shrink-0">
                            {{ count($connectedDevices ?? []) }}
                        </span>
                    </div>
                    <button wire:click="loadConnectedDevices" wire:loading.attr="disabled" class="text-[11px] sm:text-xs font-semibold text-indigo-600 hover:text-indigo-700 dark:text-indigo-300 flex items-center gap-1 px-2 py-1 rounded-lg hover:bg-indigo-50 dark:hover:bg-indigo-950/40 transition-colors whitespace-nowrap shrink-0 disabled:opacity-50">
                        <span wire:loading.remove wire:target="loadConnectedDevices" class="material-symbols-outlined notranslate text-[15px]" translate="no">refresh</span>
                        <span wire:loading wire:target="loadConnectedDevices" class="material-symbols-outlined animate-spin text-[15px]">progress_activity</span>
                        <span wire:loading.remove wire:target="loadConnectedDevices">Refresh</span>
                        <span wire:loading wire:target="loadConnectedDevices">Loading...</span>
                    </button>
                </div>
                <div class="overflow-x-auto flex-1">
                    <table class="w-full text-xs text-left">
                        <thead class="{{ $isNocLayout ? 'noc-panel-bg noc-text' : 'bg-slate-50 dark:bg-slate-900/50' }} uppercase text-slate-500 dark:text-slate-400">
                            <tr>
                                <th class="px-3 sm:px-4 py-2.5 font-semibold">Hostname</th>
                                <th class="px-3 sm:px-4 py-2.5 font-semibold">IP</th>
                                <th class="px-3 sm:px-4 py-2.5 font-semibold">MAC</th>
                                <th class="px-3 sm:px-4 py-2.5 font-semibold">Tipe</th>
                                <th class="px-3 sm:px-4 py-2.5 font-semibold text-right">Sinyal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                            @forelse(array_slice($connectedDevices ?? [], 0, 5) as $host)
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-900/40 transition-colors">
                                    <td class="px-3 sm:px-4 py-2.5 font-medium text-slate-900 dark:text-slate-100">
                                        <div class="flex items-center gap-1.5">
                                            @if(str_contains(strtolower($host['InterfaceType'] ?? ''), 'lan') || ($host['Layer1Interface'] ?? '') === 'Ethernet')
                                                <span class="material-symbols-outlined text-blue-500 text-[16px]">lan</span>
                                            @else
                                                <span class="material-symbols-outlined text-indigo-500 text-[16px]">wifi</span>
                                            @endif
                                            <span class="truncate max-w-[130px] sm:max-w-[160px]" title="{{ $host['HostName'] ?? 'Klien' }}">
                                                {{ $host['HostName'] ?? 'Klien' }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-3 sm:px-4 py-2.5 font-mono text-slate-700 dark:text-slate-300 whitespace-nowrap">{{ $host['IPAddress'] ?? '-' }}</td>
                                    <td class="px-3 sm:px-4 py-2.5 font-mono text-slate-500 dark:text-slate-400 whitespace-nowrap">{{ $host['MACAddress'] ?? '-' }}</td>
                                    <td class="px-3 sm:px-4 py-2.5">
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-indigo-50 text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-300">
                                            {{ $host['InterfaceType'] ?? $host['Layer1Interface'] ?? 'WiFi' }}
                                        </span>
                                    </td>
                                    <td class="px-3 sm:px-4 py-2.5 text-right font-mono whitespace-nowrap">{{ $host['RSSI'] ?? '-' }} dBm</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-8 text-center text-slate-400">
                                        <span class="material-symbols-outlined notranslate text-3xl mb-1 text-slate-300" translate="no">wifi_tethering_off</span>
                                        <p>Tidak ada perangkat yang terhubung</p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- TAB 2: WAN CONFIGURATION (DYNAMIC CRUD) --}}
    @if($activeTab === 'wan')
    <div class="space-y-3 sm:space-y-4">
        {{-- WAN Toolbar & Subtabs --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 p-3 sm:p-4 rounded-xl border border-purple-200 dark:border-purple-800/60 bg-purple-50/30 dark:bg-purple-950/20">
            <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                <button wire:click="setWanSubTab('ppp')" class="px-2.5 sm:px-3.5 py-1.5 rounded-lg text-[11px] sm:text-xs font-bold transition-colors whitespace-nowrap {{ $wanSubTab === 'ppp' ? 'bg-purple-600 text-white shadow-sm' : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700' }}">
                    WAN PPP ({{ count(array_filter($wanConnections, fn($w) => $w['type'] === 'PPPoE')) }})
                </button>
                <button wire:click="setWanSubTab('ip')" class="px-2.5 sm:px-3.5 py-1.5 rounded-lg text-[11px] sm:text-xs font-bold transition-colors whitespace-nowrap {{ $wanSubTab === 'ip' ? 'bg-purple-600 text-white shadow-sm' : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700' }}">
                    WAN IP / Bridge ({{ count(array_filter($wanConnections, fn($w) => $w['type'] !== 'PPPoE')) }})
                </button>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                <button wire:click="refreshWan" wire:loading.attr="disabled" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] sm:text-xs font-semibold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 whitespace-nowrap transition-colors" title="Kirim instruksi refresh TR-069 ke modem">
                    <span wire:loading.remove wire:target="refreshWan" class="material-symbols-outlined text-[15px]">refresh</span>
                    <span wire:loading wire:target="refreshWan" class="material-symbols-outlined animate-spin text-[15px]">progress_activity</span>
                    <span>Refresh</span>
                </button>
                <button wire:click="openCreateWanModal" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-[11px] sm:text-xs font-bold text-white bg-purple-600 hover:bg-purple-700 shadow-sm whitespace-nowrap transition-colors">
                    <span class="material-symbols-outlined text-[15px]">add</span>
                    <span>Tambah WAN</span>
                </button>
            </div>
        </div>

        {{-- Dynamic WAN Connections Table --}}
        <div class="overflow-x-auto border border-slate-200 dark:border-slate-700 rounded-xl bg-white dark:bg-slate-800 shadow-sm">
            <table class="w-full text-left text-xs text-slate-600 dark:text-slate-300">
                <thead class="uppercase tracking-wider font-bold text-[10px] bg-slate-50 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-700 text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3">Nama Koneksi</th>
                        <th class="px-4 py-3">Tipe & Mode</th>
                        <th class="px-4 py-3 text-center">VLAN</th>
                        <th class="px-4 py-3 text-center">NAT</th>
                        <th class="px-4 py-3 text-center">Status & Kesesuaian</th>
                        <th class="px-4 py-3">Kredensial & Service</th>
                        <th class="px-4 py-3">Port Binding</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                    @php
                        $filteredWans = array_filter($wanConnections, function($w) use ($wanSubTab) {
                            return ($wanSubTab === 'ppp') ? ($w['type'] === 'PPPoE') : ($w['type'] !== 'PPPoE');
                        });
                    @endphp

                    @forelse($filteredWans as $wan)
                    <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-900/30 transition-colors">
                        <td class="px-4 py-3 font-medium text-slate-900 dark:text-slate-100">
                            <div class="font-mono font-semibold">{{ $wan['name'] }}</div>
                            <div class="text-[10px] text-slate-400 truncate max-w-[220px]" title="{{ $wan['fullPath'] }}">{{ $wan['fullPath'] }}</div>
                        </td>
                        <td class="px-4 py-3">
                            @php
                                $isBridge = str_contains($wan['mode_label'] ?? '', 'Bridge');
                                $badgeColor = $isBridge 
                                    ? 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/50 dark:text-amber-400 dark:border-amber-800' 
                                    : 'bg-purple-50 text-purple-700 border-purple-200 dark:bg-purple-950/50 dark:text-purple-400 dark:border-purple-800';
                            @endphp
                            <span class="inline-block px-2 py-0.5 rounded-md text-[10px] font-bold border {{ $badgeColor }}">
                                {{ $wan['mode_label'] ?? $wan['type'] }}
                            </span>
                            @if(!empty($wan['connection_type']) && $wan['connection_type'] !== '-')
                                <div class="text-[10px] text-slate-400 font-mono mt-0.5">{{ $wan['connection_type'] }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center font-mono font-bold text-slate-800 dark:text-slate-200">
                            @if($wan['vlan'])
                                <span class="px-2 py-0.5 bg-slate-100 dark:bg-slate-700 rounded text-purple-600 dark:text-purple-400">{{ $wan['vlan'] }}</span>
                            @else
                                <span class="text-slate-400">Untagged</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            @if($wan['nat'])
                                <span class="text-emerald-500 material-symbols-outlined text-[18px]" title="NAT Aktif">check_circle</span>
                            @else
                                <span class="text-slate-300 dark:text-slate-600 material-symbols-outlined text-[18px]" title="NAT Nonaktif">cancel</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            @php
                                $wanLinkStatus = (string) ($wan['connection_status'] ?? ($wan['status'] ?? ''));
                                $wanLinkLower = strtolower($wanLinkStatus);
                                $wanIsUp = in_array($wanLinkLower, ['connected', 'up'], true);
                                $wanIsConnecting = str_contains($wanLinkLower, 'connecting') || str_contains($wanLinkLower, 'authenticating');
                                $wanIsDisabled = empty($wan['enable']) || $wanLinkLower === 'disabled';
                                $linkBadgeClass = $wanIsUp
                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-400 dark:border-emerald-800'
                                    : ($wanIsConnecting
                                        ? 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/50 dark:text-amber-400 dark:border-amber-800'
                                        : ($wanIsDisabled
                                            ? 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700'
                                            : 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/50 dark:text-rose-400 dark:border-rose-800'));
                                $linkDotClass = $wanIsUp ? 'bg-emerald-500' : ($wanIsConnecting ? 'bg-amber-500' : ($wanIsDisabled ? 'bg-slate-400' : 'bg-rose-500'));
                            @endphp
                            <div class="inline-flex flex-col items-center gap-1">
                                @if($wanLinkStatus !== '' && $wanLinkLower !== 'unknown')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $linkBadgeClass }}" title="{{ $wan['last_error'] ?? ($wan['uptime_formatted'] ? 'Uptime: ' . $wan['uptime_formatted'] : '') }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $linkDotClass }}"></span>
                                        <span>{{ $wanLinkStatus }}</span>
                                    </span>
                                @endif
                                @if(($wan['desired_status'] ?? '') === 'Mismatch')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-950/50 dark:text-rose-400 dark:border-rose-800" title="{{ implode('; ', $wan['mismatch_details'] ?? []) }}">
                                        <span class="material-symbols-outlined text-[13px]">warning</span>
                                        <span>Mismatch</span>
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-400 dark:border-emerald-800">
                                        <span class="material-symbols-outlined text-[13px]">check</span>
                                        <span>Actual</span>
                                    </span>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3 text-[11px] space-y-0.5">
                            @if($wan['username'])
                                <div><span class="text-slate-400 font-medium">User:</span> <span class="font-mono font-semibold text-slate-800 dark:text-slate-200">{{ $wan['username'] }}</span></div>
                            @endif
                            <div><span class="text-slate-400 font-medium">Service:</span> <span class="font-semibold text-purple-600 dark:text-purple-400">{{ $wan['service_list'] }}</span></div>
                            @if(!empty($wan['ip_address']))
                                <div><span class="text-slate-400 font-medium">IP:</span> <span class="font-mono">{{ $wan['ip_address'] }}</span></div>
                            @endif
                            @if(!empty($wan['uptime_formatted']))
                                <div class="text-[10px] text-slate-400">Uptime: {{ $wan['uptime_formatted'] }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-[11px]">
                            @if($wan['port_bind'])
                                <div class="truncate max-w-[220px]" title="{{ $wan['port_bind'] }}">
                                    <span class="text-slate-600 dark:text-slate-300 font-mono">{{ $wan['port_bind'] }}</span>
                                </div>
                            @else
                                <span class="text-slate-400 italic">Semua Port Default</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <button wire:click="openEditWanModal('{{ $wan['fullPath'] }}')" class="px-2.5 py-1 text-xs font-semibold text-purple-600 hover:text-purple-800 dark:text-purple-400 dark:hover:text-purple-300 rounded hover:bg-purple-50 dark:hover:bg-purple-950/40 transition-colors">
                                    Edit
                                </button>
                                @if(!$wan['is_tr069'])
                                    <button wire:click="deleteWan('{{ $wan['fullPath'] }}')" 
                                            wire:confirm="Apakah Anda yakin ingin menghapus koneksi WAN '{{ $wan['name'] }}'? Perintah penghapusan akan dikirim ke modem."
                                            class="px-2.5 py-1 text-xs font-semibold text-rose-600 hover:text-rose-800 dark:text-rose-400 dark:hover:text-rose-300 rounded hover:bg-rose-50 dark:hover:bg-rose-950/40 transition-colors"
                                            title="Hapus Koneksi WAN ini">
                                        Hapus
                                    </button>
                                @else
                                    <span class="px-2 py-0.5 text-[10px] font-semibold text-slate-400 dark:text-slate-500 bg-slate-100 dark:bg-slate-800 rounded cursor-not-allowed" title="Koneksi TR-069 dilindungi">
                                        Terkunci
                                    </span>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-slate-400">
                            <span class="material-symbols-outlined text-[36px] text-slate-300 dark:text-slate-600 mb-1">wifi_off</span>
                            <p class="font-medium text-slate-600 dark:text-slate-300">Tidak ada koneksi WAN pada tab ini.</p>
                            <p class="text-[11px] text-slate-400">Klik tombol <strong>+ Tambah WAN Baru</strong> untuk mengonfigurasi koneksi baru.</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- LAN Port Binding Engine Status Card --}}
        @if(!empty($portBindings['ports']))
        <div class="p-3 sm:p-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-sm space-y-3">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <h4 class="text-xs font-bold text-slate-900 dark:text-slate-100 uppercase tracking-wider flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-purple-600 text-[16px]">lan</span>
                        Port Binding LAN (LAN1 - LAN4)
                    </h4>
                    <p class="text-[11px] text-slate-400">Relasi port fisik LAN dengan interface WAN.</p>
                </div>
                <span class="self-start sm:self-auto text-[10px] sm:text-[11px] font-mono font-semibold px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300">
                    Vendor: {{ strtoupper($portBindings['vendor'] ?? $detectedVendor) }}
                </span>
            </div>

            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 sm:gap-3">
                @foreach($portBindings['ports'] as $portKey => $port)
                <div class="p-2.5 sm:p-3 rounded-lg border min-w-0 {{ $port['is_bound'] ? 'border-purple-200 bg-purple-50/20 dark:border-purple-900/40 dark:bg-purple-950/10' : 'border-slate-200 bg-slate-50/40 dark:border-slate-700 dark:bg-slate-900/30' }}">
                    <div class="flex items-center justify-between gap-1 mb-1">
                        <span class="font-bold text-xs text-slate-800 dark:text-slate-200 flex items-center gap-1 truncate">
                            <span class="material-symbols-outlined text-[15px] {{ $port['is_bound'] ? 'text-purple-600' : 'text-slate-400' }}">router</span>
                            {{ $portKey }}
                        </span>
                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold shrink-0 {{ $port['is_bound'] ? 'bg-purple-100 text-purple-800 dark:bg-purple-900/60 dark:text-purple-300' : 'bg-slate-100 text-slate-500 dark:bg-slate-700 dark:text-slate-400' }}">
                            {{ $port['is_bound'] ? 'Bound' : 'Free' }}
                        </span>
                    </div>
                    <div class="text-[11px] text-slate-600 dark:text-slate-300 font-medium truncate" title="{{ $port['bound_wan_name'] }}">
                        {{ $port['bound_wan_name'] }}
                    </div>
                    <div class="mt-1 flex items-center justify-between text-[10px] text-slate-400 font-mono gap-1">
                        <span class="truncate">{{ $port['speed'] }}</span>
                        @if($port['vlan'])
                            <span class="text-purple-600 dark:text-purple-400 font-bold shrink-0">V{{ $port['vlan'] }}</span>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
        </div>
        @endif
    </div>
    @endif

    {{-- TAB 3: HARDWARE MONITORING & DIAGNOSTICS --}}
    @if($activeTab === 'hardware')
    <div class="space-y-4 sm:space-y-5">
        {{-- Action Bar --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 p-3 sm:p-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-sm">
            <div>
                <h3 class="text-xs sm:text-sm font-bold text-slate-900 dark:text-slate-100 flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-purple-600 text-[18px]">memory</span>
                    Telemetri Hardware ONT
                </h3>
                <p class="text-[11px] sm:text-xs text-slate-400">CPU, RAM, suhu & uptime via TR-069.</p>
            </div>
            <button wire:click="refreshHardware" wire:loading.attr="disabled" class="self-start sm:self-auto inline-flex items-center gap-1 px-2.5 sm:px-3 py-1.5 rounded-lg text-[11px] sm:text-xs font-bold text-slate-700 dark:text-slate-200 bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 dark:hover:bg-slate-600 whitespace-nowrap transition-colors">
                <span wire:loading.remove wire:target="refreshHardware" class="material-symbols-outlined text-[15px]">refresh</span>
                <span wire:loading wire:target="refreshHardware" class="material-symbols-outlined animate-spin text-[15px]">progress_activity</span>
                <span>Refresh</span>
            </button>
        </div>

        {{-- 4 Metric Cards --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 sm:gap-3.5">
            {{-- CPU Utilization --}}
            <div class="p-2.5 sm:p-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-sm space-y-1.5 min-w-0">
                <div class="flex items-center justify-between gap-1">
                    <span class="text-[10px] sm:text-xs font-bold text-slate-500 uppercase tracking-wider flex items-center gap-1 truncate">
                        <span class="material-symbols-outlined text-blue-500 text-[16px]">speed</span>
                        CPU
                    </span>
                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase shrink-0 {{ $hardwareMetrics['cpu_status'] === 'supported' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-slate-100 text-slate-500 dark:bg-slate-700 dark:text-slate-400' }}">
                        {{ $hardwareMetrics['cpu_status'] === 'supported' ? 'OK' : 'N/A' }}
                    </span>
                </div>
                <div class="text-base sm:text-2xl font-black text-slate-900 dark:text-slate-100 truncate">
                    {{ $hardwareMetrics['cpu_usage_display'] ?? 'N/A' }}
                </div>
                @if($hardwareMetrics['cpu_usage'] !== null)
                <div class="w-full bg-slate-100 dark:bg-slate-700 rounded-full h-1.5 sm:h-2">
                    <div class="bg-blue-600 h-1.5 sm:h-2 rounded-full" style="width: {{ min(100, max(0, (float)$hardwareMetrics['cpu_usage'])) }}%"></div>
                </div>
                @endif
                <p class="text-[10px] sm:text-[11px] text-slate-400 truncate">Beban prosesor</p>
            </div>

            {{-- CPU Temperature --}}
            <div class="p-2.5 sm:p-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-sm space-y-1.5 min-w-0">
                <div class="flex items-center justify-between gap-1">
                    <span class="text-[10px] sm:text-xs font-bold text-slate-500 uppercase tracking-wider flex items-center gap-1 truncate">
                        <span class="material-symbols-outlined text-rose-500 text-[16px]">device_thermostat</span>
                        Suhu
                    </span>
                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase shrink-0 {{ $hardwareMetrics['temperature_status'] === 'supported' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-slate-100 text-slate-500 dark:bg-slate-700 dark:text-slate-400' }}">
                        {{ $hardwareMetrics['temperature_status'] === 'supported' ? 'OK' : 'N/A' }}
                    </span>
                </div>
                <div class="text-base sm:text-2xl font-black text-slate-900 dark:text-slate-100 truncate">
                    {{ $hardwareMetrics['temperature_display'] ?? 'N/A' }}
                </div>
                <p class="text-[10px] sm:text-[11px] text-slate-400 truncate">Sensor suhu chip ONT</p>
            </div>

            {{-- RAM Utilization --}}
            <div class="p-2.5 sm:p-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-sm space-y-1.5 min-w-0">
                <div class="flex items-center justify-between gap-1">
                    <span class="text-[10px] sm:text-xs font-bold text-slate-500 uppercase tracking-wider flex items-center gap-1 truncate">
                        <span class="material-symbols-outlined text-purple-500 text-[16px]">memory</span>
                        RAM
                    </span>
                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase shrink-0 {{ $hardwareMetrics['ram_status'] === 'supported' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-slate-100 text-slate-500 dark:bg-slate-700 dark:text-slate-400' }}">
                        {{ $hardwareMetrics['ram_status'] === 'supported' ? 'OK' : 'N/A' }}
                    </span>
                </div>
                <div class="text-base sm:text-2xl font-black text-slate-900 dark:text-slate-100 truncate">
                    {{ $hardwareMetrics['ram_usage_display'] ?? 'N/A' }}
                </div>
                @if($hardwareMetrics['ram_total_display'])
                    <div class="text-[10px] sm:text-[11px] text-slate-500 font-mono truncate">{{ $hardwareMetrics['ram_total_display'] }} | {{ $hardwareMetrics['ram_free_display'] ?? '-' }}</div>
                @else
                    <p class="text-[10px] sm:text-[11px] text-slate-400 truncate">Memori operasional</p>
                @endif
            </div>

            {{-- Flash Storage / Uptime --}}
            <div class="p-2.5 sm:p-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-sm space-y-1.5 min-w-0">
                <div class="flex items-center justify-between gap-1">
                    <span class="text-[10px] sm:text-xs font-bold text-slate-500 uppercase tracking-wider flex items-center gap-1 truncate">
                        <span class="material-symbols-outlined text-amber-500 text-[16px]">schedule</span>
                        Uptime
                    </span>
                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase shrink-0 {{ $hardwareMetrics['uptime_status'] === 'supported' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-slate-100 text-slate-500 dark:bg-slate-700 dark:text-slate-400' }}">
                        {{ $hardwareMetrics['uptime_status'] === 'supported' ? 'OK' : 'N/A' }}
                    </span>
                </div>
                <div class="text-sm sm:text-xl font-black text-slate-900 dark:text-slate-100 font-mono truncate">
                    {{ $hardwareMetrics['uptime_display'] ?? 'N/A' }}
                </div>
                <p class="text-[10px] sm:text-[11px] text-slate-400 truncate">Waktu aktif modem</p>
            </div>
        </div>

        {{-- Detailed Specifications Card --}}
        <div class="p-3 sm:p-5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-sm">
            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2.5">Spesifikasi Perangkat</h4>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 sm:gap-3 text-xs">
                <div class="p-2.5 sm:p-3 rounded-lg bg-slate-50 dark:bg-slate-900/50 min-w-0">
                    <span class="text-[10px] sm:text-xs text-slate-400 block mb-0.5">Vendor</span>
                    <span class="font-bold text-slate-800 dark:text-slate-200 uppercase truncate block">{{ $hardwareMetrics['vendor'] }} ({{ $hardwareMetrics['manufacturer'] }})</span>
                </div>
                <div class="p-2.5 sm:p-3 rounded-lg bg-slate-50 dark:bg-slate-900/50 min-w-0">
                    <span class="text-[10px] sm:text-xs text-slate-400 block mb-0.5">Model</span>
                    <span class="font-bold text-slate-800 dark:text-slate-200 truncate block">{{ $hardwareMetrics['product_class'] }}</span>
                </div>
                <div class="p-2.5 sm:p-3 rounded-lg bg-slate-50 dark:bg-slate-900/50 min-w-0">
                    <span class="text-[10px] sm:text-xs text-slate-400 block mb-0.5">Hardware</span>
                    <span class="font-bold text-slate-800 dark:text-slate-200 font-mono truncate block">{{ $hardwareMetrics['hardware_version'] }}</span>
                </div>
                <div class="p-2.5 sm:p-3 rounded-lg bg-slate-50 dark:bg-slate-900/50 min-w-0">
                    <span class="text-[10px] sm:text-xs text-slate-400 block mb-0.5">Firmware</span>
                    <span class="font-bold text-slate-800 dark:text-slate-200 font-mono truncate block">{{ $hardwareMetrics['software_version'] }}</span>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- TAB 4: OPTICAL DIAGNOSTICS --}}
    @if($activeTab === 'optical')
    <div class="space-y-4 sm:space-y-5">
        {{-- Status & Freshness Banner --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 p-3 sm:p-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-sm">
            <div class="flex items-center gap-2.5 min-w-0">
                <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl flex items-center justify-center shrink-0 {{ ($opticalDiagnostics['is_los'] ?? false) ? 'bg-rose-100 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400' : 'bg-emerald-100 text-emerald-600 dark:bg-emerald-950/60 dark:text-emerald-400' }}">
                    <span class="material-symbols-outlined notranslate text-[20px] sm:text-[24px]" translate="no">{{ ($opticalDiagnostics['is_los'] ?? false) ? 'link_off' : 'settings_input_antenna' }}</span>
                </div>
                <div class="min-w-0">
                    <h3 class="text-xs sm:text-sm font-bold text-slate-900 dark:text-slate-100 truncate">Diagnostik Optik GPON</h3>
                    <p class="text-[11px] sm:text-xs text-slate-500 dark:text-slate-400 truncate">
                        LOS: <strong class="{{ ($opticalDiagnostics['is_los'] ?? false) ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">{{ $opticalDiagnostics['los_status'] ?? 'Normal' }}</strong>
                        &bull; <span class="capitalize font-semibold text-slate-700 dark:text-slate-300">{{ $opticalDiagnostics['freshness_status'] ?? 'fresh' }}</span>
                    </p>
                </div>
            </div>
            <button wire:click="refreshOptical" wire:loading.attr="disabled" class="self-start sm:self-auto inline-flex items-center gap-1 px-2.5 sm:px-3 py-1.5 rounded-lg text-[11px] sm:text-xs font-semibold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-950/60 dark:text-indigo-300 whitespace-nowrap transition-colors">
                <span wire:loading.remove wire:target="refreshOptical" class="material-symbols-outlined notranslate text-[15px]" translate="no">refresh</span>
                <span wire:loading wire:target="refreshOptical" class="material-symbols-outlined notranslate animate-spin text-[15px]" translate="no">progress_activity</span>
                <span>Refresh</span>
            </button>
        </div>

        {{-- Primary Optical Power Cards --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 sm:gap-3.5">
            <div class="p-2.5 sm:p-4 rounded-xl border border-indigo-200 bg-indigo-50/30 dark:bg-slate-800 dark:border-indigo-900/50 shadow-sm space-y-1 min-w-0">
                <div class="flex items-center justify-between gap-1">
                    <span class="text-[10px] sm:text-xs font-bold text-indigo-600 dark:text-indigo-400 uppercase tracking-wider truncate">ONU RX</span>
                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold shrink-0 {{ ($opticalDiagnostics['rx_status'] ?? '') === 'normal' ? 'bg-emerald-100 text-emerald-800' : (($opticalDiagnostics['rx_status'] ?? '') === 'warning' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800') }}">
                        {{ strtoupper($opticalDiagnostics['rx_status'] ?? 'N/A') }}
                    </span>
                </div>
                @php
                    $displayOnuRx = ($opticalDiagnostics['rx_power_display'] ?? 'Tidak Didukung');
                    if ($displayOnuRx === 'Tidak Didukung' && !empty($opticalDiagnostics['olt_rx_power'])) {
                        $displayOnuRx = $opticalDiagnostics['olt_rx_display'] . ' (OLT)';
                    }
                    $resolvedOnuInstance = $device->resolved_onu ?? $device->onu;
                @endphp
                <div class="text-base sm:text-2xl font-black text-slate-900 dark:text-slate-100 truncate">{{ $displayOnuRx !== 'Tidak Didukung' ? $displayOnuRx : ($deviceStatus['rx_power'] ?? '-') }}</div>
                <p class="text-[10px] sm:text-[11px] text-slate-400 truncate">-15 s/d -24 dBm</p>
                @if(!empty($opticalDiagnostics['rx_raw']))
                    <div class="pt-1 text-[10px] text-slate-500 font-mono border-t border-indigo-100 dark:border-indigo-950 truncate">
                        Raw: {{ $opticalDiagnostics['rx_raw'] }} ({{ $opticalDiagnostics['rx_formula'] ?? 'direct' }})
                    </div>
                @endif
            </div>

            <div class="p-2.5 sm:p-4 rounded-xl border border-sky-200 bg-sky-50/30 dark:bg-slate-800 dark:border-sky-900/50 shadow-sm space-y-1 min-w-0">
                <span class="text-[10px] sm:text-xs font-bold text-sky-600 dark:text-sky-400 uppercase tracking-wider truncate block">ONU TX</span>
                <div class="text-base sm:text-2xl font-black text-slate-900 dark:text-slate-100 truncate">{{ $opticalDiagnostics['tx_power_display'] ?? ($deviceStatus['tx_power'] ?? '-') }}</div>
                <p class="text-[10px] sm:text-[11px] text-slate-400 truncate">+0.5 s/d +5.0 dBm</p>
                @if(!empty($opticalDiagnostics['tx_raw']))
                    <div class="pt-1 text-[10px] text-slate-500 font-mono border-t border-sky-100 dark:border-sky-950 truncate">
                        Raw: {{ $opticalDiagnostics['tx_raw'] }} ({{ $opticalDiagnostics['tx_formula'] ?? 'direct' }})
                    </div>
                @endif
            </div>

            <div class="p-2.5 sm:p-4 rounded-xl border border-emerald-200 bg-emerald-50/30 dark:bg-slate-800 dark:border-emerald-900/50 shadow-sm space-y-1 min-w-0">
                <span class="text-[10px] sm:text-xs font-bold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider truncate block">OLT RX</span>
                <div class="text-base sm:text-2xl font-black text-slate-900 dark:text-slate-100 truncate">
                    {{ $resolvedOnuInstance?->rx_power_dbm !== null ? round((float)$resolvedOnuInstance->rx_power_dbm, 2) . ' dBm' : '-' }}
                </div>
                <p class="text-[10px] sm:text-[11px] text-slate-400 truncate">Port PON OLT</p>
                <div class="pt-1 text-[10px] text-slate-500 font-mono border-t border-emerald-100 dark:border-emerald-950 truncate">
                    SNMP OLT
                </div>
            </div>

            <div class="p-2.5 sm:p-4 rounded-xl border border-purple-200 bg-purple-50/30 dark:bg-slate-800 dark:border-purple-900/50 shadow-sm space-y-1 min-w-0">
                <span class="text-[10px] sm:text-xs font-bold text-purple-600 dark:text-purple-400 uppercase tracking-wider truncate block">Jarak Fiber</span>
                <div class="text-base sm:text-2xl font-black text-slate-900 dark:text-slate-100 truncate">
                    {{ $resolvedOnuInstance?->distance_meters !== null ? round((float)$resolvedOnuInstance->distance_meters / 1000.0, 2) . ' km' : ($resolvedOnuInstance?->distance !== null ? $resolvedOnuInstance->distance . ' m' : '-') }}
                </div>
                <p class="text-[10px] sm:text-[11px] text-slate-400 truncate">Estimasi bentangan</p>
                <div class="pt-1 text-[10px] text-slate-500 font-mono border-t border-purple-100 dark:border-purple-950 truncate">
                    Fiber Distance
                </div>
            </div>
        </div>

        {{-- Secondary Physical Diagnostics: Voltage, Bias Current, Temperature --}}
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 sm:gap-3.5">
            <div class="p-2.5 sm:p-4 rounded-xl border border-amber-200 bg-amber-50/20 dark:bg-slate-800 dark:border-amber-900/50 shadow-sm space-y-1 min-w-0">
                <span class="text-[10px] sm:text-xs font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wider truncate block">Tegangan</span>
                <div class="text-base sm:text-xl font-black text-slate-900 dark:text-slate-100 truncate">{{ $opticalDiagnostics['voltage_display'] ?? 'N/A' }}</div>
                <p class="text-[10px] sm:text-[11px] text-slate-400 truncate">3.1 s/d 3.5 V</p>
                @if(!empty($opticalDiagnostics['voltage_raw']))
                    <div class="pt-1 text-[10px] text-slate-500 font-mono border-t border-amber-100 dark:border-amber-950 truncate">
                        Raw: {{ $opticalDiagnostics['voltage_raw'] }} ({{ $opticalDiagnostics['voltage_formula'] ?? 'direct' }})
                    </div>
                @endif
            </div>

            <div class="p-2.5 sm:p-4 rounded-xl border border-teal-200 bg-teal-50/20 dark:bg-slate-800 dark:border-teal-900/50 shadow-sm space-y-1 min-w-0">
                <span class="text-[10px] sm:text-xs font-bold text-teal-600 dark:text-teal-400 uppercase tracking-wider truncate block">Arus Bias</span>
                <div class="text-base sm:text-xl font-black text-slate-900 dark:text-slate-100 truncate">{{ $opticalDiagnostics['bias_display'] ?? 'N/A' }}</div>
                <p class="text-[10px] sm:text-[11px] text-slate-400 truncate">5 s/d 40 mA</p>
                @if(!empty($opticalDiagnostics['bias_raw']))
                    <div class="pt-1 text-[10px] text-slate-500 font-mono border-t border-teal-100 dark:border-teal-950 truncate">
                        Raw: {{ $opticalDiagnostics['bias_raw'] }} ({{ $opticalDiagnostics['bias_formula'] ?? 'direct' }})
                    </div>
                @endif
            </div>

            <div class="col-span-2 sm:col-span-1 p-2.5 sm:p-4 rounded-xl border border-rose-200 bg-rose-50/20 dark:bg-slate-800 dark:border-rose-900/50 shadow-sm space-y-1 min-w-0">
                <span class="text-[10px] sm:text-xs font-bold text-rose-600 dark:text-rose-400 uppercase tracking-wider truncate block">Suhu Optik</span>
                <div class="text-base sm:text-xl font-black text-slate-900 dark:text-slate-100 truncate">{{ $opticalDiagnostics['temperature'] ?? ($deviceStatus['temperature'] ?? 'N/A') }}</div>
                <p class="text-[10px] sm:text-[11px] text-slate-400 truncate">Sensor internal</p>
                @if(!empty($opticalDiagnostics['temperature_raw']))
                    <div class="pt-1 text-[10px] text-slate-500 font-mono border-t border-rose-100 dark:border-rose-950 truncate">
                        Raw: {{ $opticalDiagnostics['temperature_raw'] }} ({{ $opticalDiagnostics['temperature_formula'] ?? 'direct' }})
                    </div>
                @endif
            </div>
        </div>
    </div>
    @endif

    {{-- TAB 5: WIFI MANAGEMENT (Phase 2.2 Accurate Radio & Multi-SSID Mapping) --}}
    @if($activeTab === 'wifi')
    <div class="space-y-4 sm:space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 p-3 sm:p-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-sm">
            <div>
                <h3 class="text-xs sm:text-sm font-bold text-slate-900 dark:text-slate-100 flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-indigo-600 text-[18px]">wifi</span>
                    Manajemen Wi-Fi ONT
                </h3>
                <p class="text-[11px] sm:text-xs text-slate-500 dark:text-slate-400">
                    <strong>{{ $wifiDetails['total_ssids'] ?? 0 }} SSID aktif</strong> &bull;
                    <strong>{{ implode(', ', $wifiDetails['bands_supported'] ?? ['2.4GHz']) }}</strong>
                </p>
            </div>
            <button wire:click="openWifiModal" class="self-start sm:self-auto inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-[11px] sm:text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 whitespace-nowrap transition-colors shadow-sm">
                <span class="material-symbols-outlined text-[15px]">wifi_settings</span>
                <span>Ubah WiFi</span>
            </button>
        </div>

        {{-- 1. Pita 2.4 GHz --}}
        <div class="space-y-2.5">
            <div class="flex items-center justify-between gap-2">
                <h4 class="text-[11px] sm:text-xs font-bold uppercase tracking-wider text-indigo-700 dark:text-indigo-400 flex items-center gap-1.5 truncate">
                    <span class="material-symbols-outlined text-[16px]">wifi</span>
                    2.4 GHz (802.11b/g/n)
                </h4>
                <span class="text-[11px] text-slate-400 shrink-0">{{ count($wifiDetails['wifi_24ghz'] ?? []) }} SSID</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                @forelse($wifiDetails['wifi_24ghz'] ?? [] as $wlan)
                <div class="p-3 sm:p-4 rounded-xl border border-indigo-200 dark:border-indigo-800/60 bg-indigo-50/20 dark:bg-slate-800 shadow-sm space-y-2.5 min-w-0">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5 min-w-0">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-100 text-indigo-800 dark:bg-indigo-900/60 dark:text-indigo-300 shrink-0">
                                SSID #{{ $wlan['display_index'] }}
                            </span>
                            <span class="text-[10px] text-slate-400 font-mono truncate">#{{ $wlan['instance'] }}</span>
                        </div>
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold shrink-0 {{ $wlan['enabled'] ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-slate-100 text-slate-500' }}">
                            {{ $wlan['enabled'] ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>

                    <div class="min-w-0">
                        <div class="text-base sm:text-lg font-black text-slate-900 dark:text-slate-100 tracking-wide font-mono truncate">{{ $wlan['ssid'] }}</div>
                        <div class="text-[11px] text-slate-500 font-mono mt-0.5 truncate">BSSID: {{ $wlan['bssid'] ?? '-' }}</div>
                    </div>

                    <div class="pt-2 border-t border-indigo-100 dark:border-indigo-950/60 grid grid-cols-2 gap-1.5 text-[11px]">
                        <div class="truncate"><span class="text-slate-400">Mode:</span> <strong class="text-slate-700 dark:text-slate-300">{{ $wlan['security_mode'] }}</strong></div>
                        <div class="truncate"><span class="text-slate-400">CH:</span> <strong class="text-slate-700 dark:text-slate-300 font-mono">{{ $wlan['channel'] }}</strong></div>
                        <div class="truncate"><span class="text-slate-400">Vis:</span> <strong class="text-slate-700 dark:text-slate-300">{{ $wlan['hidden'] ? 'Hidden' : 'Tampil' }}</strong></div>
                        <div class="truncate"><span class="text-slate-400">Pass:</span> <strong class="text-slate-700 dark:text-slate-300 font-mono">{{ $wlan['password_masked'] }}</strong></div>
                    </div>

                    <div class="pt-1 flex justify-end">
                        <button wire:click="openEditSpecificWifiModal({{ $wlan['instance'] }})" class="px-2.5 py-1 text-[11px] sm:text-xs font-semibold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-950/60 dark:text-indigo-300 rounded-lg transition-colors">
                            Edit SSID
                        </button>
                    </div>
                </div>
                @empty
                <div class="col-span-2 p-5 rounded-xl border border-dashed border-slate-300 dark:border-slate-700 text-center text-slate-400 text-xs">
                    Tidak ada SSID 2.4 GHz yang terkonfigurasi.
                </div>
                @endforelse
            </div>
        </div>

        {{-- 2. Pita 5 GHz Dual-Band --}}
        <div class="space-y-2.5 pt-3 border-t border-slate-200 dark:border-slate-700">
            <div class="flex items-center justify-between gap-2">
                <h4 class="text-[11px] sm:text-xs font-bold uppercase tracking-wider text-purple-700 dark:text-purple-400 flex items-center gap-1.5 truncate">
                    <span class="material-symbols-outlined text-[16px]">wifi_tethering</span>
                    5 GHz (802.11ac/ax)
                </h4>
                @if(!empty($wifiDetails['has_5ghz']))
                    <span class="text-[11px] text-slate-400 shrink-0">{{ count($wifiDetails['wifi_5ghz'] ?? []) }} SSID</span>
                @else
                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 dark:bg-slate-700 text-slate-500 shrink-0">Single-Band</span>
                @endif
            </div>

            @if(!empty($wifiDetails['has_5ghz']) && !empty($wifiDetails['wifi_5ghz']))
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4">
                @foreach($wifiDetails['wifi_5ghz'] as $wlan)
                <div class="p-3 sm:p-4 rounded-xl border border-purple-200 dark:border-purple-800/60 bg-purple-50/20 dark:bg-slate-800 shadow-sm space-y-2.5 min-w-0">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5 min-w-0">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-purple-100 text-purple-800 dark:bg-purple-900/60 dark:text-purple-300 shrink-0">
                                SSID #{{ $wlan['display_index'] }} (5G)
                            </span>
                            <span class="text-[10px] text-slate-400 font-mono truncate">#{{ $wlan['instance'] }}</span>
                        </div>
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold shrink-0 {{ $wlan['enabled'] ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-slate-100 text-slate-500' }}">
                            {{ $wlan['enabled'] ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>

                    <div class="min-w-0">
                        <div class="text-base sm:text-lg font-black text-slate-900 dark:text-slate-100 tracking-wide font-mono truncate">{{ $wlan['ssid'] }}</div>
                        <div class="text-[11px] text-slate-500 font-mono mt-0.5 truncate">BSSID: {{ $wlan['bssid'] ?? '-' }}</div>
                    </div>

                    <div class="pt-2 border-t border-purple-100 dark:border-purple-950/60 grid grid-cols-2 gap-1.5 text-[11px]">
                        <div class="truncate"><span class="text-slate-400">Mode:</span> <strong class="text-slate-700 dark:text-slate-300">{{ $wlan['security_mode'] }}</strong></div>
                        <div class="truncate"><span class="text-slate-400">CH:</span> <strong class="text-slate-700 dark:text-slate-300 font-mono">{{ $wlan['channel'] }}</strong></div>
                        <div class="truncate"><span class="text-slate-400">Vis:</span> <strong class="text-slate-700 dark:text-slate-300">{{ $wlan['hidden'] ? 'Hidden' : 'Tampil' }}</strong></div>
                        <div class="truncate"><span class="text-slate-400">Pass:</span> <strong class="text-slate-700 dark:text-slate-300 font-mono">{{ $wlan['password_masked'] }}</strong></div>
                    </div>

                    <div class="pt-1 flex justify-end">
                        <button wire:click="openEditSpecificWifiModal({{ $wlan['instance'] }})" class="px-2.5 py-1 text-[11px] sm:text-xs font-semibold text-purple-600 bg-purple-50 hover:bg-purple-100 dark:bg-purple-950/60 dark:text-purple-300 rounded-lg transition-colors">
                            Edit SSID
                        </button>
                    </div>
                </div>
                @endforeach
            </div>
            @else
            <div class="p-3.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/40 text-center text-slate-500 dark:text-slate-400 text-xs flex items-center justify-center gap-2">
                <span class="material-symbols-outlined text-[18px] text-slate-400 shrink-0">info</span>
                <span>ONT Single-Band 2.4 GHz (tanpa modul 5 GHz).</span>
            </div>
            @endif
        </div>
    </div>
    @endif

    {{-- TAB 6: CONNECTED CLIENTS --}}
    @if($activeTab === 'clients')
    <div class="space-y-3 sm:space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 p-3 sm:p-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-sm">
            <div>
                <h3 class="text-xs sm:text-sm font-bold text-slate-900 dark:text-slate-100">Klien Terhubung (DHCP & WLAN)</h3>
                <p class="text-[11px] sm:text-xs text-slate-400">{{ count($connectedDevices) }} perangkat aktif.</p>
            </div>
            <button wire:click="loadConnectedDevices" wire:loading.attr="disabled" class="self-start sm:self-auto inline-flex items-center gap-1 px-2.5 sm:px-3 py-1.5 rounded-lg text-[11px] sm:text-xs font-bold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-950/60 dark:text-indigo-300 whitespace-nowrap transition-colors">
                <span wire:loading.remove wire:target="loadConnectedDevices" class="material-symbols-outlined text-[15px]">refresh</span>
                <span wire:loading wire:target="loadConnectedDevices" class="material-symbols-outlined animate-spin text-[15px]">progress_activity</span>
                <span>Refresh</span>
            </button>
        </div>

        <div class="overflow-x-auto border border-slate-200 dark:border-slate-700 rounded-xl bg-white dark:bg-slate-800 shadow-sm">
            <table class="w-full text-xs text-left">
                <thead class="uppercase tracking-wider font-bold text-[10px] bg-slate-50 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-700 text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="px-3 sm:px-4 py-2.5">Hostname</th>
                        <th class="px-3 sm:px-4 py-2.5">IP</th>
                        <th class="px-3 sm:px-4 py-2.5">MAC</th>
                        <th class="px-3 sm:px-4 py-2.5">Tipe</th>
                        <th class="px-3 sm:px-4 py-2.5 text-right">RSSI</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                    @forelse($connectedDevices ?? [] as $host)
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-900/40 transition-colors">
                        <td class="px-3 sm:px-4 py-2.5 font-medium text-slate-900 dark:text-slate-100">
                            <div class="flex items-center gap-1.5">
                                @if(str_contains(strtolower($host['InterfaceType'] ?? ''), 'lan') || ($host['Layer1Interface'] ?? '') === 'Ethernet')
                                    <span class="material-symbols-outlined text-blue-500 text-[16px]">lan</span>
                                @else
                                    <span class="material-symbols-outlined text-indigo-500 text-[16px]">wifi</span>
                                @endif
                                <span class="font-semibold truncate max-w-[140px] sm:max-w-xs">{{ $host['HostName'] ?? 'Klien' }}</span>
                            </div>
                        </td>
                        <td class="px-3 sm:px-4 py-2.5 font-mono whitespace-nowrap">{{ $host['IPAddress'] ?? '-' }}</td>
                        <td class="px-3 sm:px-4 py-2.5 font-mono text-slate-500 whitespace-nowrap">{{ $host['MACAddress'] ?? '-' }}</td>
                        <td class="px-3 sm:px-4 py-2.5">
                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300">
                                {{ $host['InterfaceType'] ?? $host['Layer1Interface'] ?? 'WiFi' }}
                            </span>
                        </td>
                        <td class="px-3 sm:px-4 py-2.5 text-right font-mono whitespace-nowrap">{{ $host['RSSI'] ?? '-' }} dBm</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-4 py-8 text-center text-slate-400">Tidak ada perangkat yang terhubung saat ini.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endif

    {{-- TAB 7: NETWORK TOPOLOGY --}}
    @if($activeTab === 'topology')
    <div class="p-3 sm:p-5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-sm space-y-4">
        <div>
            <h3 class="text-xs sm:text-sm font-bold text-slate-900 dark:text-slate-100">Topologi Fiber Optik</h3>
            <p class="text-[11px] sm:text-xs text-slate-400">Jalur fisik OLT ke modem pelanggan.</p>
        </div>

        {{-- Visual Flow Diagram --}}
        <div class="flex flex-col md:flex-row items-center justify-between gap-2.5 sm:gap-4 p-3 sm:py-6 sm:px-4 bg-slate-50 dark:bg-slate-900/50 rounded-xl sm:rounded-2xl border border-slate-200 dark:border-slate-700">
            {{-- Node 1: OLT --}}
            <div class="flex flex-col items-center text-center p-3 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-sm w-full md:w-36">
                <span class="material-symbols-outlined text-blue-600 text-3xl mb-1">dns</span>
                <span class="text-[10px] uppercase font-bold text-slate-400">OLT</span>
                <span class="text-xs font-bold text-slate-900 dark:text-slate-100 truncate w-full">{{ $topologyData['olt'] ?? 'OLT' }}</span>
                <span class="text-[10px] text-slate-500 font-mono">{{ $topologyData['olt_ip'] ?? '-' }}</span>
            </div>

            <span class="material-symbols-outlined text-slate-400 text-xl hidden md:block">arrow_forward</span>

            {{-- Node 2: PON Port --}}
            <div class="flex flex-col items-center text-center p-3 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-sm w-full md:w-32">
                <span class="material-symbols-outlined text-sky-600 text-3xl mb-1">settings_input_component</span>
                <span class="text-[10px] uppercase font-bold text-slate-400">Port PON</span>
                <span class="text-xs font-bold text-slate-900 dark:text-slate-100">{{ $topologyData['pon_port'] ?? '-' }}</span>
            </div>

            <span class="material-symbols-outlined text-slate-400 text-xl hidden md:block">arrow_forward</span>

            {{-- Node 3: ODC --}}
            <div class="flex flex-col items-center text-center p-3 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-sm w-full md:w-32">
                <span class="material-symbols-outlined text-amber-600 text-3xl mb-1">domain</span>
                <span class="text-[10px] uppercase font-bold text-slate-400">ODC</span>
                <span class="text-xs font-bold text-slate-900 dark:text-slate-100 truncate w-full">{{ $topologyData['odc'] ?? '-' }}</span>
            </div>

            <span class="material-symbols-outlined text-slate-400 text-xl hidden md:block">arrow_forward</span>

            {{-- Node 4: ODP & Splitter --}}
            <div class="flex flex-col items-center text-center p-3 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-sm w-full md:w-36">
                <span class="material-symbols-outlined text-emerald-600 text-3xl mb-1">alt_route</span>
                <span class="text-[10px] uppercase font-bold text-slate-400">ODP & Splitter</span>
                <span class="text-xs font-bold text-slate-900 dark:text-slate-100 truncate w-full">{{ $topologyData['odp'] ?? '-' }}</span>
                <span class="text-[10px] text-slate-500">Rasio {{ $topologyData['splitter'] ?? '1:8' }}</span>
            </div>

            <span class="material-symbols-outlined text-slate-400 text-xl hidden md:block">arrow_forward</span>

            {{-- Node 5: ONU Modem --}}
            <div class="flex flex-col items-center text-center p-3 rounded-xl bg-purple-50 dark:bg-purple-950/40 border border-purple-200 dark:border-purple-800 shadow-sm w-full md:w-40 ring-2 ring-purple-500">
                <span class="material-symbols-outlined text-purple-600 text-3xl mb-1">router</span>
                <span class="text-[10px] uppercase font-bold text-purple-600">ONT / Modem</span>
                <span class="text-xs font-bold text-slate-900 dark:text-slate-100 font-mono">{{ $topologyData['onu'] ?? '-' }}</span>
                <span class="text-[10px] text-slate-500 truncate w-full">{{ $topologyData['customer'] ?? '-' }}</span>
            </div>
        </div>
    </div>
    @endif

    {{-- TAB 8: ACTIVITY & TASKS --}}
    @if($activeTab === 'tasks')
    <div class="space-y-4">
        <div class="p-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 shadow-sm">
            <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">Riwayat Tugas & Perubahan Konfigurasi</h3>
            <p class="text-xs text-slate-400">Catatan eksekusi perintah GenieACS dan sinkronisasi TR-069.</p>
        </div>

        <div class="overflow-x-auto border border-slate-200 dark:border-slate-700 rounded-xl bg-white dark:bg-slate-800 shadow-sm">
            <table class="w-full text-xs text-left">
                <thead class="uppercase tracking-wider font-bold text-[10px] bg-slate-50 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-700 text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3">Task ID / UUID</th>
                        <th class="px-4 py-3">Tipe Operasi</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Waktu Eksekusi</th>
                        <th class="px-4 py-3">Detail Parameter</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                    @forelse($recentTasks as $t)
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-900/40 transition-colors">
                        <td class="px-4 py-3 font-mono text-[11px] text-slate-500">{{ $t['uuid'] ?? '-' }}</td>
                        <td class="px-4 py-3 font-bold text-slate-800 dark:text-slate-200 uppercase">{{ $t['type'] ?? '-' }}</td>
                        <td class="px-4 py-3">
                            @php
                                $st = strtolower($t['status'] ?? 'pending');
                                $stColor = match($st) {
                                    'completed' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300',
                                    'failed', 'fault' => 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300',
                                    default => 'bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300',
                                };
                            @endphp
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ $stColor }}">
                                {{ $st }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-slate-500 font-mono">{{ isset($t['created_at']) ? \Carbon\Carbon::parse($t['created_at'])->format('d/m/Y H:i:s') : '-' }}</td>
                        <td class="px-4 py-3 font-mono text-[10px] text-slate-400 truncate max-w-[260px]">
                            {{ json_encode($t['parameters'] ?? []) }}
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-4 py-8 text-center text-slate-400">Belum ada riwayat aktivitas task.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endif

    {{-- MODAL WAN CREATE & EDIT --}}
    @if($showWanModal)
    <div class="fixed inset-0 z-50 flex items-start sm:items-center justify-center p-2 sm:p-4 bg-slate-900/60 backdrop-blur-sm overflow-y-auto">
        <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-2xl w-full max-w-3xl max-h-[calc(100dvh-1rem)] sm:max-h-[92vh] min-h-0 flex flex-col overflow-hidden border border-slate-200 dark:border-slate-700 my-auto">
            <div class="px-4 sm:px-6 py-3.5 sm:py-4 border-b border-slate-100 dark:border-slate-700 flex items-center justify-between gap-2 bg-slate-50 dark:bg-slate-900/50 shrink-0">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="material-symbols-outlined text-purple-600 text-[22px] shrink-0">{{ $isCreatingWan ? 'add_box' : 'edit_square' }}</span>
                    <h3 class="text-sm sm:text-base font-bold text-slate-900 dark:text-slate-100 truncate">
                        {{ $isCreatingWan ? 'Tambah Koneksi WAN Baru' : 'Edit Koneksi WAN: ' . $wanFormName }}
                    </h3>
                </div>
                <button wire:click="closeWanModal" class="shrink-0 text-slate-400 hover:text-slate-600 dark:text-slate-400">
                    <span class="material-symbols-outlined" translate="no">close</span>
                </button>
            </div>

            @if(session('error'))
            <div x-data="{ showErr: true }" x-show="showErr" class="mx-4 sm:mx-6 mt-3 sm:mt-4 p-3.5 bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 rounded-xl flex items-start gap-3 text-xs text-rose-700 dark:text-rose-300 font-medium shadow-sm shrink-0">
                <span class="material-symbols-outlined text-rose-600 dark:text-rose-400 text-lg shrink-0 notranslate" translate="no">error</span>
                <div class="flex-1 leading-relaxed min-w-0 break-words">
                    <span class="font-bold block text-rose-800 dark:text-rose-200 mb-0.5">Operasi WAN Gagal:</span>
                    {{ session('error') }}
                </div>
                <button type="button" @click="showErr = false" class="text-rose-400 hover:text-rose-600 dark:hover:text-rose-200 transition-colors shrink-0">
                    <span class="material-symbols-outlined text-base notranslate" translate="no">close</span>
                </button>
            </div>
            @endif

            <form wire:submit.prevent="saveWan" class="flex flex-col flex-1 min-h-0 overflow-hidden">
                <div class="p-4 sm:p-6 space-y-4 min-h-0 flex-1 overflow-y-auto">
                    {{-- Mode Selection --}}
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-2">
                            Pilih Jenis Mode Koneksi & Slot WAN
                        </label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label class="flex items-start p-3 rounded-xl border cursor-pointer {{ $wanFormMode === 'pppoe_route' ? 'border-purple-500 bg-purple-50/60 dark:bg-purple-950/40 ring-1 ring-purple-500' : 'border-slate-200 dark:border-slate-700' }}">
                                <input type="radio" wire:model.live="wanFormMode" value="pppoe_route" class="mt-1 shrink-0 text-purple-600">
                                <div class="ml-2.5 min-w-0 flex-1">
                                    <span class="block text-xs font-bold text-slate-900 dark:text-slate-100">PPPoE Dial-up (Route)</span>
                                    <span class="block text-[11px] text-slate-500 mt-0.5 break-words">Modem mendial PPPoE sendiri. Wajib mengisi Username & Password PPPoE.</span>
                                </div>
                            </label>
                            <label class="flex items-start p-3 rounded-xl border cursor-pointer {{ $wanFormMode === 'bridge_ppp' ? 'border-amber-500 bg-amber-50/60 dark:bg-amber-950/40 ring-1 ring-amber-500' : 'border-slate-200 dark:border-slate-700' }}">
                                <input type="radio" wire:model.live="wanFormMode" value="bridge_ppp" class="mt-1 shrink-0 text-amber-600">
                                <div class="ml-2.5 min-w-0 flex-1">
                                    <span class="block text-xs font-bold text-slate-900 dark:text-slate-100">WAN Bridge (Slot PPP)</span>
                                    <span class="block text-[11px] text-slate-500 mt-0.5 break-words">Mode: PPPoE_Bridged. Dial PPPoE diteruskan ke router MikroTik.</span>
                                </div>
                            </label>
                            <label class="flex items-start p-3 rounded-xl border cursor-pointer {{ $wanFormMode === 'bridge_ip' ? 'border-amber-500 bg-amber-50/60 dark:bg-amber-950/40 ring-1 ring-amber-500' : 'border-slate-200 dark:border-slate-700' }}">
                                <input type="radio" wire:model.live="wanFormMode" value="bridge_ip" class="mt-1 shrink-0 text-amber-600">
                                <div class="ml-2.5 min-w-0 flex-1">
                                    <span class="block text-xs font-bold text-slate-900 dark:text-slate-100">WAN Bridge (Slot IP)</span>
                                    <span class="block text-[11px] text-slate-500 mt-0.5 break-words">Mode: IP_Bridged. Untuk hotspot, trunk LAN, atau bridge IP.</span>
                                </div>
                            </label>
                            <label class="flex items-start p-3 rounded-xl border cursor-pointer {{ $wanFormMode === 'dhcp_route' ? 'border-purple-500 bg-purple-50/60 dark:bg-purple-950/40 ring-1 ring-purple-500' : 'border-slate-200 dark:border-slate-700' }}">
                                <input type="radio" wire:model.live="wanFormMode" value="dhcp_route" class="mt-1 shrink-0 text-purple-600">
                                <div class="ml-2.5 min-w-0 flex-1">
                                    <span class="block text-xs font-bold text-slate-900 dark:text-slate-100">DHCP / IPoE (IP Route)</span>
                                    <span class="block text-[11px] text-slate-500 mt-0.5 break-words">Mode: IP_Routed. Menerima IP dinamis via DHCP client.</span>
                                </div>
                            </label>
                        </div>
                    </div>

                    {{-- VLAN Configuration Card --}}
                    <div class="p-3.5 sm:p-4 rounded-xl border overflow-hidden {{ $wanFormVlanEnabled ? 'bg-purple-50/40 border-purple-200 dark:bg-purple-950/20 dark:border-purple-800/50' : 'bg-slate-50 border-slate-200 dark:bg-slate-900/40 dark:border-slate-700' }}">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <label class="flex items-start sm:items-center gap-2 cursor-pointer select-none min-w-0 flex-1">
                                <input type="checkbox" wire:model.live="wanFormVlanEnabled" class="mt-0.5 sm:mt-0 w-4 h-4 shrink-0 text-purple-600 rounded">
                                <span class="text-xs font-bold text-slate-900 dark:text-slate-100 uppercase tracking-wider leading-snug">Aktifkan VLAN Tagging (802.1Q)</span>
                            </label>
                            <span class="self-start sm:self-center shrink-0 max-w-full text-[10px] font-bold uppercase px-2.5 py-0.5 rounded-full text-center leading-tight {{ $wanFormVlanEnabled ? 'bg-purple-100 text-purple-700' : 'bg-slate-200 text-slate-600' }}">
                                {{ $wanFormVlanEnabled ? 'VLAN ENABLED (TAGGED)' : 'UNTAGGED' }}
                            </span>
                        </div>
                        @if($wanFormVlanEnabled)
                        <div class="mt-3 pt-3 border-t border-purple-100 dark:border-purple-900/40 grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-purple-900 dark:text-purple-300 mb-1">VLAN ID (1 - 4094) *</label>
                                <input type="number" wire:model="wanFormVlan" min="1" max="4094" placeholder="Contoh: 200" required
                                    class="w-full px-3.5 py-2 rounded-xl border border-purple-300 dark:border-purple-700 text-xs font-mono font-bold focus:ring-2 focus:ring-purple-500 dark:bg-slate-900 dark:text-slate-100">
                                @error('wanFormVlan') <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 p-2.5 rounded-xl bg-white/70 dark:bg-slate-900/50 border border-purple-100">
                                Sistem otomatis menyesuaikan parameter VLAN vendor aktual: ZTE (<code class="text-purple-600">VLANEnable=1</code>), Huawei (<code class="text-purple-600">Mode=2</code>), FiberHome (<code class="text-purple-600">VLANIDMark</code>).
                            </div>
                        </div>
                        @endif
                    </div>

                    {{-- PPPoE Credentials --}}
                    @if($wanFormMode === 'pppoe_route')
                    <div class="p-4 rounded-xl border border-purple-200 bg-purple-50/30 dark:bg-purple-950/20 dark:border-purple-800/50 space-y-3">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-purple-900 dark:text-purple-300 mb-1">Username PPPoE *</label>
                                <input type="text" wire:model="wanFormUsername" placeholder="user@isp" required
                                    class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-mono focus:ring-2 focus:ring-purple-500 dark:bg-slate-900 dark:text-slate-100">
                                @error('wanFormUsername') <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-purple-900 dark:text-purple-300 mb-1">Password PPPoE</label>
                                <input type="password" wire:model="wanFormPassword" placeholder="{{ $isEditingWan ? 'Biarkan kosong jika tidak diubah' : 'Sandi PPPoE' }}"
                                    class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs focus:ring-2 focus:ring-purple-500 dark:bg-slate-900 dark:text-slate-100">
                            </div>
                        </div>
                    </div>
                    @endif

                    {{-- Service List & NAT --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Service List</label>
                            <select wire:model.live="wanFormServiceList" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-semibold focus:ring-2 focus:ring-purple-500 dark:bg-slate-900 dark:text-slate-100">
                                <option value="INTERNET">INTERNET (Standar Umum)</option>
                                <option value="TR069,INTERNET">TR069,INTERNET (Wajib FiberHome)</option>
                                <option value="OTHER">OTHER (Bridge / Hotspot)</option>
                                <option value="TR069">TR069 (Khusus Management)</option>
                                <option value="CUSTOM">Input Manual Custom...</option>
                            </select>
                            @if($wanFormServiceList === 'CUSTOM')
                                <input type="text" wire:model="wanCustomServiceList" placeholder="Ketik service list..." class="mt-2 w-full px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-mono dark:bg-slate-900">
                            @endif
                        </div>
                        <div class="flex items-center p-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/30">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" wire:model="wanFormNat" class="w-4 h-4 text-purple-600 rounded">
                                <div>
                                    <span class="text-xs font-bold text-slate-800 dark:text-slate-200">Aktifkan NAT (Routing)</span>
                                    <p class="text-[10px] text-slate-400">Nonaktifkan untuk mode Bridge murni.</p>
                                </div>
                            </label>
                        </div>
                    </div>

                    {{-- Port Binding LAN & WLAN --}}
                    <div class="p-3.5 sm:p-4 rounded-xl border border-slate-200 dark:border-slate-700 space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-2 border-b border-slate-100 dark:border-slate-800">
                            <div class="min-w-0">
                                <span class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">Port & WLAN Binding</span>
                                <p class="text-[11px] text-slate-400">Arahkan port LAN dan SSID Wi-Fi ke profil WAN ini.</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5 sm:gap-2 w-full sm:w-auto">
                                <button type="button" wire:click="applyPresetFiberhome" class="px-2.5 py-1.5 text-[11px] font-semibold text-purple-700 bg-purple-50 hover:bg-purple-100 dark:bg-purple-950/60 dark:text-purple-300 rounded-lg transition-colors border border-purple-200 dark:border-purple-800 text-left leading-tight">
                                    Preset FiberHome (LAN1 + SSID1 + SSID5)
                                </button>
                                <button type="button" wire:click="applyPresetAllPorts" class="px-2.5 py-1.5 text-[11px] font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300 rounded-lg transition-colors whitespace-nowrap">
                                    Pilih Semua
                                </button>
                            </div>
                        </div>

                        @if(!$wanUseManualBinding)
                        <div class="space-y-2">
                            <div>
                                <span class="text-[11px] font-bold text-slate-500 uppercase">Port LAN Fisik:</span>
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 mt-1">
                                    @for($i=1; $i<=4; $i++)
                                    <label class="flex items-center gap-2 p-2 rounded-lg border border-slate-200 dark:border-slate-800 hover:bg-slate-50 dark:hover:bg-slate-800/40 cursor-pointer">
                                        <input type="checkbox" wire:model.live="wanBindLan" value="{{ $i }}" class="w-4 h-4 text-purple-600 rounded">
                                        <span class="text-xs font-semibold text-slate-800 dark:text-slate-200">LAN {{ $i }}</span>
                                    </label>
                                    @endfor
                                </div>
                            </div>

                            @php
                                $detectedWlans = collect($wifiDetails['all_ssids'] ?? [])->keyBy('instance');
                                $standardWlanSlots = [1, 2, 3, 4, 5, 6, 7, 8];
                                $extraWlanSlots = $detectedWlans->keys()
                                    ->filter(fn ($k) => is_numeric($k) && !in_array((int) $k, $standardWlanSlots, true))
                                    ->map(fn ($k) => (int) $k)
                                    ->sort()
                                    ->values()
                                    ->all();
                                $allWlanSlots = array_merge($standardWlanSlots, $extraWlanSlots);
                            @endphp
                            <div>
                                <span class="text-[11px] font-bold text-slate-500 uppercase">Wi-Fi SSIDs (2.4 GHz &amp; 5 GHz):</span>
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 mt-1">
                                    @foreach($allWlanSlots as $wIdx)
                                        @php
                                            $wInfo = $detectedWlans->get($wIdx);
                                            $bandLabel = $wInfo['band'] ?? ($wIdx <= 4 ? '2.4G' : '5G');
                                            $bandShort = str_contains((string) $bandLabel, '5') ? '5G' : '2.4G';
                                            $ssidName = !empty($wInfo['ssid']) ? $wInfo['ssid'] : null;
                                        @endphp
                                        <label class="flex items-center gap-2 p-2 rounded-lg border border-slate-200 dark:border-slate-800 hover:bg-slate-50 dark:hover:bg-slate-800/40 cursor-pointer min-w-0">
                                            <input type="checkbox" wire:model.live="wanBindWlan" value="{{ $wIdx }}" class="w-4 h-4 text-purple-600 rounded shrink-0">
                                            <div class="min-w-0 leading-tight">
                                                <span class="block text-xs font-semibold text-slate-800 dark:text-slate-200 truncate">SSID {{ $wIdx }} ({{ $bandShort }})</span>
                                                @if($ssidName)
                                                <span class="block text-[10px] text-slate-500 dark:text-slate-400 truncate">{{ $ssidName }}</span>
                                                @endif
                                            </div>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                        @else
                        <div>
                            <textarea wire:model="wanCustomBindString" rows="2" placeholder="InternetGatewayDevice.LANDevice.1.LANEthernetInterfaceConfig.1,..."
                                class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-mono dark:bg-slate-900 dark:text-slate-100"></textarea>
                        </div>
                        @endif
                    </div>
                </div>

                <div class="px-4 sm:px-6 py-3 sm:py-4 border-t border-slate-100 dark:border-slate-700 grid grid-cols-2 sm:flex sm:items-center sm:justify-end gap-2 sm:gap-3 bg-slate-50 dark:bg-slate-900/50 shrink-0">
                    <button type="button" wire:click="closeWanModal" class="min-h-11 px-3 sm:px-4 py-2 text-xs font-semibold text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl hover:bg-slate-50 text-center">
                        Batal
                    </button>
                    <button type="submit" wire:loading.attr="disabled" class="min-h-11 px-3 sm:px-5 py-2 text-xs font-bold text-white bg-purple-600 hover:bg-purple-700 rounded-xl shadow-sm flex items-center justify-center gap-1.5 leading-tight text-center">
                        <span wire:loading wire:target="saveWan" class="material-symbols-outlined text-[16px] animate-spin shrink-0">autorenew</span>
                        <span>{{ $isCreatingWan ? 'Buat & Terapkan' : 'Simpan WAN' }}</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    {{-- MODAL GANTI WIFI --}}
    @if($showWifiModal)
    <div class="fixed inset-0 z-50 flex items-start sm:items-center justify-center overflow-y-auto p-2 sm:p-4 bg-slate-900/50 backdrop-blur-sm">
        <div class="my-auto {{ $isNocLayout ? 'noc-panel-bg noc-border' : 'bg-white dark:bg-slate-800' }} rounded-2xl shadow-2xl w-full max-w-lg max-h-[calc(100dvh-1rem)] sm:max-h-[90vh] min-h-0 flex flex-col overflow-hidden transform transition-all border border-slate-200 dark:border-slate-700">
            <div class="px-4 sm:px-6 py-3.5 sm:py-4 border-b border-slate-100 dark:border-slate-700 flex items-center justify-between gap-2 bg-slate-50 dark:bg-slate-900/50 shrink-0">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="material-symbols-outlined text-indigo-600 dark:text-indigo-400 text-[22px] shrink-0">wifi_settings</span>
                    <h3 class="text-sm sm:text-base font-bold text-slate-900 dark:text-slate-100 truncate">Pengaturan WiFi & Sandi Modem</h3>
                </div>
                <button wire:click="$set('showWifiModal', false)" class="shrink-0 text-slate-400 hover:text-slate-600 dark:text-slate-400">
                    <span class="material-symbols-outlined notranslate" translate="no">close</span>
                </button>
            </div>
            
            @if(session('error'))
            <div x-data="{ showErr: true }" x-show="showErr" class="mx-4 sm:mx-6 mt-3 sm:mt-4 p-3.5 bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 rounded-xl flex items-start gap-3 text-xs text-rose-700 dark:text-rose-300 font-medium shadow-sm shrink-0">
                <span class="material-symbols-outlined text-rose-600 dark:text-rose-400 text-lg shrink-0 notranslate" translate="no">error</span>
                <div class="flex-1 leading-relaxed min-w-0 break-words">
                    <span class="font-bold block text-rose-800 dark:text-rose-200 mb-0.5">Operasi WiFi Gagal:</span>
                    {{ session('error') }}
                </div>
                <button type="button" @click="showErr = false" class="text-rose-400 hover:text-rose-600 dark:hover:text-rose-200 transition-colors shrink-0">
                    <span class="material-symbols-outlined text-base notranslate" translate="no">close</span>
                </button>
            </div>
            @endif

            <form wire:submit.prevent="saveWifi" class="flex flex-col flex-1 min-h-0 overflow-hidden">
                <div x-data="{ enabled: @entangle('wifiEnabled') }" class="p-4 sm:p-6 space-y-4 min-h-0 flex-1 overflow-y-auto">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Pilih Pita Frekuensi (SSID)</label>
                        <select wire:model.live="wlanTarget" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100">
                            @if(!empty($availableWlans))
                                @foreach($availableWlans as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            @else
                                <option value="1">SSID 1 (2.4 GHz - Jangkauan Luas)</option>
                                <option value="5">SSID 5 (5.8 GHz - Kecepatan Tinggi)</option>
                            @endif
                        </select>
                    </div>

                    <div class="flex items-center justify-between gap-3 p-3.5 {{ $isNocLayout ? 'noc-panel-bg noc-text' : 'bg-slate-50 dark:bg-slate-900/50' }} rounded-xl border border-slate-200 dark:border-slate-700">
                        <div class="min-w-0 flex-1">
                            <label class="block text-xs font-bold text-slate-800 dark:text-slate-200">Pancaran Radio WiFi (Enable)</label>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">Aktifkan atau matikan sinyal frekuensi WiFi ini.</p>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer shrink-0">
                            <input type="checkbox" wire:model="wifiEnabled" class="sr-only peer">
                            <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600"></div>
                        </label>
                    </div>
                    
                    <div x-show="enabled" x-collapse class="space-y-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Nama Jaringan (SSID) *</label>
                            <input type="text" wire:model="wifiSsid" placeholder="Contoh: MyWifi_Home" :required="enabled"
                                class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100">
                            @error('wifiSsid') <span class="text-[11px] text-red-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Mode Keamanan (Security)</label>
                            <select wire:model.live="wifiSecurity" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100">
                                <option value="WPA_WPA2">WPA/WPA2-Personal (Direkomendasikan)</option>
                                <option value="WPA2">WPA2-Personal (Standar)</option>
                                <option value="WPA">WPA-Personal (Lama)</option>
                                <option value="OPEN">Open (Tanpa Password - Hotspot)</option>
                            </select>
                        </div>

                        @if($wifiSecurity !== 'OPEN')
                        <div x-data="{ showWifiPass: false }">
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Sandi WiFi (WPA Key) *</label>
                            <div class="relative">
                                <input :type="showWifiPass ? 'text' : 'password'" wire:model="wifiPassword" placeholder="Minimal 8 karakter"
                                    class="w-full px-3 py-2 pr-10 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-mono font-semibold focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100">
                                <button type="button" @click="showWifiPass = !showWifiPass" class="absolute right-3 top-2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-300">
                                    <span class="material-symbols-outlined text-sm" x-text="showWifiPass ? 'visibility_off' : 'visibility'">visibility</span>
                                </button>
                            </div>
                            @error('wifiPassword') <span class="text-[11px] text-red-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        @endif

                        <div class="flex items-center gap-2 pt-1">
                            <input type="checkbox" id="wifiHidden" wire:model="wifiHidden" class="w-4 h-4 text-indigo-600 border-slate-300 rounded focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-900">
                            <label for="wifiHidden" class="text-xs font-medium text-slate-700 dark:text-slate-300 cursor-pointer">Sembunyikan SSID (Hidden Network)</label>
                        </div>
                    </div>
                </div>

                <div class="px-4 sm:px-6 py-3 sm:py-4 {{ $isNocLayout ? 'noc-panel-bg noc-text' : 'bg-slate-50 dark:bg-slate-900/50' }} border-t border-slate-100 dark:border-slate-700 grid grid-cols-2 sm:flex sm:items-center sm:justify-end gap-2 sm:gap-3 shrink-0">
                    <button type="button" wire:click="$set('showWifiModal', false)" class="min-h-11 px-3 sm:px-4 py-2 text-xs font-bold text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 hover:bg-slate-50 rounded-xl text-center">Batal</button>
                    <button type="submit" wire:loading.attr="disabled" class="min-h-11 px-3 sm:px-5 py-2 text-xs font-bold text-white bg-indigo-600 rounded-xl hover:bg-indigo-700 shadow-sm flex items-center justify-center gap-1.5 leading-tight text-center">
                        <span wire:loading.remove wire:target="saveWifi" class="material-symbols-outlined notranslate text-sm shrink-0" translate="no">send</span>
                        <span wire:loading wire:target="saveWifi" class="animate-spin material-symbols-outlined notranslate text-sm shrink-0" translate="no">refresh</span>
                        <span>Simpan ke Modem</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    {{-- MODAL UBAH PPPOE WAN --}}
    @if($showPppoeModal)
    <div class="fixed inset-0 z-50 flex items-start sm:items-center justify-center overflow-y-auto p-2 sm:p-4 bg-slate-900/50 backdrop-blur-sm">
        <div class="my-auto {{ $isNocLayout ? 'noc-panel-bg noc-border' : 'bg-white dark:bg-slate-800' }} rounded-2xl shadow-2xl w-full max-w-md max-h-[calc(100dvh-1rem)] sm:max-h-[90vh] min-h-0 flex flex-col overflow-hidden border border-slate-200 dark:border-slate-700">
            <div class="px-4 sm:px-6 py-3.5 sm:py-4 border-b border-slate-100 dark:border-slate-700 flex items-center justify-between gap-2 bg-slate-50 dark:bg-slate-900/50 shrink-0">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="material-symbols-outlined text-emerald-600 dark:text-emerald-400 text-[22px] shrink-0">account_circle</span>
                    <h3 class="text-sm sm:text-base font-bold text-slate-900 dark:text-slate-100 truncate">Ubah Akun PPPoE WAN</h3>
                </div>
                <button wire:click="$set('showPppoeModal', false)" class="shrink-0 text-slate-400 hover:text-slate-600 dark:text-slate-400">
                    <span class="material-symbols-outlined notranslate" translate="no">close</span>
                </button>
            </div>
            
            @if(session('error'))
            <div x-data="{ showErr: true }" x-show="showErr" class="mx-4 sm:mx-6 mt-3 sm:mt-4 p-3.5 bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 rounded-xl flex items-start gap-3 text-xs text-rose-700 dark:text-rose-300 font-medium shadow-sm shrink-0">
                <span class="material-symbols-outlined text-rose-600 dark:text-rose-400 text-lg shrink-0 notranslate" translate="no">error</span>
                <div class="flex-1 leading-relaxed min-w-0 break-words">
                    <span class="font-bold block text-rose-800 dark:text-rose-200 mb-0.5">Operasi PPPoE Gagal:</span>
                    {{ session('error') }}
                </div>
                <button type="button" @click="showErr = false" class="text-rose-400 hover:text-rose-600 dark:hover:text-rose-200 transition-colors shrink-0">
                    <span class="material-symbols-outlined text-base notranslate" translate="no">close</span>
                </button>
            </div>
            @endif

            <form wire:submit.prevent="savePppoe" class="flex flex-col flex-1 min-h-0 overflow-hidden">
                <div class="p-4 sm:p-6 space-y-4 min-h-0 flex-1 overflow-y-auto">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Username PPPoE *</label>
                        <input type="text" wire:model="pppoeEditUsername" placeholder="username@isp" required
                            class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-mono font-semibold focus:ring-2 focus:ring-emerald-500 dark:bg-slate-900 dark:text-slate-100">
                        @error('pppoeEditUsername') <span class="text-[11px] text-red-500 mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div x-data="{ showPppPass: false }">
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Password PPPoE *</label>
                        <div class="relative">
                            <input :type="showPppPass ? 'text' : 'password'" wire:model="pppoeEditPassword" placeholder="Sandi PPPoE" required
                                class="w-full px-3 py-2 pr-10 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-mono font-semibold focus:ring-2 focus:ring-emerald-500 dark:bg-slate-900 dark:text-slate-100">
                            <button type="button" @click="showPppPass = !showPppPass" class="absolute right-3 top-2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-300">
                                <span class="material-symbols-outlined text-sm" x-text="showPppPass ? 'visibility_off' : 'visibility'">visibility</span>
                            </button>
                        </div>
                        @error('pppoeEditPassword') <span class="text-[11px] text-red-500 mt-1 block">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="px-4 sm:px-6 py-3 sm:py-4 {{ $isNocLayout ? 'noc-panel-bg noc-text' : 'bg-slate-50 dark:bg-slate-900/50' }} border-t border-slate-100 dark:border-slate-700 grid grid-cols-2 sm:flex sm:items-center sm:justify-end gap-2 sm:gap-3 shrink-0">
                    <button type="button" wire:click="$set('showPppoeModal', false)" class="min-h-11 px-3 sm:px-4 py-2 text-xs font-bold text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 hover:bg-slate-50 rounded-xl text-center">Batal</button>
                    <button type="submit" wire:loading.attr="disabled" class="min-h-11 px-3 sm:px-5 py-2 text-xs font-bold text-white bg-emerald-600 rounded-xl hover:bg-emerald-700 shadow-sm flex items-center justify-center gap-1.5 leading-tight text-center">
                        <span wire:loading.remove wire:target="savePppoe" class="material-symbols-outlined notranslate text-sm shrink-0" translate="no">send</span>
                        <span wire:loading wire:target="savePppoe" class="animate-spin material-symbols-outlined notranslate text-sm shrink-0" translate="no">refresh</span>
                        <span>Simpan ke Modem</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    {{-- MODAL UBAH SUPERADMIN WEB GUI --}}
    @if($showSuperadminModal)
    <div class="fixed inset-0 z-50 flex items-start sm:items-center justify-center overflow-y-auto p-2 sm:p-4 bg-slate-900/50 backdrop-blur-sm">
        <div class="my-auto {{ $isNocLayout ? 'noc-panel-bg noc-border' : 'bg-white dark:bg-slate-800' }} rounded-2xl shadow-2xl w-full max-w-md max-h-[calc(100dvh-1rem)] sm:max-h-[90vh] min-h-0 flex flex-col overflow-hidden border border-slate-200 dark:border-slate-700">
            <div class="px-4 sm:px-6 py-3.5 sm:py-4 border-b border-slate-100 dark:border-slate-700 flex items-center justify-between gap-2 bg-slate-50 dark:bg-slate-900/50 shrink-0">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="material-symbols-outlined text-amber-600 dark:text-amber-400 text-[22px] shrink-0">admin_panel_settings</span>
                    <h3 class="text-sm sm:text-base font-bold text-slate-900 dark:text-slate-100 truncate">Ubah Akun SuperAdmin Web</h3>
                </div>
                <button wire:click="$set('showSuperadminModal', false)" class="shrink-0 text-slate-400 hover:text-slate-600 dark:text-slate-400">
                    <span class="material-symbols-outlined notranslate" translate="no">close</span>
                </button>
            </div>
            
            @if(session('error'))
            <div x-data="{ showErr: true }" x-show="showErr" class="mx-4 sm:mx-6 mt-3 sm:mt-4 p-3.5 bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 rounded-xl flex items-start gap-3 text-xs text-rose-700 dark:text-rose-300 font-medium shadow-sm shrink-0">
                <span class="material-symbols-outlined text-rose-600 dark:text-rose-400 text-lg shrink-0 notranslate" translate="no">error</span>
                <div class="flex-1 leading-relaxed min-w-0 break-words">
                    <span class="font-bold block text-rose-800 dark:text-rose-200 mb-0.5">Operasi SuperAdmin Gagal:</span>
                    {{ session('error') }}
                </div>
                <button type="button" @click="showErr = false" class="text-rose-400 hover:text-rose-600 dark:hover:text-rose-200 transition-colors shrink-0">
                    <span class="material-symbols-outlined text-base notranslate" translate="no">close</span>
                </button>
            </div>
            @endif

            <form wire:submit.prevent="saveSuperadmin" class="flex flex-col flex-1 min-h-0 overflow-hidden">
                <div class="p-4 sm:p-6 space-y-4 min-h-0 flex-1 overflow-y-auto">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Username SuperAdmin</label>
                        <input type="text" wire:model="superadminEditUser" placeholder="admin"
                            class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-mono font-semibold focus:ring-2 focus:ring-amber-500 dark:bg-slate-900 dark:text-slate-100">
                        @error('superadminEditUser') <span class="text-[11px] text-red-500 mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div x-data="{ showAdminPass: false }">
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Password SuperAdmin</label>
                        <div class="relative">
                            <input :type="showAdminPass ? 'text' : 'password'" wire:model="superadminEditPassword" placeholder="Password SuperAdmin"
                                class="w-full px-3 py-2 pr-10 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-mono font-semibold focus:ring-2 focus:ring-amber-500 dark:bg-slate-900 dark:text-slate-100">
                            <button type="button" @click="showAdminPass = !showAdminPass" class="absolute right-3 top-2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-300">
                                <span class="material-symbols-outlined text-sm" x-text="showAdminPass ? 'visibility_off' : 'visibility'">visibility</span>
                            </button>
                        </div>
                        @error('superadminEditPassword') <span class="text-[11px] text-red-500 mt-1 block">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="px-4 sm:px-6 py-3 sm:py-4 {{ $isNocLayout ? 'noc-panel-bg noc-text' : 'bg-slate-50 dark:bg-slate-900/50' }} border-t border-slate-100 dark:border-slate-700 grid grid-cols-2 sm:flex sm:items-center sm:justify-end gap-2 sm:gap-3 shrink-0">
                    <button type="button" wire:click="$set('showSuperadminModal', false)" class="min-h-11 px-3 sm:px-4 py-2 text-xs font-bold text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 hover:bg-slate-50 rounded-xl text-center">Batal</button>
                    <button type="submit" wire:loading.attr="disabled" class="min-h-11 px-3 sm:px-5 py-2 text-xs font-bold text-white bg-amber-600 rounded-xl hover:bg-amber-700 shadow-sm flex items-center justify-center gap-1.5 leading-tight text-center">
                        <span wire:loading.remove wire:target="saveSuperadmin" class="material-symbols-outlined notranslate text-sm shrink-0" translate="no">send</span>
                        <span wire:loading wire:target="saveSuperadmin" class="animate-spin material-symbols-outlined notranslate text-sm shrink-0" translate="no">refresh</span>
                        <span>Simpan ke Modem</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
