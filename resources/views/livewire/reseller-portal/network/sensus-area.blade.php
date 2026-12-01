@section('page_title')
    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:22px">radar</span>
    <span class="text-base sm:text-lg">Sensus Area & Audit Jalur</span>
@endsection

<div class="space-y-4 pb-10 min-w-0 max-w-full overflow-x-hidden">
    @if(session('success'))
        <div class="flex items-center gap-2.5 px-3.5 py-2.5 bg-emerald-50 dark:bg-emerald-900/30 border border-emerald-200 dark:border-emerald-700 rounded-xl text-emerald-700 dark:text-emerald-400 text-xs sm:text-sm font-medium">
            <span class="material-symbols-outlined notranslate shrink-0" translate="no" style="font-size:18px">check_circle</span>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="flex items-center gap-2.5 px-3.5 py-2.5 bg-rose-50 dark:bg-rose-900/30 border border-rose-200 dark:border-rose-700 rounded-xl text-rose-700 dark:text-rose-400 text-xs sm:text-sm font-medium">
            <span class="material-symbols-outlined notranslate shrink-0" translate="no" style="font-size:18px">error</span>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        {{-- FORM SENSUS --}}
        <div class="lg:col-span-7 space-y-3 min-w-0">
            <div class="bg-gradient-to-r from-indigo-600 to-blue-600 text-white p-3 sm:p-4 rounded-xl shadow-sm flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined notranslate text-lg" translate="no">radar</span>
                        <h2 class="text-sm sm:text-base font-bold truncate">Pendataan Sensus Area</h2>
                    </div>
                    <p class="text-[11px] sm:text-xs text-indigo-100 mt-0.5 line-clamp-2">Validasi SN ONT, OLT, port ODP & titik GPS pelanggan di lapangan.</p>
                </div>
                <div class="flex items-center gap-1.5 shrink-0">
                    <a href="{{ route('reseller-portal.network.map') }}" class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-white/15 hover:bg-white/25 text-white rounded-lg text-[11px] font-semibold transition-colors whitespace-nowrap">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:15px">map</span>
                        <span class="hidden sm:inline">Peta</span>
                    </a>
                    <a href="{{ route('reseller-portal.network.onus.index') }}" class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-white/15 hover:bg-white/25 text-white rounded-lg text-[11px] font-semibold transition-colors whitespace-nowrap">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:15px">router</span>
                        <span class="hidden sm:inline">ONU</span>
                    </a>
                </div>
            </div>

            {{-- Mode Toggle: Pelanggan Resmi vs Titipan --}}
            <div class="bg-slate-100 dark:bg-slate-800 p-1 rounded-xl flex items-center gap-1 border border-slate-200 dark:border-slate-700">
                <button type="button" wire:click="$set('is_titipan', false)"
                    class="flex-1 py-1.5 sm:py-2 px-2.5 rounded-lg text-xs font-bold transition-all flex items-center justify-center gap-1.5 {{ !$is_titipan ? 'bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 shadow-sm' : 'text-slate-500 hover:text-slate-800 dark:hover:text-slate-200' }}">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">person</span>
                    <span>Pelanggan Resmi</span>
                </button>
                <button type="button" wire:click="$set('is_titipan', true)"
                    class="flex-1 py-1.5 sm:py-2 px-2.5 rounded-lg text-xs font-bold transition-all flex items-center justify-center gap-1.5 {{ $is_titipan ? 'bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 shadow-sm' : 'text-slate-500 hover:text-slate-800 dark:hover:text-slate-200' }}">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">home_work</span>
                    <span>Titipan / Non-Pelanggan</span>
                </button>
            </div>

            <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-3 sm:p-4 space-y-3">
                @if(!$is_titipan)
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1 uppercase">Pilih Pelanggan (*)</label>
                        <x-ds-searchable-select
                            wire:model="customer_id"
                            strategy="remote"
                            search-action="searchCustomers"
                            placeholder="-- Pilih Pelanggan --"
                            search-placeholder="Cari nama, kode, atau no HP..."
                            :selected-label="$this->selectedCustomerLabel"
                            :error="$errors->first('customer_id')"
                        />
                    </div>
                @else
                    <div class="space-y-2.5">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1 uppercase">Nama Pemilik / Lokasi Titipan (*)</label>
                            <input type="text" wire:model="titipan_name"
                                class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-xs sm:text-sm bg-slate-50 dark:bg-slate-900 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                                placeholder="Contoh: Rumah Pak RT 02 / Pos Ronda">
                            @error('titipan_name') <span class="text-rose-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1 uppercase">Catatan Titipan (Opsional)</label>
                            <input type="text" wire:model="titipan_notes"
                                class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-xs sm:text-sm bg-slate-50 dark:bg-slate-900 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                                placeholder="Keterangan perangkat titipan / relay">
                        </div>
                    </div>
                @endif

                <div class="grid grid-cols-3 gap-2">
                    <div class="col-span-2">
                        <label class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1 uppercase">Titik ODP (*)</label>
                        <x-ds-searchable-select
                            wire:model="odp_id"
                            strategy="local"
                            :options="$odpsOptions"
                            placeholder="-- Pilih ODP --"
                            search-placeholder="Cari nama/kode ODP..."
                            :error="$errors->first('odp_id')"
                        />
                    </div>
                    <div class="col-span-1">
                        <label class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1 uppercase">Port ODP</label>
                        <input type="number" wire:model="odp_port" min="1" max="128"
                            class="w-full px-2.5 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-xs sm:text-sm bg-slate-50 dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-bold text-center focus:ring-2 focus:ring-indigo-500"
                            placeholder="1">
                        @error('odp_port') <span class="text-rose-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="grid grid-cols-3 gap-2">
                    <div class="col-span-2">
                        <label class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1 uppercase">OLT Pusat (*)</label>
                        <x-ds-searchable-select
                            wire:model="olt_id"
                            strategy="local"
                            :options="$oltsOptions"
                            placeholder="-- Pilih OLT --"
                            search-placeholder="Cari OLT..."
                            :error="$errors->first('olt_id')"
                        />
                    </div>
                    <div class="col-span-1">
                        <label class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1 uppercase">PON Port</label>
                        <input type="number" wire:model="pon_port" min="1" max="32"
                            class="w-full px-2.5 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-xs sm:text-sm bg-slate-50 dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-bold text-center focus:ring-2 focus:ring-indigo-500"
                            placeholder="1">
                        @error('pon_port') <span class="text-rose-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1 uppercase">Barcode / Serial Number ONT (*)</label>
                    <div x-data="{
                        scannerOpen: false,
                        html5QrcodeScanner: null,
                        startScanner() {
                            this.scannerOpen = true;
                            if (typeof Html5QrcodeScanner === 'undefined') {
                                let script = document.createElement('script');
                                script.src = 'https://unpkg.com/html5-qrcode';
                                script.onload = () => this.initScanner();
                                document.head.appendChild(script);
                            } else {
                                this.initScanner();
                            }
                        },
                        initScanner() {
                            this.$nextTick(() => {
                                this.html5QrcodeScanner = new Html5QrcodeScanner(
                                    'reseller-reader-audit', { fps: 10, qrbox: { width: 240, height: 100 } }, false
                                );
                                this.html5QrcodeScanner.render(
                                    (t) => { @this.set('onu_sn', t); this.closeScanner(); },
                                    () => {}
                                );
                            });
                        },
                        closeScanner() {
                            if (this.html5QrcodeScanner) this.html5QrcodeScanner.clear();
                            this.scannerOpen = false;
                        }
                    }">
                        <div x-show="scannerOpen" style="display: none;" class="bg-black rounded-xl overflow-hidden relative mb-2">
                            <button type="button" @click="closeScanner" class="absolute top-2 right-2 z-50 bg-rose-600 text-white p-1.5 rounded-full flex shadow">
                                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">close</span>
                            </button>
                            <div id="reseller-reader-audit" class="w-full bg-black min-h-[200px]"></div>
                        </div>

                        <div class="flex gap-2" x-show="!scannerOpen">
                            <div class="relative flex-1 min-w-0">
                                <span class="material-symbols-outlined notranslate absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400" translate="no" style="font-size:18px">barcode</span>
                                <input type="text" wire:model="onu_sn" class="w-full pl-8 pr-3 py-2 font-mono text-xs sm:text-sm font-bold tracking-wider border border-slate-200 dark:border-slate-700 rounded-lg bg-slate-50 dark:bg-slate-900 text-slate-900 dark:text-slate-100 uppercase" placeholder="ZTEG... / HWTC...">
                            </div>
                            <button type="button" @click="startScanner" class="shrink-0 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg px-3 flex items-center justify-center shadow-xs cursor-pointer" title="Scan Barcode">
                                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">photo_camera</span>
                            </button>
                        </div>
                        @error('onu_sn') <span class="text-rose-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1 uppercase">Lokasi Koordinat (GPS)</label>
                    <div x-data="{
                        loading: false,
                        getLocation() {
                            this.loading = true;
                            if (navigator.geolocation) {
                                navigator.geolocation.getCurrentPosition(
                                    (position) => {
                                        @this.set('latitude', position.coords.latitude);
                                        @this.set('longitude', position.coords.longitude);
                                        this.loading = false;
                                    },
                                    () => { alert('Gagal mendapatkan lokasi GPS. Pastikan izin lokasi aktif.'); this.loading = false; },
                                    { enableHighAccuracy: true }
                                );
                            } else {
                                alert('Browser Anda tidak mendukung GPS.');
                                this.loading = false;
                            }
                        }
                    }" class="flex gap-2">
                        <input type="text" disabled :value="$wire.latitude ? ($wire.latitude + ', ' + $wire.longitude) : ''" class="flex-1 min-w-0 px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-xs bg-slate-100 dark:bg-slate-900 text-slate-600 dark:text-slate-300 font-mono truncate" placeholder="Belum ada koordinat">
                        <button type="button" @click="getLocation" class="shrink-0 whitespace-nowrap bg-indigo-50 hover:bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300 px-3 py-2 rounded-lg flex items-center justify-center gap-1 font-semibold text-xs transition-colors cursor-pointer">
                            <span x-show="!loading" class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">location_on</span>
                            <span x-show="loading" class="material-symbols-outlined notranslate animate-spin" translate="no" style="font-size:16px">sync</span>
                            <span>Ambil GPS</span>
                        </button>
                    </div>
                </div>

                <div class="pt-2 border-t border-slate-100 dark:border-slate-700">
                    <button type="button" wire:click="submit" wire:loading.attr="disabled"
                        class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold text-xs sm:text-sm flex items-center justify-center gap-1.5 shadow-sm transition-all cursor-pointer">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">save</span>
                        <span wire:loading.remove wire:target="submit">Simpan Pendataan Sensus</span>
                        <span wire:loading wire:target="submit">Menyimpan...</span>
                    </button>
                </div>
            </div>
        </div>

        {{-- RIWAYAT SENSUS TERBARU --}}
        <div class="lg:col-span-5 min-w-0">
            <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                <div class="px-3.5 py-2.5 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between bg-slate-50/70 dark:bg-slate-800/80">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:18px">history</span>
                        <h3 class="text-xs sm:text-sm font-bold text-slate-800 dark:text-slate-100">Riwayat Sensus Area Terbaru</h3>
                    </div>
                    <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-600 dark:bg-indigo-900/40 dark:text-indigo-300">{{ $recentCensus->count() }} data</span>
                </div>

                <div class="divide-y divide-slate-100 dark:divide-slate-700/60">
                    @forelse($recentCensus as $item)
                        <div class="p-3 hover:bg-slate-50 dark:hover:bg-slate-700/20 transition-colors">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="text-xs sm:text-sm font-semibold text-slate-900 dark:text-slate-100 truncate">
                                        {{ $item->customer?->name ?? $item->name ?? 'Perangkat ONU' }}
                                    </p>
                                    <p class="text-[11px] font-mono text-indigo-600 dark:text-indigo-400 mt-0.5 truncate">
                                        SN: {{ $item->serial_number ?: '-' }}
                                    </p>
                                </div>
                                <span class="shrink-0 text-[10px] font-medium text-slate-400 whitespace-nowrap">
                                    {{ $item->updated_at?->diffForHumans() }}
                                </span>
                            </div>
                            <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[10px] text-slate-500 dark:text-slate-400">
                                @if($item->olt)
                                    <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300">
                                        OLT: {{ $item->olt->name }} (PON {{ $item->pon_port ?? '-' }})
                                    </span>
                                @endif
                                @if($item->odp)
                                    <span class="px-1.5 py-0.5 rounded bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300">
                                        ODP: {{ $item->odp->name }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="p-6 text-center text-slate-400 text-xs">
                            <span class="material-symbols-outlined notranslate text-3xl block mb-1 opacity-50" translate="no">radar</span>
                            Belum ada data sensus area tercatat.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
