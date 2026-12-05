<div class="space-y-3.5 pb-28 sm:pb-8" x-data="diagnosticManager()">
    @section('header_title', 'Diagnostik ONT')
    {{-- Alerts --}}
    @if(session('success') || !empty($successMessage))
        <div class="p-3.5 bg-emerald-500 text-white rounded-2xl text-xs font-semibold flex items-center gap-2.5 shadow-sm animate-fadeIn">
            <span class="material-symbols-outlined text-sm">check_circle</span>
            <span>{{ session('success') ?? $successMessage }}</span>
        </div>
    @endif

    @if(session('error') || !empty($errorMessage))
        <div class="p-3.5 bg-rose-500 text-white rounded-2xl text-xs font-semibold flex items-center gap-2.5 shadow-sm animate-fadeIn">
            <span class="material-symbols-outlined text-sm">error</span>
            <span>{{ session('error') ?? $errorMessage }}</span>
        </div>
    @endif

    {{-- Header Banner --}}
    <div class="p-4 rounded-2xl shadow-md relative overflow-hidden text-white"
         style="background: linear-gradient(135deg, #4338ca 0%, #0369a1 50%, #1e40af 100%) !important; color: #ffffff !important;">
        <div class="relative z-10 flex items-center justify-between">
            <div>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-white/20 backdrop-blur-md text-[10px] font-bold uppercase tracking-wider text-white">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                    <span>Live Diagnostics</span>
                </span>
                <h2 class="text-lg font-black mt-1 text-white">Diagnostik ONT & Jaringan</h2>
                <p class="text-xs text-sky-100">Cek Redaman Optik, Status Sinyal, Reboot & Perangkat Terhubung</p>
            </div>
            <div class="w-11 h-11 rounded-2xl bg-white/10 backdrop-blur-md flex items-center justify-center border border-white/20 shrink-0">
                <span class="material-symbols-outlined text-2xl text-white notranslate" translate="no">cell_tower</span>
            </div>
        </div>
    </div>

    {{-- PENCARIAN ONT / PELANGGAN --}}
    <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-3.5 shadow-sm space-y-3">
        {{-- TOOLBAR SINKRONISASI OLT (UNTUK ONT BARU NYOLOK) --}}
        <div class="p-3 bg-gradient-to-r from-sky-50 to-indigo-50/70 dark:from-slate-900 dark:to-slate-900/90 rounded-2xl border border-sky-100 dark:border-slate-700/80 space-y-2.5">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-sky-600 dark:text-sky-400 text-base notranslate" translate="no" style="text-transform: none !important;">hub</span>
                    <span class="text-xs font-black text-slate-800 dark:text-slate-100 uppercase tracking-wider">Sinkronisasi OLT</span>
                </div>
                <span class="text-[10px] text-slate-500 dark:text-slate-400 font-medium">Ambil modem baru nyolok</span>
            </div>

            <div class="flex items-center gap-2">
                <div class="relative flex-1 min-w-0">
                    <select wire:model.live="selectedOltId"
                            class="w-full h-11 pl-3.5 pr-8 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-bold bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-sky-500 shadow-2xs">
                        <option value="">-- Pilih OLT Wilayah --</option>
                        @foreach($olts as $o)
                            <option value="{{ $o->id }}">{{ $o->name }} ({{ $o->code ?: $o->ip_address }})</option>
                        @endforeach
                    </select>
                </div>
                <button wire:click="syncSelectedOlt" type="button" wire:loading.attr="disabled"
                        class="h-11 px-4 bg-sky-600 hover:bg-sky-700 text-white rounded-xl text-xs font-bold shadow-sm transition-all flex items-center justify-center gap-1.5 shrink-0 active:scale-95 disabled:opacity-60 cursor-pointer">
                    <span wire:loading.remove wire:target="syncSelectedOlt" class="material-symbols-outlined text-base notranslate" translate="no">sync</span>
                    <span wire:loading wire:target="syncSelectedOlt" class="material-symbols-outlined animate-spin text-base notranslate" translate="no">autorenew</span>
                    <span wire:loading.remove wire:target="syncSelectedOlt">Sync OLT</span>
                    <span wire:loading wire:target="syncSelectedOlt">Sinkron...</span>
                </button>
            </div>

            @if(!empty($newlySyncedOnus))
                <div class="pt-2 border-t border-sky-100 dark:border-slate-800">
                    <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider block mb-1.5">Hasil Sync Terakhir:</span>
                    <div class="flex items-center gap-1.5 overflow-x-auto pb-1 scrollbar-none">
                        @foreach($newlySyncedOnus as $syncOnu)
                            <button wire:click="selectOnu({{ $syncOnu['id'] }})" type="button"
                                    class="px-2.5 py-1.5 bg-white dark:bg-slate-800 hover:bg-sky-50 dark:hover:bg-slate-700 border {{ ($selectedOnuId == $syncOnu['id']) ? 'border-sky-500 ring-1 ring-sky-500' : 'border-slate-200 dark:border-slate-700' }} rounded-lg text-left shrink-0 transition-all shadow-2xs cursor-pointer">
                                <div class="flex items-center gap-1.5">
                                    <span class="w-1.5 h-1.5 rounded-full {{ in_array(strtolower($syncOnu['status']), ['active', 'online']) ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                    <span class="text-[10px] font-mono font-bold text-slate-800 dark:text-slate-100">{{ $syncOnu['serial_number'] }}</span>
                                    @if($syncOnu['rx_power'])
                                        <span class="text-[9px] font-mono font-extrabold text-emerald-600 dark:text-emerald-400">{{ $syncOnu['rx_power'] }} dBm</span>
                                    @endif
                                    @if($syncOnu['is_new'] ?? false)
                                        <span class="px-1.5 py-0.5 bg-emerald-100 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 rounded text-[8px] font-black uppercase">BARU</span>
                                    @endif
                                </div>
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <div class="flex items-center justify-between pt-1">
            <div class="flex items-center gap-1.5 text-xs font-black text-slate-800 dark:text-slate-200">
                <span class="material-symbols-outlined text-sky-500 text-base notranslate" translate="no" style="text-transform: none !important;">search</span>
                <span class="uppercase tracking-wider">Pilih Perangkat ONT Pelanggan</span>
            </div>
            @if($selectedOnuId)
                <button wire:click="resetSelection" type="button"
                        class="text-[11px] font-bold text-sky-600 dark:text-sky-400 hover:underline">
                    Ganti Perangkat
                </button>
            @endif
        </div>

        @if(!$selectedOnuId)
            <div class="flex items-center gap-2">
                <div class="relative flex-1 min-w-0">
                    <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm notranslate" translate="no">search</span>
                    <input type="text" wire:model.live.debounce.300ms="searchQuery"
                           placeholder="Ketik Nama Pelanggan / SN ONT / PPPoE..."
                           class="w-full h-11 pl-10 pr-4 border border-slate-200 dark:border-slate-700 rounded-xl text-xs bg-slate-50 dark:bg-slate-900 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-sky-500 shadow-2xs">
                </div>
                <button type="button" @click="openScanner()" title="Scan Barcode / SN ONT"
                        class="h-11 px-4 bg-sky-50 hover:bg-sky-100 dark:bg-sky-950/60 dark:hover:bg-sky-900 text-sky-600 dark:text-sky-400 rounded-xl text-xs font-bold border border-sky-200 dark:border-sky-800 flex items-center justify-center gap-1.5 shrink-0 active:scale-95 transition-all">
                    <span class="material-symbols-outlined text-base notranslate" translate="no">photo_camera</span>
                    <span>Scan</span>
                </button>
            </div>

            @if(!empty($searchResults))
                <div class="divide-y divide-slate-100 dark:divide-slate-700 border border-slate-200 dark:border-slate-700 rounded-xl overflow-hidden shadow-sm bg-white dark:bg-slate-900 max-h-60 overflow-y-auto">
                    @foreach($searchResults as $res)
                        <div wire:click="selectOnu({{ $res['onu_id'] }})"
                             class="p-3 hover:bg-sky-50/70 dark:hover:bg-slate-800 cursor-pointer transition-colors flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <h4 class="text-xs font-bold text-slate-900 dark:text-white truncate">{{ $res['customer_name'] }}</h4>
                                    @if(!empty($res['is_former']))
                                        <span class="px-1.5 py-0.2 rounded text-[9px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-900/60 dark:text-amber-300">
                                            BEKAS RETUR / SWAP
                                        </span>
                                    @elseif($res['customer_name'] === 'Belum Terikat Pelanggan')
                                        <span class="px-1.5 py-0.2 rounded text-[9px] font-bold bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400">
                                            MODEM POOL
                                        </span>
                                    @endif
                                </div>
                                <p class="text-[10px] text-slate-500 truncate">
                                    @if(!empty($res['former_note']))
                                        <span class="text-amber-600 dark:text-amber-400 font-medium">{{ $res['former_note'] }}</span>
                                    @else
                                        PPPoE: {{ $res['pppoe_username'] }} • {{ $res['package'] }}
                                    @endif
                                </p>
                                <p class="text-[10px] text-sky-600 dark:text-sky-400 font-mono font-bold truncate">SN: {{ $res['serial_number'] }} ({{ $res['model'] }})</p>
                            </div>
                            <div class="text-right shrink-0 flex items-center gap-2">
                                <div>
                                    <span class="px-2 py-0.5 rounded-lg text-[9px] font-bold uppercase {{ in_array($res['status'], ['active', 'online']) ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400' }}">
                                        {{ $res['status'] }}
                                    </span>
                                    @if($res['rx_power'])
                                        <p class="text-[10px] font-bold font-mono text-emerald-600 mt-0.5">{{ $res['rx_power'] }} dBm</p>
                                    @endif
                                </div>
                                @if($res['customer_name'] === 'Belum Terikat Pelanggan' && $res['status'] === 'offline')
                                    <button type="button" 
                                            wire:click.stop="deleteOrphanOnu({{ $res['onu_id'] }})"
                                            wire:confirm="Hapus data modem hantu ini secara permanen dari database?"
                                            title="Hapus data modem hantu dari database"
                                            class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40 rounded-lg transition-colors">
                                        <span class="material-symbols-outlined notranslate text-[18px]">delete</span>
                                    </button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @elseif(strlen(trim($searchQuery)) >= 2)
                <p class="text-[11px] text-slate-400 text-center py-2">Tidak ditemukan ONT yang cocok.</p>
            @endif
        @elseif($selectedOnuId && $onu)
            @php
                $statusStr = strtolower((string) ($diagnostics['online_status'] ?? $diagnostics['status'] ?? $onu->status ?? ''));
                $optEarly = $diagnostics['optical'] ?? null;
                $rxEarly = $optEarly['rx_power_display'] 
                    ?? ($optEarly['rx_power'] ? $optEarly['rx_power'] . ' dBm' : null) 
                    ?? ($onu->rx_power_dbm ? $onu->rx_power_dbm . ' dBm' : null);
                $isTargetOnline = ($diagnostics['is_online'] ?? false)
                    || in_array($statusStr, ['online', 'active', 'connected'])
                    || (!empty($rxEarly) && $rxEarly !== 'Tidak Didukung' && $rxEarly !== 'Tidak Ada Sinyal');
            @endphp
            {{-- SUMMARY TARGET --}}
            <div class="bg-slate-50 dark:bg-slate-900 rounded-xl p-3 border border-slate-200 dark:border-slate-700/80 flex items-center justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h3 class="text-xs sm:text-sm font-black text-slate-900 dark:text-white truncate">
                            {{ $customer?->name ?? 'ONT ' . ($onu->serial_number ?? '-') }}
                        </h3>
                        @if($isTargetOnline)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                ONLINE
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300">
                                <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                OFFLINE
                            </span>
                        @endif
                    </div>
                    <p class="text-[10px] sm:text-[11px] text-slate-500 truncate mt-0.5">
                        @if($customerService)
                            PPPoE: <span class="font-bold text-slate-700 dark:text-slate-300">{{ $customerService->pppoeUser?->username ?? $customerService->username ?? '-' }}</span> • 
                            {{ $customerService->serviceProfile?->name ?? 'Layanan' }} • 
                            {{ $customer?->phone ?? '-' }}
                        @else
                            @if($formerCustomerNote)
                                <span class="text-amber-700 dark:text-amber-300 font-semibold bg-amber-50 dark:bg-amber-950/60 px-2 py-0.5 rounded border border-amber-200 dark:border-amber-800 text-[10px]">
                                    ⚠️ {{ $formerCustomerNote }}
                                </span>
                            @else
                                <span class="text-slate-500 font-semibold">Belum Tertaut Pelanggan (Modem Pool / Baru)</span>
                            @endif
                            @if(!empty($diagnostics['pppoe_username']) && $diagnostics['pppoe_username'] !== '-')
                                • PPPoE ONT: <span class="font-bold text-sky-600 dark:text-sky-400">{{ $diagnostics['pppoe_username'] }}</span>
                            @endif
                        @endif
                    </p>
                    <p class="text-[10px] font-mono font-bold text-sky-600 dark:text-sky-400 truncate">
                        SN: {{ $onu->serial_number ?? '-' }} ({{ $onu->model ?: 'ONT' }})
                    </p>
                </div>
                <div class="flex flex-col items-end gap-1.5 shrink-0">
                    <span class="px-2 py-0.5 bg-sky-100 dark:bg-sky-950 text-sky-700 dark:text-sky-300 rounded-lg text-[10px] font-extrabold uppercase">
                        Terpilih
                    </span>
                    @if(!$customer)
                        <button wire:click="openLinkCustomerModal" type="button"
                                class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-[10px] font-bold shadow-sm transition-all flex items-center gap-1 active:scale-95">
                            <span class="material-symbols-outlined text-xs notranslate" translate="no">person_add</span>
                            <span>Tautkan</span>
                        </button>
                    @endif
                </div>
            </div>
        @endif
    </div>

    @if($selectedOnuId && $onu)
        {{-- AKSI PINTAS / REMOTE ACTIONS BAR --}}
        <div class="grid grid-cols-4 gap-2">
            <button wire:click="refreshSignal" type="button"
                    class="py-2.5 px-2 bg-sky-600 hover:bg-sky-700 text-white rounded-xl text-[11px] font-bold flex flex-col items-center justify-center gap-1 shadow-sm transition-colors">
                <span wire:loading.remove wire:target="refreshSignal" class="material-symbols-outlined text-lg notranslate" translate="no">sync</span>
                <span wire:loading wire:target="refreshSignal" class="material-symbols-outlined animate-spin text-lg notranslate" translate="no">autorenew</span>
                <span>Refresh</span>
            </button>
            <button wire:click="openRebootModal" type="button"
                    class="py-2.5 px-2 bg-amber-500 hover:bg-amber-600 text-white rounded-xl text-[11px] font-bold flex flex-col items-center justify-center gap-1 shadow-sm transition-colors">
                <span class="material-symbols-outlined text-lg notranslate" translate="no">restart_alt</span>
                <span>Reboot</span>
            </button>
            <button wire:click="openWifiModal" type="button"
                    class="py-2.5 px-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-[11px] font-bold flex flex-col items-center justify-center gap-1 shadow-sm transition-colors">
                <span class="material-symbols-outlined text-lg notranslate" translate="no">wifi</span>
                <span>Ganti Wi-Fi</span>
            </button>
            <a href="{{ route('technician.swap-ont.index', ['onu_id' => $onu->id]) }}"
               class="py-2.5 px-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-[11px] font-bold flex flex-col items-center justify-center gap-1 shadow-sm transition-colors">
                <span class="material-symbols-outlined text-lg notranslate" translate="no">sync_alt</span>
                <span>Ganti ONT</span>
            </a>
        </div>

        {{-- STATUS & REDAMAN OPTIK (SIGNAL HEALTH METER) --}}
        @php
            $opt = $diagnostics['optical'] ?? null;
            $rx = $opt['rx_power_display'] 
                ?? ($opt['rx_power'] ? $opt['rx_power'] . ' dBm' : null) 
                ?? ($onu->rx_power_dbm ? $onu->rx_power_dbm . ' dBm' : null);
            $tx = $opt['tx_power_display'] 
                ?? ($opt['tx_power'] ? $opt['tx_power'] . ' dBm' : null) 
                ?? ($onu->tx_power_dbm ? $onu->tx_power_dbm . ' dBm' : null);

            $statusStr = strtolower((string) ($diagnostics['online_status'] ?? $diagnostics['status'] ?? $onu->status ?? ''));
            $isOnline = ($diagnostics['is_online'] ?? false)
                || in_array($statusStr, ['online', 'active', 'connected'])
                || (!empty($rx) && $rx !== 'Tidak Didukung' && $rx !== 'Tidak Ada Sinyal');

            // Hitung status redaman: Bagus, Warning, Buruk, Loos
            $rxStatus = 'loos';
            if ($rx && $rx !== 'Tidak Didukung' && $rx !== 'Tidak Ada Sinyal') {
                $numRx = (float) filter_var($rx, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
                if ($numRx == 0.0 || $numRx <= -31.0) {
                    $rxStatus = 'loos';
                } elseif ($numRx <= -27.0 || $numRx >= -12.0) {
                    $rxStatus = 'buruk';
                } elseif ($numRx < -24.0) {
                    $rxStatus = 'warning';
                } elseif ($numRx <= -14.0) {
                    $rxStatus = 'bagus';
                } else {
                    $rxStatus = 'warning';
                }
            } elseif ($isOnline) {
                $rxStatus = 'bagus';
            }

            $badgeLabel = match($rxStatus) {
                'bagus' => 'Bagus',
                'warning' => 'Warning',
                'buruk' => 'Buruk',
                default => 'Loos',
            };

            $healthColor = match($rxStatus) {
                'bagus' => 'emerald',
                'warning' => 'amber',
                'buruk' => 'rose',
                default => 'red',
            };
        @endphp
        <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-4 shadow-sm space-y-3">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-1.5 text-xs font-bold text-slate-800 dark:text-slate-200">
                    <span class="material-symbols-outlined text-emerald-500 text-sm notranslate" translate="no" style="text-transform: none !important;">sensors</span>
                    <span class="uppercase tracking-wider">Redaman (OPM)</span>
                </div>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-{{ $healthColor }}-100 text-{{ $healthColor }}-800 dark:bg-{{ $healthColor }}-950 dark:text-{{ $healthColor }}-300">
                    {{ $badgeLabel }}
                </span>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div class="p-3.5 bg-slate-50 dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 text-center">
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Redaman Masuk (RX Power)</span>
                    <span class="text-xl sm:text-2xl font-black font-mono mt-1 block text-{{ $healthColor }}-600 dark:text-{{ $healthColor }}-400">
                        {{ $rx ?: 'Tidak Ada Sinyal' }}
                    </span>
                    <span class="text-[9px] text-slate-400 mt-0.5 block">Standar GPON: -18 s/d -25 dBm</span>
                </div>

                <div class="p-3.5 bg-slate-50 dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 text-center">
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Sinyal Pancar (TX Power)</span>
                    <span class="text-xl sm:text-2xl font-black font-mono mt-1 block text-slate-800 dark:text-slate-100">
                        {{ $tx ?: 'Normal' }}
                    </span>
                    <span class="text-[9px] text-slate-400 mt-0.5 block">Daya Pancar Laser ONT</span>
                </div>
            </div>

            @if(!empty($opt['temperature']) || !empty($opt['voltage']))
                <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-100 dark:border-slate-700 text-[11px] text-slate-500">
                    <div>Suhu Optik: <span class="font-bold text-slate-800 dark:text-slate-200">{{ $opt['temperature'] ?? '-' }}</span></div>
                    <div>Voltase BOSA: <span class="font-bold text-slate-800 dark:text-slate-200">{{ $opt['voltage'] ?? '-' }}</span></div>
                </div>
            @endif
        </div>

        {{-- STATUS PERANGKAT & HARDWARE --}}
        <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-4 shadow-sm space-y-3">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-1.5 text-xs font-bold text-slate-800 dark:text-slate-200">
                    <span class="material-symbols-outlined text-indigo-500 text-sm notranslate" translate="no" style="text-transform: none !important;">info</span>
                    <span class="uppercase tracking-wider">Informasi Hardware & Jaringan</span>
                </div>
                @if($isOnline)
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300 flex items-center gap-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        ONLINE
                    </span>
                @else
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300 flex items-center gap-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                        OFFLINE
                    </span>
                @endif
            </div>

            <div class="grid grid-cols-2 gap-2.5 text-xs">
                <div>
                    <span class="text-slate-400 block text-[10px] uppercase font-bold">Serial Number (SN):</span>
                    <span class="font-mono font-bold text-slate-900 dark:text-white">{{ $onu->serial_number }}</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px] uppercase font-bold">MAC Address:</span>
                    <span class="font-mono font-bold text-slate-700 dark:text-slate-300">{{ $onu->mac_address ?: ($diagnostics['mac_address'] ?? '-') }}</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px] uppercase font-bold">Model / Vendor:</span>
                    <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $onu->model ?: 'ONT' }} ({{ $onu->vendor?->name ?? 'GPON' }})</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px] uppercase font-bold">IP WAN:</span>
                    <span class="font-mono text-slate-800 dark:text-slate-200"><x-ui.ip-link :ip="$onu->ip_address ?: ($diagnostics['ip_address'] ?? null)" /></span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px] uppercase font-bold">PPPoE WAN:</span>
                    <span class="font-mono font-bold text-sky-600 dark:text-sky-400">{{ $diagnostics['pppoe_username'] ?? $customerService?->pppoeUser?->username ?? $customerService?->username ?? '-' }}</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px] uppercase font-bold">Uptime (Masa Hidup):</span>
                    <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $diagnostics['uptime'] ?? '-' }}</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px] uppercase font-bold">Last Inform GenieACS:</span>
                    <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $diagnostics['last_inform_formatted'] ?? ($onu->last_seen_at ? $onu->last_seen_at->format('d/m/Y H:i') : '-') }}</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px] uppercase font-bold">OLT & PON:</span>
                    <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $onu->olt?->name ?? 'OLT Core' }} ({{ $onu->formatted_pon_port ?: 'PON -' }})</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px] uppercase font-bold">Titik ODP:</span>
                    <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $onu->odp?->name ?? 'ODP Belum Terikat' }}</span>
                </div>
            </div>
        </div>

        {{-- INFORMASI WI-FI & DAFTAR PERANGKAT TERHUBUNG --}}
        @php
            $wifi = $diagnostics['wifi'] ?? null;
            $clients = $wifi['clients'] ?? [];
        @endphp
        <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-3.5 sm:p-4 shadow-sm space-y-3">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-1.5 min-w-0 text-xs font-bold text-slate-800 dark:text-slate-200">
                    <span class="material-symbols-outlined text-indigo-500 text-base shrink-0 notranslate" translate="no" style="text-transform: none !important;">devices</span>
                    <span class="uppercase tracking-wider truncate">Perangkat Terhubung</span>
                </div>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-300 shrink-0 whitespace-nowrap">
                    {{ count($clients) }} Perangkat
                </span>
            </div>

            <div class="p-3 bg-indigo-50/50 dark:bg-indigo-950/20 rounded-xl border border-indigo-100 dark:border-indigo-900/40 flex items-center justify-between text-xs">
                <div>
                    <span class="text-[10px] text-slate-400 uppercase font-bold block">SSID Wi-Fi Utama:</span>
                    <span class="font-bold text-slate-900 dark:text-white">{{ $wifi['ssid_24'] ?? ($onu->wifi_ssid ?: 'WINETS') }}</span>
                </div>
                <button wire:click="openWifiModal" type="button"
                        class="px-2.5 py-1 bg-white dark:bg-slate-800 text-indigo-600 dark:text-indigo-400 font-bold rounded-lg border border-indigo-200 dark:border-indigo-800 text-[10px]">
                    Ubah Wi-Fi
                </button>
            </div>

            @if(empty($clients))
                <div class="py-6 text-center text-slate-400 text-xs">
                    <span class="material-symbols-outlined text-3xl mb-1 text-slate-300 notranslate" translate="no">wifi_off</span>
                    <p>Belum ada daftar perangkat terhubung atau modem belum mengirimkan inform LAN.</p>
                </div>
            @else
                <div class="divide-y divide-slate-100 dark:divide-slate-700 border border-slate-100 dark:border-slate-700 rounded-xl overflow-hidden">
                    @foreach($clients as $client)
                        <div class="p-2.5 sm:p-3 flex items-center justify-between gap-2 hover:bg-slate-50 dark:hover:bg-slate-900/50 transition-colors">
                            <div class="flex items-center gap-2.5 min-w-0 flex-1">
                                <div class="w-8 h-8 rounded-lg {{ $client['interface_type'] === 'Ethernet' ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/40' : 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40' }} flex items-center justify-center shrink-0">
                                    <span class="material-symbols-outlined text-sm notranslate" translate="no">
                                        {{ $client['interface_type'] === 'Ethernet' ? 'lan' : 'smartphone' }}
                                    </span>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <h5 class="text-xs font-bold text-slate-900 dark:text-white truncate">
                                        {{ $client['host_name'] ?: 'Perangkat Tanpa Nama' }}
                                    </h5>
                                    <p class="text-[10px] font-mono text-slate-500 truncate">
                                        <x-ui.ip-link :ip="$client['ip_address'] ?? null" /> • {{ $client['mac_address'] }}
                                    </p>
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <span class="px-2 py-0.5 rounded-md text-[9px] font-bold uppercase {{ $client['active'] ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500' }}">
                                    {{ $client['active'] ? 'Aktif' : 'Standby' }}
                                </span>
                                <span class="text-[10px] block text-slate-400 mt-0.5">{{ $client['interface_type'] }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- KONFIGURASI WAN (PPP/INTERNET) VIA GenieACS --}}
        @if($acsDevice)
            <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-3.5 sm:p-4 shadow-sm space-y-3">
                <div class="flex items-center gap-1.5 min-w-0 text-xs font-bold text-slate-800 dark:text-slate-200">
                    <span class="material-symbols-outlined text-sky-500 text-base shrink-0 notranslate" translate="no" style="text-transform: none !important;">settings_ethernet</span>
                    <span class="uppercase tracking-wider truncate">Konfigurasi WAN (PPP / Internet)</span>
                </div>
                @livewire(\App\Livewire\ACS\Device\WanManager::class, ['device' => $acsDevice], key('wan-manager-' . $acsDevice->id))
            </div>
        @else
            <div class="p-3.5 bg-amber-50 dark:bg-amber-950/30 rounded-2xl border border-amber-200 dark:border-amber-900/50 text-xs text-amber-800 dark:text-amber-200 flex items-center gap-2">
                <span class="material-symbols-outlined text-base shrink-0 notranslate" translate="no">info</span>
                <span>Perangkat ini belum tersinkron dengan GenieACS, sehingga konfigurasi WAN belum tersedia. Jalankan Sinkronisasi OLT terlebih dahulu.</span>
            </div>
        @endif

        {{-- AKSI LANJUTAN: CABUT / DISMANTLE PERANGKAT --}}
        <div class="pt-2">
            <a href="{{ route('technician.dismantle.index', ['onu_id' => $onu->id]) }}"
               class="w-full py-3 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl text-xs font-bold flex items-center justify-center gap-1.5 transition-colors">
                <span class="material-symbols-outlined text-sm text-rose-500 notranslate" translate="no">power_off</span>
                <span>Pembongkaran / Cabut ONT Pelanggan</span>
            </a>
        </div>
    @endif

    {{-- MODAL REBOOT ONT --}}
    @if($showRebootModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm animate-fadeIn">
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-5 max-w-sm w-full space-y-4 shadow-2xl">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <div class="w-8 h-8 rounded-lg bg-amber-100 dark:bg-amber-900/50 text-amber-600 flex items-center justify-center">
                            <span class="material-symbols-outlined text-sm notranslate" translate="no">restart_alt</span>
                        </div>
                        <h3 class="text-sm font-black text-slate-900 dark:text-slate-100">Reboot Perangkat ONT</h3>
                    </div>
                    <button wire:click="$set('showRebootModal', false)" type="button" class="text-slate-400 hover:text-slate-600">
                        <span class="material-symbols-outlined text-sm notranslate" translate="no">close</span>
                    </button>
                </div>

                <p class="text-xs text-slate-600 dark:text-slate-300">
                    Kirim perintah restart/reboot ke modem <strong class="text-slate-900 dark:text-white">{{ $onu?->serial_number }}</strong> via TR-069 GenieACS.
                </p>

                @if($rebootStatusMessage)
                    <div class="p-3 bg-amber-50 dark:bg-amber-950/40 rounded-xl border border-amber-200 text-xs text-amber-900 dark:text-amber-200">
                        {{ $rebootStatusMessage }}
                    </div>
                @endif

                <div class="flex gap-2 pt-2">
                    <button wire:click="$set('showRebootModal', false)" type="button"
                            class="flex-1 py-2.5 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 rounded-xl text-xs font-bold hover:bg-slate-200 transition-colors">
                        Tutup
                    </button>
                    @if(!$rebootStatusMessage)
                        <button wire:click="executeReboot" type="button"
                                class="flex-1 py-2.5 bg-amber-600 hover:bg-amber-700 text-white rounded-xl text-xs font-bold shadow-md transition-colors flex items-center justify-center gap-1">
                            <span wire:loading.remove wire:target="executeReboot">Kirim Reboot</span>
                            <span wire:loading wire:target="executeReboot">Mengirim...</span>
                        </button>
                    @else
                        <button wire:click="verifyReboot" type="button"
                                class="flex-1 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md transition-colors">
                            Cek Status Hidup
                        </button>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL UBAH WI-FI --}}
    @if($showWifiModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm animate-fadeIn">
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-5 max-w-sm w-full space-y-4 shadow-2xl">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <div class="w-8 h-8 rounded-lg bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 flex items-center justify-center">
                            <span class="material-symbols-outlined text-sm notranslate" translate="no">wifi</span>
                        </div>
                        <h3 class="text-sm font-black text-slate-900 dark:text-slate-100">Ubah Konfigurasi Wi-Fi</h3>
                    </div>
                    <button wire:click="$set('showWifiModal', false)" type="button" class="text-slate-400 hover:text-slate-600">
                        <span class="material-symbols-outlined text-sm notranslate" translate="no">close</span>
                    </button>
                </div>

                <div class="space-y-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Nama Wi-Fi (SSID)</label>
                        <input type="text" wire:model="wifi_ssid"
                               class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-bold bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100">
                        @error('wifi_ssid') <span class="text-rose-500 text-[10px] mt-0.5 block">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Password Wi-Fi Baru (Kosongkan jika tidak diubah)</label>
                        <input type="text" wire:model="wifi_password" placeholder="Minimal 8 karakter..."
                               class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-mono font-bold bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100">
                        @error('wifi_password') <span class="text-rose-500 text-[10px] mt-0.5 block">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="flex gap-2 pt-2">
                    <button wire:click="$set('showWifiModal', false)" type="button"
                            class="flex-1 py-2.5 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 rounded-xl text-xs font-bold hover:bg-slate-200 transition-colors">
                        Batal
                    </button>
                    <button wire:click="saveWifi" type="button"
                            class="flex-1 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold shadow-md transition-colors flex items-center justify-center gap-1">
                        <span wire:loading.remove wire:target="saveWifi">Terapkan ke ONT</span>
                        <span wire:loading wire:target="saveWifi">Mengirim...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL TAUTKAN PELANGGAN --}}
    @if($showLinkCustomerModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm animate-fadeIn">
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-5 max-w-md w-full space-y-4 shadow-2xl">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <div class="w-8 h-8 rounded-lg bg-emerald-100 dark:bg-emerald-900/50 text-emerald-600 flex items-center justify-center">
                            <span class="material-symbols-outlined text-sm notranslate" translate="no">person_add</span>
                        </div>
                        <div>
                            <h3 class="text-sm font-black text-slate-900 dark:text-slate-100">Tautkan ONT ke Pelanggan</h3>
                            <p class="text-[10px] text-slate-500">SN: {{ $onu->serial_number ?? '-' }}</p>
                        </div>
                    </div>
                    <button wire:click="$set('showLinkCustomerModal', false)" type="button" class="text-slate-400 hover:text-slate-600">
                        <span class="material-symbols-outlined text-sm notranslate" translate="no">close</span>
                    </button>
                </div>

                <div class="space-y-3">
                    <div class="relative">
                        <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm notranslate" translate="no">search</span>
                        <input type="text" wire:model.live.debounce.300ms="customerSearchQuery"
                               placeholder="Cari Nama / No HP / PPPoE Pelanggan..."
                               class="w-full pl-9 pr-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-emerald-500">
                    </div>

                    @if(!empty($customerSearchResults))
                        <div class="divide-y divide-slate-100 dark:divide-slate-700 border border-slate-200 dark:border-slate-700 rounded-xl overflow-hidden shadow-sm bg-white dark:bg-slate-800 max-h-52 overflow-y-auto">
                            @foreach($customerSearchResults as $csRes)
                                <div wire:click="linkCustomer({{ $csRes['id'] }})"
                                     class="p-2.5 hover:bg-emerald-50/70 dark:hover:bg-slate-700 cursor-pointer transition-colors flex items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        <h4 class="text-xs font-bold text-slate-900 dark:text-white truncate">{{ $csRes['customer_name'] }}</h4>
                                        <p class="text-[10px] text-slate-500 truncate">PPPoE: <span class="font-bold text-slate-700 dark:text-slate-300">{{ $csRes['pppoe_username'] }}</span> • {{ $csRes['package'] }}</p>
                                        <p class="text-[10px] text-emerald-600 dark:text-emerald-400 font-mono truncate">HP: {{ $csRes['phone'] }} ({{ $csRes['customer_code'] }})</p>
                                    </div>
                                    <button type="button"
                                            class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-[10px] font-bold shrink-0 shadow-sm">
                                        Pilih
                                    </button>
                                </div>
                            @endforeach
                        </div>
                    @elseif(strlen(trim($customerSearchQuery)) >= 2)
                        <p class="text-[11px] text-slate-400 text-center py-3">Tidak ditemukan data pelanggan.</p>
                    @else
                        <p class="text-[11px] text-slate-400 text-center py-2">Ketik minimal 2 karakter untuk mencari pelanggan.</p>
                    @endif
                </div>

                <div class="pt-2">
                    <button wire:click="$set('showLinkCustomerModal', false)" type="button"
                            class="w-full py-2 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 rounded-xl text-xs font-bold hover:bg-slate-200 transition-colors">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL SCANNER BARCODE KAMERA --}}
    <div x-show="scannerOpen"
         style="display: none;"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm animate-fadeIn">
        <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-5 max-w-sm w-full space-y-4 shadow-2xl">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-lg bg-sky-100 dark:bg-sky-900/50 text-sky-600 flex items-center justify-center">
                        <span class="material-symbols-outlined text-sm notranslate" translate="no">photo_camera</span>
                    </div>
                    <h3 class="text-sm font-black text-slate-900 dark:text-slate-100">Scan Barcode / SN ONT</h3>
                </div>
                <button type="button" @click="closeScanner()" class="text-slate-400 hover:text-slate-600">
                    <span class="material-symbols-outlined text-sm notranslate" translate="no">close</span>
                </button>
            </div>

            <div class="rounded-2xl overflow-hidden border-2 border-sky-500 relative bg-black aspect-video flex items-center justify-center">
                <div id="diag-camera-reader" class="w-full"></div>
            </div>

            <template x-if="cameraError">
                <div class="p-3 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 rounded-xl text-xs text-amber-800 dark:text-amber-200 space-y-1">
                    <p class="font-bold flex items-center gap-1">
                        <span class="material-symbols-outlined text-sm">warning</span>
                        <span>Akses Live Kamera Terkendala</span>
                    </p>
                    <p class="text-[11px]" x-text="cameraErrorMsg"></p>
                </div>
            </template>

            <p class="text-[11px] text-slate-500 dark:text-slate-400 text-center">
                Arahkan kamera ke barcode stiker belakang modem ONT atau ambil foto secara langsung.
            </p>

            {{-- Fallback native file / capture scanner --}}
            <label class="w-full py-2.5 bg-sky-600 hover:bg-sky-700 text-white rounded-xl text-xs font-bold flex items-center justify-center gap-2 cursor-pointer shadow-sm active:scale-95 transition-all">
                <span class="material-symbols-outlined text-sm notranslate" translate="no">photo_camera</span>
                <span>Ambil Foto Barcode (Kamera HP)</span>
                <input type="file" accept="image/*" capture="environment" class="hidden" @change="scanFromFile($event)">
            </label>

            <button type="button" @click="closeScanner()"
                    class="w-full py-2.5 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 rounded-xl text-xs font-bold hover:bg-slate-200 transition-colors">
                Tutup Kamera
            </button>
        </div>
    </div>

    {{-- Script HTML5 QR Code Scanner --}}
    <script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>
    <script>
        function diagnosticManager() {
            return {
                scannerOpen: false,
                html5Scanner: null,
                cameraError: false,
                cameraErrorMsg: '',

                openScanner() {
                    this.scannerOpen = true;
                    this.cameraError = false;
                    this.cameraErrorMsg = '';
                    this.$nextTick(() => {
                        if (!this.html5Scanner) {
                            this.html5Scanner = new Html5Qrcode("diag-camera-reader");
                        }
                        this.html5Scanner.start(
                            { facingMode: "environment" },
                            { fps: 10, qrbox: { width: 250, height: 120 } },
                            (decodedText) => {
                                this.closeScanner();
                                $wire.set('searchQuery', decodedText.trim());
                                $wire.call('updatedSearchQuery');
                            },
                            (err) => {}
                        ).catch((err) => {
                            console.warn("Live camera stream error:", err);
                            this.cameraError = true;
                            this.cameraErrorMsg = "Izin live kamera ditolak atau tidak didukung di browser ini. Silakan gunakan tombol 'Ambil Foto Barcode' di atas untuk memindai langsung.";
                        });
                    });
                },

                scanFromFile(event) {
                    const file = event.target.files && event.target.files[0];
                    if (!file) return;
                    if (!this.html5Scanner) {
                        this.html5Scanner = new Html5Qrcode("diag-camera-reader");
                    }
                    this.html5Scanner.scanFile(file, true)
                        .then(decodedText => {
                            this.closeScanner();
                            $wire.set('searchQuery', decodedText.trim());
                            $wire.call('updatedSearchQuery');
                        })
                        .catch(err => {
                            alert("Barcode atau SN tidak terdeteksi pada foto. Pastikan gambar jelas dan fokus ke barcode.");
                        });
                },

                closeScanner() {
                    if (this.html5Scanner) {
                        this.html5Scanner.stop().catch(() => {}).finally(() => {
                            this.scannerOpen = false;
                            this.cameraError = false;
                        });
                    } else {
                        this.scannerOpen = false;
                        this.cameraError = false;
                    }
                }
            };
        }
    </script>
</div>
