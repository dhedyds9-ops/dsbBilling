<div class="space-y-6 pb-10">

    {{-- Flash Messages --}}
    @if(session('success'))
    <div class="flex items-center gap-3 p-4 bg-emerald-50 dark:bg-emerald-900/30 border border-emerald-200 dark:border-emerald-700 rounded-xl text-emerald-800 dark:text-emerald-300 text-sm">
        <span class="material-symbols-outlined notranslate" style="font-size:20px">check_circle</span>
        {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="flex items-center gap-3 p-4 bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-700 rounded-xl text-red-800 dark:text-red-300 text-sm">
        <span class="material-symbols-outlined notranslate" style="font-size:20px">error</span>
        {{ session('error') }}
    </div>
    @endif

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-4">
        <div class="flex items-center gap-3">
            <a href="{{ route('isp.olts.index') }}" class="flex items-center text-slate-500 hover:text-slate-800 dark:text-slate-200 dark:hover:text-slate-100 transition-colors">
                <span class="material-symbols-outlined notranslate" translate="no">arrow_back</span>
            </a>
            <div class="w-10 h-10 rounded-full bg-indigo-100 dark:bg-indigo-900/50 flex items-center justify-center text-indigo-600 dark:text-indigo-400 font-bold text-base">
                {{ substr($olt->name ?? 'U', 0, 1) }}
            </div>
            <div>
                <h1 class="text-2xl font-black text-slate-800 dark:text-slate-100">{{ $olt->name }}</h1>
                <div class="flex items-center gap-3 mt-1 text-sm text-slate-500 dark:text-slate-400">
                    <span class="font-mono text-xs font-semibold text-indigo-600 dark:text-indigo-400">{{ $olt->code }}</span>
                    <span class="px-2.5 py-0.5 font-semibold rounded-md text-xs
                        {{ $olt->status === 'active' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-400' }}">
                        {{ $olt->status === 'active' ? 'Online' : 'Offline' }}
                    </span>
                    @if($olt->uptime_text)
                        <span class="font-mono text-xs bg-slate-100 dark:bg-slate-800 px-2 py-0.5 rounded text-slate-600 dark:text-slate-400">Uptime: {{ $olt->uptime_text }}</span>
                    @endif
                </div>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('isp.onus.index', ['oltFilter' => $olt->id]) }}"
                title="Daftar ONU"
                class="inline-flex items-center justify-center p-2 sm:px-4 sm:py-2 bg-purple-600 dark:bg-purple-500 text-white border border-transparent rounded-xl text-sm font-semibold shadow-sm hover:bg-purple-700 dark:hover:bg-purple-600 transition-all cursor-pointer">
                <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:18px">router</span>
                <span class="hidden sm:inline">Daftar ONU</span>
            </a>
            <button type="button" wire:click="syncOlt"
                title="Sinkronisasi"
                class="inline-flex items-center justify-center p-2 sm:px-4 sm:py-2 bg-indigo-600 dark:bg-indigo-500 text-white border border-transparent rounded-xl text-sm font-semibold shadow-sm hover:bg-indigo-700 dark:hover:bg-indigo-600 transition-all cursor-pointer"
                wire:loading.attr="disabled">
                <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:18px"
                    wire:loading.class="animate-spin" wire:target="syncOlt">sync</span>
                <span wire:loading.remove wire:target="syncOlt" class="hidden sm:inline">Sinkronisasi</span>
                <span wire:loading wire:target="syncOlt" class="hidden sm:inline">Menyinkronkan...</span>
            </button>
            <a href="{{ route('isp.olts.edit', $olt->id) }}"
                title="Edit OLT"
                class="inline-flex items-center justify-center p-2 sm:px-4 sm:py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 rounded-xl text-sm font-semibold shadow-sm hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-700 transition-all cursor-pointer">
                <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:18px">edit</span>
                <span class="hidden sm:inline">Edit</span>
            </a>
            <button type="button" wire:click="delete" wire:confirm="Yakin hapus data ini?"
                title="Hapus OLT"
                class="inline-flex items-center justify-center p-2 sm:px-4 sm:py-2 bg-red-50 dark:bg-red-900/30 text-red-600 dark:text-red-400 rounded-xl text-sm font-semibold hover:bg-red-100 dark:bg-red-900/50 dark:hover:bg-red-800/50 transition-all cursor-pointer">
                <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:18px">delete</span>
                <span class="hidden sm:inline">Hapus</span>
            </button>
        </div>
    </div>

    {{-- Error Banner jika ada kendala sinkronisasi terakhir --}}
    @if(!empty($olt->last_error))
    @php
        $isOltOnlineWithWarning = in_array($olt->status, ['active', 'online'], true);
        $bannerBoxClass = $isOltOnlineWithWarning
            ? 'bg-amber-50 dark:bg-amber-900/30 border-amber-200 dark:border-amber-800 text-amber-900 dark:text-amber-200'
            : 'bg-red-50 dark:bg-red-900/30 border-red-200 dark:border-red-800 text-red-900 dark:text-red-200';
        $bannerAccentClass = $isOltOnlineWithWarning
            ? 'text-amber-600 dark:text-amber-400'
            : 'text-red-600 dark:text-red-400';
        $bannerTitleClass = $isOltOnlineWithWarning
            ? 'text-amber-800 dark:text-amber-300'
            : 'text-red-800 dark:text-red-300';
        $bannerCodeClass = $isOltOnlineWithWarning
            ? 'border-amber-200 dark:border-amber-900 text-amber-800 dark:text-amber-300'
            : 'border-red-200 dark:border-red-900 text-red-700 dark:text-red-300';
        $bannerTextClass = $isOltOnlineWithWarning
            ? 'text-amber-700 dark:text-amber-400'
            : 'text-red-700 dark:text-red-400';
    @endphp
    <div class="p-4 border rounded-xl shadow-sm {{ $bannerBoxClass }}">
        <div class="flex items-start gap-3">
            <span class="material-symbols-outlined mt-0.5 {{ $bannerAccentClass }}" style="font-size:24px">{{ $isOltOnlineWithWarning ? 'error' : 'warning' }}</span>
            <div class="space-y-1.5 flex-1">
                <div class="flex items-center justify-between flex-wrap gap-2">
                    <h4 class="font-bold text-sm {{ $bannerTitleClass }}">
                        {{ $isOltOnlineWithWarning ? 'OLT Online, Namun Kendala Akses SNMP / Sinkronisasi Terdeteksi' : 'OLT Offline / Tidak Merespon Saat Sinkronisasi' }}
                    </h4>
                    @if($olt->last_polled_at)
                        <span class="text-xs {{ $bannerAccentClass }}">{{ $olt->last_polled_at->diffForHumans() }} ({{ $olt->last_polled_at->format('d M Y H:i:s') }})</span>
                    @endif
                </div>
                <div class="text-xs font-mono bg-white/80 dark:bg-slate-900/80 p-3 rounded-lg border leading-relaxed {{ $bannerCodeClass }}">
                    {{ $olt->last_error }}
                </div>
                <p class="text-xs {{ $bannerTextClass }}">
                    @if(str_contains((string) $olt->last_error, '1213') || str_contains((string) $olt->last_error, 'Deadlock') || str_contains((string) $olt->last_error, '40001'))
                        <strong>Saran Perbaikan:</strong> Terjadi bentrok transaksi database sementara (MySQL Deadlock) saat update status ONU bersamaan dengan proses sinkronisasi lain. Klik tombol <strong>Sinkronkan</strong> ulang untuk memulihkan status OLT.
                    @elseif($isOltOnlineWithWarning)
                        <strong>Saran Perbaikan:</strong> Perangkat OLT dalam kondisi <strong>ONLINE</strong>, namun akses SNMP gagal. Periksa hak akses SNMP (View OID Enterprise) di OLT Anda (misal jalankan: <code>snmp-server community {{ $olt->snmp_community_read ?: 'public' }} ro</code>), atau pastikan pemilihan Vendor OLT (CDATA, HSGQ, ZTE, VSOL) di menu Edit sudah sesuai dengan merek perangkat sebenarnya.
                    @else
                        <strong>Saran Perbaikan:</strong> Perangkat OLT tidak merespon SNMP maupun koneksi manajemen. Periksa catu daya, router/uplink jaringan, firewall/ACL port SNMP (UDP 161), atau jalur optik ke OLT.
                    @endif
                </p>
            </div>
        </div>
    </div>
    @endif

    {{-- Info + PON Ports Grid --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        {{-- Informasi OLT --}}
        <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
            <div class="p-4">
                <h3 class="text-lg font-semibold text-slate-900 dark:text-slate-100 mb-4">Informasi OLT</h3>
                <div class="space-y-4">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Kode</label>
                            <p class="text-slate-900 dark:text-slate-100 font-mono text-sm">{{ $olt->code }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Nama</label>
                            <p class="text-slate-900 dark:text-slate-100 text-sm">{{ $olt->name }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">POP</label>
                            <p class="text-slate-900 dark:text-slate-100 text-sm">{{ $olt->pop?->name ?? '-' }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Vendor</label>
                            <p class="text-slate-900 dark:text-slate-100 text-sm">{{ $olt->vendor?->name ?? '-' }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Model</label>
                            <p class="text-slate-900 dark:text-slate-100 text-sm">{{ $olt->model ?? '-' }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Serial Number</label>
                            <p class="text-slate-900 dark:text-slate-100 text-sm font-mono">{{ $olt->serial_number ?? '-' }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Firmware</label>
                            <p class="text-slate-900 dark:text-slate-100 text-sm">{{ $olt->firmware_version ?? '-' }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">IP Address</label>
                            <p class="text-slate-900 dark:text-slate-100 text-sm font-mono"><x-ui.ip-link :ip="$olt->ip_address" :url="$olt->resolved_web_url" /></p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Tipe Teknologi</label>
                            <div class="flex items-center gap-2">
                                <span class="px-2.5 py-1 rounded-lg text-xs font-bold {{ ($olt->pon_type === 'gpon' || str_contains(strtolower($olt->model ?? ''), 'gpon')) ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' }}">
                                    {{ strtoupper($olt->pon_type ?: 'GPON') }} OLT
                                </span>
                                <div class="inline-flex rounded-lg shadow-sm border border-slate-200 dark:border-slate-700 p-0.5 bg-slate-50 dark:bg-slate-900">
                                    <button type="button" wire:click="setPonType('gpon')" wire:loading.attr="disabled"
                                        title="Paksa gunakan MIB GPON & Sinkronkan"
                                        class="px-2 py-0.5 rounded text-xs font-semibold transition cursor-pointer {{ ($olt->pon_type === 'gpon' || str_contains(strtolower($olt->model ?? ''), 'gpon')) ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:text-indigo-600' }}">
                                        GPON
                                    </button>
                                    <button type="button" wire:click="setPonType('epon')" wire:loading.attr="disabled"
                                        title="Paksa gunakan MIB EPON & Sinkronkan"
                                        class="px-2 py-0.5 rounded text-xs font-semibold transition cursor-pointer {{ ($olt->pon_type === 'epon' && !str_contains(strtolower($olt->model ?? ''), 'gpon')) ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:text-emerald-600' }}">
                                        EPON
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Jumlah Port PON</label>
                            <p class="text-slate-900 dark:text-slate-100 text-sm font-semibold">{{ $olt->pon_port_count ?: ($olt->port_count ?: ($olt->ponPorts()->count() ?: '-')) }} Port</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Uptime</label>
                            <p class="text-slate-900 dark:text-slate-100 text-sm">{{ $olt->uptime_text ?? '-' }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Latitude</label>
                            <p class="text-slate-900 dark:text-slate-100 text-sm font-mono">{{ $olt->latitude ?? '-' }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Longitude</label>
                            <p class="text-slate-900 dark:text-slate-100 text-sm font-mono">{{ $olt->longitude ?? '-' }}</p>
                        </div>
                    </div>
                    @if($olt->latitude && $olt->longitude)
                    <div class="pt-2">
                        <a href="https://www.google.com/maps?q={{ $olt->latitude }},{{ $olt->longitude }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-indigo-50 dark:bg-indigo-950/60 hover:bg-indigo-100 dark:hover:bg-indigo-900/60 text-indigo-600 dark:text-indigo-400 text-xs font-semibold rounded-lg border border-indigo-200 dark:border-indigo-800 transition-colors shadow-2xs">
                            <svg class="w-4 h-4 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            <span>Buka di Google Maps</span>
                            <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                            </svg>
                        </a>
                    </div>
                    @endif
                    <div>
                        <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 mb-1">Deskripsi</label>
                        <p class="text-slate-900 dark:text-slate-100 text-sm">{{ $olt->description ?? '-' }}</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- Distribusi PON Port --}}
        <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
            <div class="p-4">
                <h3 class="text-lg font-semibold text-slate-900 dark:text-slate-100 mb-4">Distribusi Port PON</h3>
                <div class="space-y-4">
                    <div class="grid grid-cols-3 gap-3 pb-4 border-b border-slate-200 dark:border-slate-700">
                        <div class="p-4 bg-slate-50 dark:bg-slate-700/50 rounded-lg border border-slate-100 dark:border-slate-700">
                            <p class="text-xs text-slate-500 dark:text-slate-400 mb-1">Total PON Port</p>
                            <p class="text-2xl font-bold text-slate-900 dark:text-slate-100">{{ $olt->ponPorts->count() }}</p>
                        </div>
                        <div class="p-4 bg-emerald-50 dark:bg-emerald-900/20 rounded-lg border border-emerald-100 dark:border-emerald-800">
                            <p class="text-xs text-emerald-600 dark:text-emerald-400 mb-1">ONU Online</p>
                            <p class="text-2xl font-bold text-emerald-700 dark:text-emerald-300">{{ $olt->onus->where('status', 'active')->count() }}</p>
                        </div>
                        <div class="p-4 bg-slate-50 dark:bg-slate-700/50 rounded-lg border border-slate-100 dark:border-slate-700">
                            <p class="text-xs text-slate-500 dark:text-slate-400 mb-1">ONU Offline</p>
                            <p class="text-2xl font-bold text-slate-600 dark:text-slate-400">{{ $olt->onus->where('status', 'inactive')->count() }}</p>
                        </div>
                    </div>

                    <div class="max-h-72 overflow-y-auto space-y-2 pr-1">
                        @forelse($olt->ponPorts as $port)
                        @php
                            $portOnline  = $port->onus->where('status', 'active')->count();
                            $portOffline = $port->onus->where('status', 'inactive')->count();
                            $portTotal   = $port->onus->count();
                        @endphp
                        <a href="{{ route('isp.onus.index', ['ponFilter' => $port->id, 'oltFilter' => $olt->id]) }}"
                            class="group flex items-center justify-between p-3 bg-slate-50 dark:bg-slate-700/30 border border-slate-200 dark:border-slate-700 rounded-lg hover:border-indigo-400 dark:hover:border-indigo-500 hover:shadow-sm transition-all cursor-pointer">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-md bg-indigo-50 dark:bg-indigo-900/30 group-hover:bg-indigo-600 group-hover:text-white dark:group-hover:bg-indigo-500 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-bold text-sm transition-colors">
                                    {{ $port->port_number ?? $loop->iteration }}
                                </div>
                                <div>
                                    <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">{{ $port->name ?? 'PON ' . $port->port_number }}</p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $port->type ? strtoupper($port->type) . ' Port' : 'Gpon Port' }}</p>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                @if($portOnline > 0)
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-bold bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 inline-block"></span>{{ $portOnline }}
                                </span>
                                @endif
                                @if($portOffline > 0)
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-bold bg-slate-200 dark:bg-slate-600 text-slate-600 dark:text-slate-300">
                                    {{ $portOffline }} off
                                </span>
                                @endif
                                <span class="px-2.5 py-1 bg-indigo-100 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 rounded-md text-xs font-bold">
                                    {{ $portTotal }} ONU
                                </span>
                                <span class="material-symbols-outlined notranslate text-slate-400 dark:text-slate-500 dark:text-slate-400 group-hover:text-indigo-500 transition-colors" style="font-size:18px">chevron_right</span>
                            </div>
                        </a>
                        @empty
                        <div class="text-center py-8 text-sm text-slate-500 dark:text-slate-400">
                            <span class="material-symbols-outlined notranslate block mb-2 opacity-40" style="font-size:36px">lan</span>
                            Belum ada port PON yang terdaftar.<br>
                            Klik Sinkronisasi untuk mengambil data dari OLT.
                        </div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

    </div>

</div>


