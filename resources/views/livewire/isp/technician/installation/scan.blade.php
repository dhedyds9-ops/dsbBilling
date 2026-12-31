<div class="space-y-3.5 pb-6">
    @section('header_title', 'Scan Perangkat ONU')
    <div class="bg-indigo-600 text-white p-3.5 sm:p-4 rounded-2xl shadow-md">
        <div class="flex items-center gap-2 mb-1">
            <span class="material-symbols-outlined text-lg sm:text-xl">qr_code_scanner</span>
            <h2 class="text-base sm:text-lg font-black">Scan Perangkat ONU</h2>
        </div>
        <p class="text-xs text-indigo-100">Gunakan kamera HP atau ketik manual Serial Number / MAC Address modem pelanggan.</p>
    </div>

    <div class="flex flex-col gap-3.5">
        <!-- Area Scan Kamera -->
        <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 p-4 space-y-4">

            {{-- Pemindai Barcode / Serial Number (SSOT: ds-barcode-scanner) --}}
            <x-ds-barcode-scanner
                wire:model="serialNumber"
                action="scanBarcode"
                label="Serial Number / MAC Address"
                placeholder="ZTEGC1234567 / HWTC..."
                hint="Ketik manual bila kamera tidak dapat diakses."
                :error="$errors->first('serialNumber')"
            />

            <div class="flex gap-2">
                <button type="button" wire:click="scanBarcode" class="flex-1 bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2.5 px-4 rounded-xl shadow-sm transition-colors flex items-center justify-center gap-1 text-sm active:scale-95">
                    <span wire:loading.remove wire:target="scanBarcode" class="material-symbols-outlined notranslate text-[18px]" translate="no">search</span>
                    <span wire:loading wire:target="scanBarcode" class="material-symbols-outlined notranslate animate-spin text-[18px]" translate="no">autorenew</span>
                    Proses Scan
                </button>
                @if($scanResult)
                    <button type="button" wire:click="resetScan" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-700 dark:hover:bg-slate-600 dark:text-white rounded-xl font-medium transition-colors">
                        <span class="material-symbols-outlined notranslate text-[18px]" translate="no">refresh</span>
                    </button>
                @endif
            </div>
        </div>

        <!-- Hasil Scan -->
        <div class="bg-slate-50 dark:bg-slate-800/50 rounded-2xl border border-slate-200 dark:border-slate-700 p-4 flex flex-col justify-center w-full relative">
            @if(!$scanResult)
                <div class="text-center text-slate-400 dark:text-slate-500 py-6">
                    <span class="material-symbols-outlined notranslate text-4xl mb-2 opacity-50" translate="no">search</span>
                    <p class="text-xs">Menunggu input hasil pemindaian...</p>
                </div>
            @elseif($scanResult === 'not_found')
                <div class="text-center text-red-500 py-6">
                    <span class="material-symbols-outlined notranslate text-4xl mb-2" translate="no">error</span>
                    <h3 class="text-base font-bold mb-1">Format Tidak Dikenali</h3>
                    <p class="text-xs text-slate-600 dark:text-slate-400">Pastikan Serial Number atau MAC Address sesuai label perangkat.</p>
                </div>
            @elseif($scanResult === 'unregistered')
                <div class="w-full space-y-3">
                    <div class="bg-amber-500/10 text-amber-700 dark:text-amber-400 p-3.5 rounded-2xl flex gap-2.5 items-start border border-amber-200 dark:border-amber-800/60">
                        <span class="material-symbols-outlined notranslate text-base mt-0.5" translate="no">info</span>
                        <div>
                            <h4 class="font-bold text-sm">ONU Belum Terdaftar di Sistem</h4>
                            <p class="text-xs opacity-90 mt-0.5">Perangkat ini belum terikat ke pelanggan manapun dan siap diregistrasi.</p>
                        </div>
                    </div>

                    <div class="bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200 dark:border-slate-700 shadow-sm space-y-3">
                        <div class="grid grid-cols-2 gap-3 border-b border-slate-100 dark:border-slate-800 pb-3">
                            <div>
                                <p class="text-[10px] text-slate-400 uppercase font-semibold">Serial Number</p>
                                <p class="font-mono font-bold text-slate-900 dark:text-white text-xs">{{ $scannedOnu['serial_number'] }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] text-slate-400 uppercase font-semibold">Status Registrasi</p>
                                <span class="inline-flex px-2 py-0.5 text-[10px] font-bold rounded-lg bg-amber-100 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300">
                                    BELUM REGISTRASI
                                </span>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <p class="text-[10px] text-slate-400 uppercase font-semibold">Model / Tipe</p>
                                <p class="font-bold text-slate-800 dark:text-slate-200 text-xs">{{ $scannedOnu['model'] }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] text-slate-400 uppercase font-semibold">Status Koneksi</p>
                                <p class="font-bold text-slate-800 dark:text-slate-200 text-xs">{{ $scannedOnu['olt_name'] }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="mt-4">
                        <a href="{{ route('technician.installation.wizard', ['onu_sn' => $scannedOnu['serial_number']]) }}" class="w-full flex items-center justify-center gap-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-2.5 px-4 rounded-xl shadow-sm text-sm transition-all active:scale-95">
                            <span class="material-symbols-outlined notranslate text-[18px]" translate="no">add_circle</span>
                            Registrasi via Wizard PSB
                        </a>
                    </div>
                </div>
            @elseif($scanResult === 'found')
                <div class="w-full space-y-3">
                    {{-- Alert Status Terdaftar --}}
                    <div class="bg-emerald-500/10 text-emerald-800 dark:text-emerald-300 p-3.5 rounded-2xl flex gap-2.5 items-start border border-emerald-200 dark:border-emerald-800/60">
                        <span class="material-symbols-outlined notranslate text-base mt-0.5 text-emerald-600 dark:text-emerald-400" translate="no">check_circle</span>
                        <div>
                            <h4 class="font-bold text-sm">ONU Sudah Terdaftar & Aktif!</h4>
                            <p class="text-xs opacity-90 mt-0.5">Perangkat ini sudah terikat ke data pelanggan di sistem.</p>
                        </div>
                    </div>

                    {{-- Data Pemilik / Pelanggan --}}
                    <div class="bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200 dark:border-slate-700 shadow-sm space-y-3">
                        <div class="flex items-center gap-3 border-b border-slate-100 dark:border-slate-800 pb-3">
                            <div class="w-11 h-11 bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 rounded-2xl flex items-center justify-center shrink-0 border border-indigo-100 dark:border-indigo-900/50">
                                <span class="material-symbols-outlined notranslate text-xl" translate="no">person</span>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <h4 class="font-black text-slate-900 dark:text-white text-sm truncate">{{ $scannedOnu['customer_name'] }}</h4>
                                    <span class="px-2 py-0.5 bg-emerald-100 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 text-[10px] font-black rounded-lg uppercase shrink-0">
                                        {{ $scannedOnu['status'] }}
                                    </span>
                                </div>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                    Kode: <span class="font-mono font-bold text-slate-700 dark:text-slate-300">{{ $scannedOnu['customer_code'] }}</span>
                                    • Layanan: <span class="font-bold text-indigo-600 dark:text-indigo-400">{{ $scannedOnu['package_name'] }}</span>
                                </p>
                            </div>
                        </div>

                        {{-- Info Teknis Jaringan & OLT --}}
                        <div class="grid grid-cols-2 gap-3 text-xs pt-1">
                            <div>
                                <p class="text-[10px] text-slate-400 uppercase font-semibold">Serial Number</p>
                                <p class="font-mono font-bold text-slate-900 dark:text-white text-xs truncate">{{ $scannedOnu['serial_number'] }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] text-slate-400 uppercase font-semibold">Redaman Optik (RX)</p>
                                <p class="font-mono font-bold text-xs {{ !empty($scannedOnu['rx_power']) && $scannedOnu['rx_power'] > -27 ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400' }}">
                                    {{ !empty($scannedOnu['rx_power']) ? $scannedOnu['rx_power'] . ' dBm' : 'Normal (-20.0 dBm)' }}
                                </p>
                            </div>
                            <div>
                                <p class="text-[10px] text-slate-400 uppercase font-semibold">Terhubung OLT</p>
                                <p class="font-bold text-slate-800 dark:text-slate-200 text-xs truncate">{{ $scannedOnu['olt_name'] }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] text-slate-400 uppercase font-semibold">PON Port</p>
                                <p class="font-mono font-bold text-slate-800 dark:text-slate-200 text-xs truncate">{{ $scannedOnu['pon_port'] }}</p>
                            </div>
                        </div>
                    </div>

                    {{-- Quick Action Buttons Lapangan --}}
                    <div class="grid grid-cols-2 gap-2 pt-1">
                        <a href="{{ route('technician.diagnostic.index', array_filter(['onu_id' => $scannedOnu['id'] ?? null, 'sn' => $scannedOnu['serial_number'] ?? null])) }}"
                           class="py-2.5 px-3 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold flex items-center justify-center gap-1.5 shadow-sm transition-all active:scale-95">
                            <span class="material-symbols-outlined notranslate text-sm" translate="no">troubleshoot</span>
                            <span>Diagnosa Sinyal</span>
                        </a>
                        <a href="{{ route('technician.swap-ont.index', ['old_sn' => $scannedOnu['serial_number']]) }}"
                           class="py-2.5 px-3 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold flex items-center justify-center gap-1.5 shadow-sm transition-all active:scale-95">
                            <span class="material-symbols-outlined notranslate text-sm" translate="no">sync_alt</span>
                            <span>Ganti / Swap ONT</span>
                        </a>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

