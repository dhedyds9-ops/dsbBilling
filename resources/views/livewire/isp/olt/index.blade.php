@section('page_title')
    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:24px">dns</span>
    <span class="text-lg">Data OLT</span>
@endsection

<div class="space-y-5 pb-10"
     x-data="{
         quickModalOpen: false,
         activeItem: {},
         openQuickModal(item) {
             this.activeItem = item;
             this.quickModalOpen = true;
         },
         closeQuickModal() {
             this.quickModalOpen = false;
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
    @if(session('info'))
        <div class="flex items-center gap-3 px-4 py-3 bg-blue-50 dark:bg-blue-900/30 border border-blue-200 dark:border-blue-700 rounded-xl text-blue-700 dark:text-blue-400 text-sm font-medium">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">info</span>
            {{ session('info') }}
        </div>
    @endif

    {{-- STATISTIK KARTU OLT & ONU --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white dark:bg-slate-800 p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Total OLT</p>
                <div class="flex items-baseline gap-2 mt-1">
                    <span class="text-2xl font-black text-slate-800 dark:text-slate-100">{{ $stats['total_olt'] ?? 0 }}</span>
                    <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400">{{ $stats['active_olt'] ?? 0 }} Aktif</span>
                </div>
            </div>
            <div class="w-11 h-11 rounded-xl bg-indigo-50 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:24px">dns</span>
            </div>
        </div>

        <a href="{{ route('isp.onus.index') }}" class="group bg-white dark:bg-slate-800 p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm hover:border-purple-300 dark:hover:border-purple-600 hover:shadow-md transition-all flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider group-hover:text-purple-600 dark:group-hover:text-purple-400 transition-colors">Total ONU</p>
                <div class="flex items-baseline gap-2 mt-1">
                    <span class="text-2xl font-black text-slate-800 dark:text-slate-100">{{ $stats['total_onu'] ?? 0 }}</span>
                    <span class="text-xs font-medium text-slate-500 dark:text-slate-400">Terdaftar</span>
                </div>
            </div>
            <div class="w-11 h-11 rounded-xl bg-purple-50 dark:bg-purple-900/40 text-purple-600 dark:text-purple-400 group-hover:scale-105 transition-transform flex items-center justify-center">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:24px">router</span>
            </div>
        </a>

        <a href="{{ route('isp.onus.index', ['statusFilter' => 'online']) }}" class="group bg-white dark:bg-slate-800 p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm hover:border-emerald-300 dark:hover:border-emerald-600 hover:shadow-md transition-all flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider group-hover:text-emerald-600 dark:group-hover:text-emerald-400 transition-colors">ONU Online</p>
                <div class="flex items-baseline gap-2 mt-1">
                    <span class="text-2xl font-black text-emerald-600 dark:text-emerald-400">{{ $stats['online_onu'] ?? 0 }}</span>
                    @if(($stats['total_onu'] ?? 0) > 0)
                        <span class="text-xs font-bold text-emerald-600 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-900/40 px-1.5 py-0.5 rounded">{{ $stats['online_percentage'] ?? 0 }}%</span>
                    @endif
                </div>
            </div>
            <div class="w-11 h-11 rounded-xl bg-emerald-50 dark:bg-emerald-900/40 text-emerald-600 dark:text-emerald-400 group-hover:scale-105 transition-transform flex items-center justify-center">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:24px">wifi</span>
            </div>
        </a>

        <a href="{{ route('isp.onus.index', ['statusFilter' => 'offline']) }}" class="group bg-white dark:bg-slate-800 p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm hover:border-red-300 dark:hover:border-red-600 hover:shadow-md transition-all flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider group-hover:text-red-600 dark:group-hover:text-red-400 transition-colors">ONU Offline</p>
                <div class="flex items-baseline gap-2 mt-1">
                    <span class="text-2xl font-black text-red-600 dark:text-red-400">{{ $stats['offline_onu'] ?? 0 }}</span>
                    <span class="text-xs font-medium text-red-500 dark:text-red-400">Terputus</span>
                </div>
            </div>
            <div class="w-11 h-11 rounded-xl bg-red-50 dark:bg-red-900/40 text-red-600 dark:text-red-400 group-hover:scale-105 transition-transform flex items-center justify-center">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:24px">wifi_off</span>
            </div>
        </a>
    </div>

    {{-- PANDUAN KONEKSI OLT --}}
    <div x-data="{ showGuide: false, guideTab: 'multi' }" class="bg-indigo-50 dark:bg-indigo-900/30 border border-indigo-200 dark:border-indigo-800 rounded-xl overflow-hidden">
        <button type="button" @click="showGuide = !showGuide" class="w-full flex items-center justify-between p-4 text-left focus:outline-none hover:bg-indigo-100/50 dark:hover:bg-indigo-900/50 transition-colors cursor-pointer">
            <div class="flex items-center gap-3">
                <span class="material-symbols-outlined notranslate text-indigo-600 dark:text-indigo-400" translate="no" style="font-size:24px">help</span>
                <div>
                    <span class="font-semibold text-indigo-900 dark:text-indigo-100">Panduan Konfigurasi OLT & Solusi Banyak OLT (1 IP Publik)</span>
                    <p class="text-xs text-indigo-600 dark:text-indigo-400 mt-0.5">Petunjuk Port Forwarding, Masquerade, serta trik menghubungkan banyak OLT dengan satu IP Publik.</p>
                </div>
            </div>
            <span class="material-symbols-outlined notranslate text-indigo-500 transform transition-transform" translate="no" :class="showGuide ? 'rotate-180' : ''">expand_more</span>
        </button>
        <div x-show="showGuide" x-collapse>
            <div class="p-4 pt-0 text-sm text-indigo-800 dark:text-indigo-300 space-y-4">
                @php
                    $serverIp = \App\Services\Provisioning\RouterProvisioningScriptGenerator::resolvePublicIp(request()->getHost());
                @endphp

                <div class="flex flex-wrap gap-2 border-b border-indigo-200 dark:border-indigo-800 pb-3">
                    <button type="button" @click="guideTab = 'multi'"
                            :class="guideTab === 'multi' ? 'bg-indigo-600 text-white font-semibold shadow-sm' : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-indigo-100 dark:hover:bg-slate-700'"
                            class="px-3.5 py-1.5 rounded-lg text-xs transition-all flex items-center gap-1.5 border border-indigo-200 dark:border-slate-700 cursor-pointer">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">hub</span>
                        <span>Banyak OLT (1 IP Publik)</span>
                        <span class="px-1.5 py-0.2 bg-amber-400 text-slate-900 rounded text-[10px] font-bold">Populer</span>
                    </button>
                    <button type="button" @click="guideTab = 'single'"
                            :class="guideTab === 'single' ? 'bg-indigo-600 text-white font-semibold shadow-sm' : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-indigo-100 dark:hover:bg-slate-700'"
                            class="px-3.5 py-1.5 rounded-lg text-xs transition-all flex items-center gap-1.5 border border-indigo-200 dark:border-slate-700 cursor-pointer">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">router</span>
                        <span>1 OLT (1 IP Publik Standar)</span>
                    </button>
                    <button type="button" @click="guideTab = 'vpn'"
                            :class="guideTab === 'vpn' ? 'bg-indigo-600 text-white font-semibold shadow-sm' : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-indigo-100 dark:hover:bg-slate-700'"
                            class="px-3.5 py-1.5 rounded-lg text-xs transition-all flex items-center gap-1.5 border border-indigo-200 dark:border-slate-700 cursor-pointer">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">vpn_lock</span>
                        <span>Mode VPN Tunnel</span>
                    </button>
                </div>

                <div x-show="guideTab === 'multi'" class="space-y-3">
                    <div class="bg-white dark:bg-slate-800 p-4 rounded-xl border border-indigo-100 dark:border-indigo-800/50 space-y-3">
                        <div class="flex items-start gap-2">
                            <span class="material-symbols-outlined notranslate text-amber-500 mt-0.5" translate="no" style="font-size:20px">lightbulb</span>
                            <div>
                                <h4 class="font-bold text-slate-800 dark:text-slate-200">Bagaimana Cara Menghubungkan Banyak OLT Jika IP Publik MikroTik Cuma 1?</h4>
                                <p class="text-xs text-slate-600 dark:text-slate-400 mt-1 leading-relaxed">
                                    Karena port standar SNMP (<code>161</code>) dan Telnet (<code>23</code>) tidak bisa dibagi dua ke IP yang berbeda, solusinya adalah menggunakan <strong>Port Mapping (Port Translation)</strong> di MikroTik.
                                    Setiap OLT lokal dipetakan ke <strong>nomor port eksternal yang unik</strong>, sementara port internal ke OLT tetap 161 dan 23.
                                </p>
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-xs text-left border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
                                <thead class="bg-slate-100 dark:bg-slate-900 text-slate-700 dark:text-slate-300 font-semibold">
                                    <tr>
                                        <th class="p-2 border-b border-slate-200 dark:border-slate-700">Perangkat OLT</th>
                                        <th class="p-2 border-b border-slate-200 dark:border-slate-700">IP Lokal OLT</th>
                                        <th class="p-2 border-b border-slate-200 dark:border-slate-700">Input IP di dsBilling</th>
                                        <th class="p-2 border-b border-slate-200 dark:border-slate-700">SNMP Port (UDP)</th>
                                        <th class="p-2 border-b border-slate-200 dark:border-slate-700">CLI Port (TCP)</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200 dark:divide-slate-700 font-mono text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <td class="p-2 font-sans font-bold text-indigo-600 dark:text-indigo-400">OLT #1</td>
                                        <td class="p-2">192.168.200.10</td>
                                        <td class="p-2 text-slate-800 dark:text-slate-200">IP Publik MikroTik</td>
                                        <td class="p-2 text-emerald-600 font-bold">1611</td>
                                        <td class="p-2 text-emerald-600 font-bold">2301</td>
                                    </tr>
                                    <tr>
                                        <td class="p-2 font-sans font-bold text-indigo-600 dark:text-indigo-400">OLT #2</td>
                                        <td class="p-2">192.168.200.11</td>
                                        <td class="p-2 text-slate-800 dark:text-slate-200">IP Publik MikroTik</td>
                                        <td class="p-2 text-emerald-600 font-bold">1612</td>
                                        <td class="p-2 text-emerald-600 font-bold">2302</td>
                                    </tr>
                                    <tr>
                                        <td class="p-2 font-sans font-bold text-indigo-600 dark:text-indigo-400">OLT #3</td>
                                        <td class="p-2">192.168.200.12</td>
                                        <td class="p-2 text-slate-800 dark:text-slate-200">IP Publik MikroTik</td>
                                        <td class="p-2 text-emerald-600 font-bold">1613</td>
                                        <td class="p-2 text-emerald-600 font-bold">2303</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div x-data="{ copied: false }" class="bg-slate-900 rounded-md p-3 text-xs text-green-400 font-mono overflow-x-auto relative group">
                            <button type="button" @click="window.copyToClipboard($refs.scriptMulti.innerText.trim(), 'Skrip Multi-OLT Port Forwarding berhasil disalin!'); copied = true; setTimeout(() => copied = false, 2500)"
                                :class="copied ? 'bg-emerald-600 text-white border-emerald-500' : 'bg-slate-700 hover:bg-slate-600 text-slate-300 hover:text-white border-slate-600'"
                                class="absolute top-2 right-2 px-2.5 py-1 rounded-md transition-all flex items-center gap-1 border shadow-md cursor-pointer">
                                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px" x-text="copied ? 'check' : 'content_copy'"></span>
                                <span x-text="copied ? 'Tersalin!' : 'Salin Skrip Multi-OLT'"></span>
                            </button>
<pre x-ref="scriptMulti" class="pt-2"># =================================================================
# dsBilling Multi-OLT Setup Script (1 IP Publik untuk Banyak OLT)
# Sesuaikan IP OLT (192.168.200.10, .11, dst) dan Subnet OLT Anda
# =================================================================
/
:do { /ip firewall nat remove [find comment~"managed-by=dsbilling: Multi-OLT"] } on-error={ :nothing }
:do { /ip firewall filter remove [find comment~"managed-by=dsbilling: Multi-OLT"] } on-error={ :nothing }

# 1. Forwarding Port OLT #1 (IP Lokal: 192.168.200.10)
:do { /ip firewall nat add chain=dstnat src-address={{ $serverIp }} protocol=udp dst-port=1611 dst-address-type=local action=dst-nat to-addresses=192.168.200.10 to-ports=161 place-before=0 comment="managed-by=dsbilling: Multi-OLT 1 SNMP" } on-error={ /ip firewall nat add chain=dstnat src-address={{ $serverIp }} protocol=udp dst-port=1611 dst-address-type=local action=dst-nat to-addresses=192.168.200.10 to-ports=161 comment="managed-by=dsbilling: Multi-OLT 1 SNMP" }
:do { /ip firewall nat add chain=dstnat src-address={{ $serverIp }} protocol=tcp dst-port=2301 dst-address-type=local action=dst-nat to-addresses=192.168.200.10 to-ports=23 place-before=0 comment="managed-by=dsbilling: Multi-OLT 1 Telnet" } on-error={ /ip firewall nat add chain=dstnat src-address={{ $serverIp }} protocol=tcp dst-port=2301 dst-address-type=local action=dst-nat to-addresses=192.168.200.10 to-ports=23 comment="managed-by=dsbilling: Multi-OLT 1 Telnet" }

# 2. Forwarding Port OLT #2 (IP Lokal: 192.168.200.11)
:do { /ip firewall nat add chain=dstnat src-address={{ $serverIp }} protocol=udp dst-port=1612 dst-address-type=local action=dst-nat to-addresses=192.168.200.11 to-ports=161 place-before=0 comment="managed-by=dsbilling: Multi-OLT 2 SNMP" } on-error={ /ip firewall nat add chain=dstnat src-address={{ $serverIp }} protocol=udp dst-port=1612 dst-address-type=local action=dst-nat to-addresses=192.168.200.11 to-ports=161 comment="managed-by=dsbilling: Multi-OLT 2 SNMP" }
:do { /ip firewall nat add chain=dstnat src-address={{ $serverIp }} protocol=tcp dst-port=2302 dst-address-type=local action=dst-nat to-addresses=192.168.200.11 to-ports=23 place-before=0 comment="managed-by=dsbilling: Multi-OLT 2 Telnet" } on-error={ /ip firewall nat add chain=dstnat src-address={{ $serverIp }} protocol=tcp dst-port=2302 dst-address-type=local action=dst-nat to-addresses=192.168.200.11 to-ports=23 comment="managed-by=dsbilling: Multi-OLT 2 Telnet" }

# 3. Forwarding Port OLT #3 (IP Lokal: 192.168.200.12)
:do { /ip firewall nat add chain=dstnat src-address={{ $serverIp }} protocol=udp dst-port=1613 dst-address-type=local action=dst-nat to-addresses=192.168.200.12 to-ports=161 place-before=0 comment="managed-by=dsbilling: Multi-OLT 3 SNMP" } on-error={ /ip firewall nat add chain=dstnat src-address={{ $serverIp }} protocol=udp dst-port=1613 dst-address-type=local action=dst-nat to-addresses=192.168.200.12 to-ports=161 comment="managed-by=dsbilling: Multi-OLT 3 SNMP" }
:do { /ip firewall nat add chain=dstnat src-address={{ $serverIp }} protocol=tcp dst-port=2303 dst-address-type=local action=dst-nat to-addresses=192.168.200.12 to-ports=23 place-before=0 comment="managed-by=dsbilling: Multi-OLT 3 Telnet" } on-error={ /ip firewall nat add chain=dstnat src-address={{ $serverIp }} protocol=tcp dst-port=2303 dst-address-type=local action=dst-nat to-addresses=192.168.200.12 to-ports=23 comment="managed-by=dsbilling: Multi-OLT 3 Telnet" }

# 4. Masquerade Subnet OLT
/ip firewall nat add chain=srcnat dst-address=192.168.200.0/24 action=masquerade comment="managed-by=dsbilling: Multi-OLT Masquerade"

# 5. Filter Keamanan (Hanya Server Billing {{ $serverIp }}; src-address=! mencegah rule Drop memblokir billing)
:do { /ip firewall filter add chain=forward src-address={{ $serverIp }} dst-address=192.168.200.0/24 action=accept place-before=0 comment="managed-by=dsbilling: Multi-OLT Allow Billing" } on-error={ /ip firewall filter add chain=forward src-address={{ $serverIp }} dst-address=192.168.200.0/24 action=accept comment="managed-by=dsbilling: Multi-OLT Allow Billing" }
:do { /ip firewall filter add chain=forward src-address=!{{ $serverIp }} dst-address=192.168.200.0/24 protocol=tcp dst-port=23 action=drop comment="managed-by=dsbilling: Multi-OLT Drop Public Telnet" } on-error={}
:do { /ip firewall filter add chain=forward src-address=!{{ $serverIp }} dst-address=192.168.200.0/24 protocol=udp dst-port=161 action=drop comment="managed-by=dsbilling: Multi-OLT Drop Public SNMP" } on-error={}
/
</pre>
                        </div>
                    </div>
                </div>

                <div x-show="guideTab === 'single'" class="space-y-3">
                    <div class="bg-white dark:bg-slate-800 p-4 rounded-xl border border-indigo-100 dark:border-indigo-800/50 space-y-3">
                        <h4 class="font-bold text-slate-800 dark:text-slate-200">1 OLT Menggunakan Port Standar (161 UDP & 23 TCP)</h4>
                        <ul class="list-disc pl-4 space-y-1 text-xs text-slate-600 dark:text-slate-400">
                            <li>Mikrotik di lokasi OLT memiliki <strong>IP Publik Statis</strong>.</li>
                            <li>Port standar <strong>161 (SNMP)</strong> dan <strong>23 (Telnet)</strong> diarahkan ke 1 IP lokal OLT (misal 192.168.200.10).</li>
                            <li>Di form tambah OLT dsBilling, masukkan <strong>IP Publik Mikrotik</strong>, SNMP Port <strong>161</strong>, dan CLI Port <strong>23</strong>.</li>
                        </ul>
                        <div x-data="{ copied: false }" class="mt-3 bg-slate-900 rounded-md p-3 text-xs text-green-400 font-mono overflow-x-auto relative group">
                            <button type="button" @click="window.copyToClipboard($refs.script1.innerText.trim(), 'Skrip OLT Port Forwarding berhasil disalin!'); copied = true; setTimeout(() => copied = false, 2500)"
                                :class="copied ? 'bg-emerald-600 text-white border-emerald-500' : 'bg-slate-700 hover:bg-slate-600 text-slate-300 hover:text-white border-slate-600'"
                                class="absolute top-2 right-2 px-2.5 py-1 rounded-md transition-all flex items-center gap-1 border shadow-md cursor-pointer">
                                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px" x-text="copied ? 'check' : 'content_copy'"></span>
                                <span x-text="copied ? 'Tersalin!' : 'Salin Skrip'"></span>
                            </button>
<pre x-ref="script1" class="pt-2"># =================================================================
# Port Forwarding OLT Tunggal ke dsBilling (Mode IP Publik Standar)
# =================================================================
/
:do { /ip firewall nat remove [find comment~"managed-by=dsbilling: OLT"] } on-error={ :nothing }
:do { /ip firewall filter remove [find comment~"managed-by=dsbilling: OLT"] } on-error={ :nothing }

:do { /ip firewall nat add chain=dstnat src-address={{ $serverIp }} protocol=udp dst-port=161 dst-address-type=local action=dst-nat to-addresses=192.168.200.10 to-ports=161 place-before=0 comment="managed-by=dsbilling: OLT SNMP" } on-error={ /ip firewall nat add chain=dstnat src-address={{ $serverIp }} protocol=udp dst-port=161 dst-address-type=local action=dst-nat to-addresses=192.168.200.10 to-ports=161 comment="managed-by=dsbilling: OLT SNMP" }
:do { /ip firewall nat add chain=dstnat src-address={{ $serverIp }} protocol=tcp dst-port=23 dst-address-type=local action=dst-nat to-addresses=192.168.200.10 to-ports=23 place-before=0 comment="managed-by=dsbilling: OLT Telnet" } on-error={ /ip firewall nat add chain=dstnat src-address={{ $serverIp }} protocol=tcp dst-port=23 dst-address-type=local action=dst-nat to-addresses=192.168.200.10 to-ports=23 comment="managed-by=dsbilling: OLT Telnet" }
/ip firewall nat add chain=srcnat dst-address=192.168.200.10 action=masquerade comment="managed-by=dsbilling: OLT Masquerade"

:do { /ip firewall filter add chain=forward src-address={{ $serverIp }} dst-address=192.168.200.10 action=accept place-before=0 comment="managed-by=dsbilling: OLT Allow Billing" } on-error={ /ip firewall filter add chain=forward src-address={{ $serverIp }} dst-address=192.168.200.10 action=accept comment="managed-by=dsbilling: OLT Allow Billing" }
:do { /ip firewall filter add chain=forward src-address=!{{ $serverIp }} dst-address=192.168.200.10 protocol=tcp dst-port=23 action=drop comment="managed-by=dsbilling: OLT Drop Public Telnet" } on-error={}
:do { /ip firewall filter add chain=forward src-address=!{{ $serverIp }} dst-address=192.168.200.10 protocol=udp dst-port=161 action=drop comment="managed-by=dsbilling: OLT Drop Public SNMP" } on-error={}
/
</pre>
                        </div>
                    </div>
                </div>

                <div x-show="guideTab === 'vpn'" class="space-y-3">
                    <div class="bg-white dark:bg-slate-800 p-4 rounded-xl border border-indigo-100 dark:border-indigo-800/50 space-y-3">
                        <h4 class="font-bold text-slate-800 dark:text-slate-200">Mode VPN Tunnel (Tanpa Membuka IP Publik)</h4>
                        <ul class="list-disc pl-4 space-y-1 text-xs text-slate-600 dark:text-slate-400">
                            <li>Hubungkan Mikrotik ke <strong>VPN dsBilling</strong> (tanpa perlu IP Publik statis).</li>
                            <li>Buat <strong>NAT Masquerade</strong> ke arah IP lokal OLT agar OLT dapat membalas traffic dari VPN.</li>
                            <li>Di aplikasi dsBilling, masukkan langsung <strong>IP Asli Lokal OLT</strong> (misal 192.168.200.10).</li>
                        </ul>
                        <div x-data="{ copied: false }" class="mt-3 bg-slate-900 rounded-md p-3 text-xs text-green-400 font-mono overflow-x-auto relative group">
                            <button type="button" @click="window.copyToClipboard($refs.script2.innerText.trim(), 'Skrip OLT VPN Masquerade berhasil disalin!'); copied = true; setTimeout(() => copied = false, 2500)"
                                :class="copied ? 'bg-emerald-600 text-white border-emerald-500' : 'bg-slate-700 hover:bg-slate-600 text-slate-300 hover:text-white border-slate-600'"
                                class="absolute top-2 right-2 px-2.5 py-1 rounded-md transition-all flex items-center gap-1 border shadow-md cursor-pointer">
                                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px" x-text="copied ? 'check' : 'content_copy'"></span>
                                <span x-text="copied ? 'Tersalin!' : 'Salin Skrip'"></span>
                            </button>
<pre x-ref="script2" class="pt-2"># =================================================================
# Masquerade OLT ke dsBilling (Mode VPN Tunnel)
# =================================================================
/
:do { /ip firewall nat remove [find comment~"managed-by=dsbilling: OLT Masquerade"] } on-error={ :nothing }
/ip firewall nat add chain=srcnat dst-address=192.168.200.10 action=masquerade comment="managed-by=dsbilling: OLT Masquerade"
/ping 192.168.200.10 count=3
/
</pre>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- TOOLBAR & FILTER --}}
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 bg-white dark:bg-slate-800 p-3 sm:p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm">
        <div class="flex flex-wrap items-center gap-2 w-full lg:w-auto shrink-0">
            <a href="{{ route('isp.olts.create') }}" class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg shadow-sm shadow-indigo-200 dark:shadow-none transition-all whitespace-nowrap">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">add</span>
                <span>Tambah OLT</span>
            </a>
            <button type="button" wire:click="syncAll" wire:loading.attr="disabled" class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 bg-slate-50 hover:bg-slate-100 dark:bg-slate-700/50 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-700 dark:text-slate-300 text-sm font-medium rounded-lg shadow-sm transition-all cursor-pointer whitespace-nowrap" title="Sinkronkan status semua OLT">
                <span class="material-symbols-outlined notranslate text-indigo-500" wire:loading.class="animate-spin" wire:target="syncAll" translate="no" style="font-size:18px">sync</span>
                <span wire:loading.remove wire:target="syncAll">Sinkronkan Semua</span>
                <span wire:loading wire:target="syncAll">Sinkronisasi...</span>
            </button>
            <button type="button" wire:click="export" class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 bg-slate-50 hover:bg-slate-100 dark:bg-slate-700/50 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-700 dark:text-slate-300 text-sm font-medium rounded-lg shadow-sm transition-all cursor-pointer whitespace-nowrap">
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
                       placeholder="Cari kode, nama, IP..."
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
    @if(!empty($selectedOlts))
        <div class="flex flex-wrap items-center justify-between gap-2 p-3 bg-indigo-50 dark:bg-indigo-900/30 border border-indigo-200 dark:border-indigo-800 rounded-xl">
            <span class="text-sm text-indigo-800 dark:text-indigo-300 font-semibold">{{ count($selectedOlts) }} OLT dipilih</span>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" wire:click="bulkActivate" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-lg transition-colors shadow-sm cursor-pointer">Aktifkan</button>
                <button type="button" wire:click="bulkDeactivate" class="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold rounded-lg transition-colors shadow-sm cursor-pointer">Nonaktifkan</button>
                <button type="button" wire:click="bulkDelete" wire:confirm="Yakin ingin menghapus OLT terpilih?" class="px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-lg transition-colors shadow-sm cursor-pointer">Hapus Terpilih</button>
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
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">Kode & Nama OLT</th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">IP Address</th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">POP & Vendor</th>
                        <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">Cabang / Wilayah</th>
                        <th scope="col" class="px-4 py-3 text-center whitespace-nowrap text-emerald-600 dark:text-emerald-400">ONU Online</th>
                        <th scope="col" class="px-4 py-3 text-center whitespace-nowrap">ONU Offline</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-700 bg-white dark:bg-slate-800">
                    @forelse($olts as $olt)
                        @php
                            $onuOnline  = $olt->onus_online_count  ?? 0;
                            $onuOffline = $olt->onus_offline_count ?? 0;
                        @endphp
                        <tr wire:key="olt-{{ $olt->id }}" class="hover:bg-slate-50 dark:hover:bg-slate-700/50 transition-colors @if($olt->trashed()) bg-red-50/60 dark:bg-red-900/20 @endif">
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <input type="checkbox" wire:model.live="selectedOlts" value="{{ $olt->id }}" class="w-4 h-4 text-indigo-600 border-slate-300 dark:border-slate-600 rounded focus:ring-indigo-500 dark:bg-slate-900" @if($olt->trashed()) disabled @endif />
                            </td>
                            <td class="w-[95px] px-2 py-3.5 whitespace-nowrap text-center">
                                <button type="button" 
                                        @click="openQuickModal({
                                            id: {{ $olt->id }},
                                            code: '{{ addslashes($olt->kode_olt ?? 'OLT-'.$olt->id) }}',
                                            title: '{{ addslashes($olt->name) }}',
                                            ip: '{{ $olt->ip_address }}',
                                            vendor: '{{ addslashes($olt->vendor?->name ?? '-') }}',
                                            pop: '{{ addslashes($olt->pop?->name ?? '-') }}',
                                            branch: '{{ addslashes($olt->branch?->name ?? '-') }}',
                                            onu_online: {{ $onuOnline }},
                                            onu_offline: {{ $onuOffline }},
                                            is_trashed: {{ $olt->trashed() ? 'true' : 'false' }},
                                            status: '{{ $olt->status }}',
                                            status_label: '{{ $olt->trashed() ? 'Dihapus' : ($olt->status === 'active' ? 'Aktif' : 'Nonaktif') }}',
                                            status_badge_class: '{{ $olt->trashed() ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-400' : ($olt->status === 'active' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-400') }}',
                                            status_class: '{{ $olt->trashed() ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-400' : ($olt->status === 'active' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-400') }}',
                                            status_dot_class: '{{ $olt->trashed() ? 'bg-red-500' : ($olt->status === 'active' ? 'bg-emerald-500' : 'bg-slate-400') }}',
                                            onus_url: '{{ route('isp.onus.index', ['oltFilter' => $olt->id]) }}',
                                            detail_url: '{{ route('isp.olts.show', $olt->id) }}',
                                            edit_url: '{{ route('isp.olts.edit', $olt->id) }}'
                                        })"
                                        class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                    ⚡ Kelola
                                </button>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                @if($olt->trashed())
                                    <span class="px-2.5 py-1 inline-flex items-center gap-1.5 text-xs font-semibold rounded-full bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-400">
                                        <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>
                                        Dihapus
                                    </span>
                                @else
                                    <span class="px-2.5 py-1 inline-flex items-center gap-1.5 text-xs font-semibold rounded-full {{ $olt->status === 'active' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-400' }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $olt->status === 'active' ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                        {{ $olt->status === 'active' ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                    @if(!empty($olt->last_error) && $olt->status !== 'active')
                                        <div class="mt-1 flex items-center gap-1 text-[11px] text-amber-600 dark:text-amber-400 font-medium" title="{{ $olt->last_error }}">
                                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">error</span>
                                            <span>Kendala Sync</span>
                                        </div>
                                    @endif
                                @endif
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="text-sm font-semibold text-slate-800 dark:text-slate-100">
                                    <a href="{{ route('isp.olts.show', $olt->id) }}" class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">
                                        {{ $olt->name }}
                                    </a>
                                </div>
                                <div class="text-xs font-mono text-slate-500 dark:text-slate-400 mt-0.5">{{ $olt->code }}</div>
                                @if(!empty($olt->last_error) && $olt->status !== 'active')
                                    <div class="text-[11px] text-red-500 dark:text-red-400 font-normal mt-0.5 line-clamp-2 max-w-xs flex items-start gap-1" title="{{ $olt->last_error }}">
                                        <span class="material-symbols-outlined notranslate text-[13px] mt-0.5 shrink-0" translate="no">warning</span>
                                        <span class="line-clamp-2">{{ $olt->last_error }}</span>
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class="font-mono text-sm text-slate-700 dark:text-slate-200 font-medium">
                                    <x-ui.ip-link :ip="$olt->ip_address" :url="$olt->resolved_web_url" />
                                </span>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <div class="text-sm font-medium text-slate-700 dark:text-slate-200">{{ $olt->pop?->name ?? '-' }}</div>
                                <div class="text-xs text-slate-500 dark:text-slate-400">Vendor: {{ $olt->vendor?->name ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                @if($olt->branch)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-xs font-medium bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300">
                                        {{ $olt->branch->name }}
                                    </span>
                                @else
                                    <span class="text-xs text-slate-400">Global</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap text-center">
                                @if($onuOnline > 0)
                                    <a href="{{ route('isp.onus.index', ['oltFilter' => $olt->id, 'statusFilter' => 'online']) }}"
                                       class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400 hover:bg-emerald-200 dark:hover:bg-emerald-800/50 transition-colors" title="Lihat ONU Online">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 inline-block"></span>
                                        {{ $onuOnline }}
                                    </a>
                                @else
                                    <span class="text-slate-400 text-xs">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap text-center">
                                @if($onuOffline > 0)
                                    <a href="{{ route('isp.onus.index', ['oltFilter' => $olt->id, 'statusFilter' => 'offline']) }}"
                                       class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-red-50 hover:bg-red-100 dark:bg-red-500/10 dark:hover:bg-red-500/20 text-red-600 dark:text-red-400 transition-colors" title="Lihat ONU Offline">
                                        <span class="w-1.5 h-1.5 rounded-full bg-red-500 inline-block"></span>
                                        {{ $onuOffline }}
                                    </a>
                                @else
                                    <span class="text-slate-400 text-xs">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-6 py-14 text-center">
                                <div class="flex flex-col items-center justify-center">
                                    <div class="w-14 h-14 bg-slate-100 dark:bg-slate-700/60 rounded-full flex items-center justify-center mb-3">
                                        <span class="material-symbols-outlined notranslate text-slate-400" translate="no" style="font-size:28px">dns</span>
                                    </div>
                                    <h3 class="text-base font-semibold text-slate-800 dark:text-slate-100 mb-1">Belum ada data OLT</h3>
                                    <p class="text-sm text-slate-500 dark:text-slate-400 mb-4">Silakan tambahkan perangkat Optical Line Terminal pertama Anda.</p>
                                    <a href="{{ route('isp.olts.create') }}" class="inline-flex items-center gap-1.5 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg shadow-sm transition-colors">
                                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">add</span>
                                        <span>Tambah OLT</span>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if(method_exists($olts, 'hasPages') && $olts->hasPages())
            <div class="bg-white dark:bg-slate-800 px-4 py-3 border-t border-slate-200 dark:border-slate-700">
                {{ $olts->links() }}
            </div>
        @endif
    </div>

    {{-- Quick Action Modal OLT --}}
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
                    <span class="text-slate-500 dark:text-slate-400">IP Address:</span>
                    <span class="font-mono text-slate-800 dark:text-slate-200" x-text="activeItem.ip"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Vendor & POP:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200"><span x-text="activeItem.vendor"></span> &bull; <span x-text="activeItem.pop"></span></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Cabang / Wilayah:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200" x-text="activeItem.branch"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Status ONU:</span>
                    <span class="font-semibold text-slate-800 dark:text-slate-200">
                        <span class="text-emerald-600 dark:text-emerald-400" x-text="activeItem.onu_online + ' Online'"></span> / 
                        <span class="text-slate-500 dark:text-slate-400" x-text="activeItem.onu_offline + ' Offline'"></span>
                    </span>
                </div>
            </div>

            <div class="space-y-2">
                <button type="button" 
                        x-show="!activeItem.is_trashed"
                        @click="$wire.rowSync(activeItem.id); closeQuickModal()" 
                        class="w-full py-2.5 px-3 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-300 dark:border-indigo-800 rounded-lg transition flex items-center justify-center gap-2 cursor-pointer shadow-xs">
                    🔄 Sinkronkan OLT Sekarang
                </button>

                <a x-show="!activeItem.is_trashed" 
                   :href="activeItem.onus_url" 
                   class="w-full py-2.5 px-3 text-xs font-semibold text-purple-700 bg-purple-50 hover:bg-purple-100 border border-purple-200 dark:bg-purple-900/30 dark:text-purple-300 dark:border-purple-800 rounded-lg transition flex items-center justify-center gap-2 cursor-pointer shadow-xs">
                    📟 Lihat ONU Terpasang
                </a>

                <button type="button" 
                        x-show="activeItem.is_trashed"
                        @click="$wire.restore(activeItem.id); closeQuickModal()" 
                        class="w-full py-2.5 px-3 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg transition flex items-center justify-center gap-2 cursor-pointer shadow-xs">
                    ♻️ Pulihkan OLT Ini
                </button>
            </div>
        </div>

        <x-slot:utility>
            <a x-show="!activeItem.is_trashed" :href="activeItem.detail_url" class="text-blue-600 dark:text-blue-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                👁️ Detail
            </a>
            <a x-show="!activeItem.is_trashed" :href="activeItem.edit_url" class="text-indigo-600 dark:text-indigo-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                ✏️ Edit
            </a>
        </x-slot:utility>

        <x-slot:destructive>
            <button type="button" 
                    x-show="!activeItem.is_trashed"
                    @click="if(confirm('Yakin ingin menghapus OLT ini?')) { $wire.delete(activeItem.id); closeQuickModal(); }" 
                    class="text-red-600 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300 hover:underline font-medium cursor-pointer">
                🗑️ Hapus
            </button>
        </x-slot:destructive>
    </x-quick-action-modal>
</div>
