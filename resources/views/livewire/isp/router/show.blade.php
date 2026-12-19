@section('page_title', 'Detail MikroTik (Nas)')

<div class="space-y-6">
    

    <!-- Tab Contents -->
    <div class="mt-6">
        @if($activeTab === 'overview')
    <!-- TopBar / Header Section -->
    <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-4 bg-white dark:bg-slate-800 p-4 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 mb-6">
        <div class="flex items-center gap-4">
            <a href="{{ route('isp.routers.index') }}" class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-600 dark:text-slate-400 hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors" title="Kembali">
                <span class="material-symbols-outlined notranslate text-[20px]" translate="no">arrow_back</span>
            </a>
            <div>
                <div class="flex items-center gap-3">
                    <h1 class="text-2xl font-bold text-slate-900 dark:text-white">{{ $router->name }}</h1>
                    <span class="px-2.5 py-1 inline-flex text-xs font-semibold rounded-full {{ $router->status === 'active' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-400' : 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-400' }}">
                        {{ $router->status === 'active' ? 'Beroperasi' : 'Nonaktif' }}
                    </span>
                </div>
                <div class="flex items-center gap-4 mt-2 text-sm text-slate-500 dark:text-slate-400 font-mono">
                    <span class="flex items-center gap-1">
                        <span class="text-slate-400">#</span> {{ str_pad($router->id, 3, '0', STR_PAD_LEFT) }}
                    </span>
                    <span class="flex items-center gap-1">
                        <span class="material-symbols-outlined notranslate text-[16px]" translate="no">lan</span> 
                        <x-ui.ip-link :ip="$router->ip_address" /> : {{ $router->api_port }}
                    </span>
                </div>
            </div>
        </div>

        <div class="flex items-center gap-3">
            <button wire:click="refreshData" wire:loading.attr="disabled" class="px-4 py-2 bg-slate-800 dark:bg-slate-700 text-white hover:bg-slate-900 dark:hover:bg-slate-600 rounded-xl text-sm font-semibold shadow-sm transition-colors flex items-center gap-2">
                <span class="material-symbols-outlined notranslate text-[18px]" wire:loading.class="animate-spin" translate="no">refresh</span>
                Segarkan Data
            </button>
            <button wire:click="generateProvisioningToken({{ $router->id }})" class="px-4 py-2 bg-purple-500 hover:bg-purple-600 text-white rounded-xl text-sm font-semibold shadow-sm transition-colors flex items-center gap-2">
                <span class="material-symbols-outlined notranslate text-[18px]" translate="no">terminal</span>
                Skrip Auto Config
            </button>
            <a href="{{ route('isp.routers.edit', $router->id) }}" class="px-4 py-2 bg-amber-500 hover:bg-amber-600 text-white rounded-xl text-sm font-semibold shadow-sm transition-colors flex items-center gap-2">
                <span class="material-symbols-outlined notranslate text-[18px]" translate="no">edit</span>
                Edit
            </a>
        </div>
    </div>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-6">
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 p-4 flex flex-col justify-center">
                    <p class="text-sm font-bold text-slate-500 dark:text-slate-400 flex items-center gap-2 mb-2">
                        <span class="material-symbols-outlined notranslate text-[16px]" translate="no">fingerprint</span> Identity
                    </p>
                    <p class="text-2xl font-bold text-slate-900 dark:text-white">{{ $systemInfo['identity'] ?? '-' }}</p>
                </div>
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 p-4 flex flex-col justify-center">
                    <p class="text-sm font-bold text-slate-500 dark:text-slate-400 flex items-center gap-2 mb-2">
                        <span class="material-symbols-outlined notranslate text-[16px]" translate="no">verified</span> Version
                    </p>
                    <p class="text-2xl font-bold text-slate-900 dark:text-white">{{ $systemInfo['version'] ?? '-' }}</p>
                </div>
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 p-4 flex flex-col justify-center">
                    <p class="text-sm font-bold text-slate-500 dark:text-slate-400 flex items-center gap-2 mb-2">
                        <span class="material-symbols-outlined notranslate text-[16px]" translate="no">memory</span> CPU Load
                    </p>
                    <div class="flex items-end gap-2">
                        <p class="text-3xl font-bold {{ ($systemInfo['cpu_load'] ?? 0) > 80 ? 'text-red-500' : 'text-slate-900 dark:text-white' }}">{{ $systemInfo['cpu_load'] ?? 0 }}%</p>
                    </div>
                </div>
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 p-4 flex flex-col justify-center">
                    <p class="text-sm font-bold text-slate-500 dark:text-slate-400 flex items-center gap-2 mb-2">
                        <span class="material-symbols-outlined notranslate text-[16px]" translate="no">schedule</span> Uptime
                    </p>
                    <p class="text-xl font-bold text-slate-900 dark:text-white">{{ $systemInfo['uptime'] ?? '-' }}</p>
                </div>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- System Hardware Info -->
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 p-4">
                    <h3 class="font-bold text-slate-900 dark:text-white flex items-center gap-2 mb-6">
                        <span class="material-symbols-outlined notranslate text-blue-500 text-[20px]" translate="no">developer_board</span>
                        Model Board
                    </h3>
                    <div class="space-y-4">
                        <div class="flex justify-between items-center pb-4 border-b border-slate-100 dark:border-slate-700">
                            <span class="text-slate-500 dark:text-slate-400">Board Name</span>
                            <span class="font-bold text-slate-900 dark:text-white">{{ $systemInfo['board_name'] ?? '-' }}</span>
                        </div>
                        <div class="flex justify-between items-center pb-4 border-b border-slate-100 dark:border-slate-700">
                            <span class="text-slate-500 dark:text-slate-400">Architecture</span>
                            <span class="font-bold text-slate-900 dark:text-white">{{ $systemInfo['architecture_name'] ?? '-' }}</span>
                        </div>
                        <div class="flex justify-between items-center pb-4 border-b border-slate-100 dark:border-slate-700">
                            <span class="text-slate-500 dark:text-slate-400">CPU</span>
                            <span class="font-bold text-slate-900 dark:text-white">{{ $systemInfo['cpu'] ?? '-' }}</span>
                        </div>
                    </div>
                </div>

                <!-- Storage & Memory -->
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 p-4">
                    <h3 class="font-bold text-slate-900 dark:text-white flex items-center gap-2 mb-6">
                        <span class="material-symbols-outlined notranslate text-emerald-500 text-[20px]" translate="no">storage</span>
                        Memory (RAM)
                    </h3>
                    @php
                        $totalMem = ($systemInfo['total_memory'] ?? 0) / 1048576;
                        $freeMem = ($systemInfo['free_memory'] ?? 0) / 1048576;
                        $usedMem = $totalMem - $freeMem;
                        $memPercent = $totalMem > 0 ? ($usedMem / $totalMem) * 100 : 0;
                    @endphp
                    <div class="mb-2 flex justify-between items-end">
                        <span class="text-2xl font-bold text-slate-900 dark:text-white">{{ number_format($usedMem, 2) }} MB</span>
                        <span class="text-sm font-semibold text-slate-500 dark:text-slate-400">/ {{ number_format($totalMem, 2) }} MB</span>
                    </div>
                    <div class="w-full bg-slate-100 dark:bg-slate-700 rounded-full h-2.5 mb-6">
                        <div class="bg-emerald-500 h-2.5 rounded-full" style="width: {{ $memPercent }}%"></div>
                    </div>

                    <h3 class="font-bold text-slate-900 dark:text-white flex items-center gap-2 mb-6 mt-8">
                        <span class="material-symbols-outlined notranslate text-indigo-500 text-[20px]" translate="no">hard_drive</span>
                        HDD / Storage Space
                    </h3>
                    @php
                        $totalHdd = ($systemInfo['total_hdd_space'] ?? 0) / 1048576;
                        $freeHdd = ($systemInfo['free_hdd_space'] ?? 0) / 1048576;
                        $usedHdd = $totalHdd - $freeHdd;
                        $hddPercent = $totalHdd > 0 ? ($usedHdd / $totalHdd) * 100 : 0;
                    @endphp
                    <div class="mb-2 flex justify-between items-end">
                        <span class="text-2xl font-bold text-slate-900 dark:text-white">{{ number_format($usedHdd, 2) }} MB</span>
                        <span class="text-sm font-semibold text-slate-500 dark:text-slate-400">/ {{ number_format($totalHdd, 2) }} MB</span>
                    </div>
                    <div class="w-full bg-slate-100 dark:bg-slate-700 rounded-full h-2.5">
                        <div class="bg-indigo-500 h-2.5 rounded-full" style="width: {{ $hddPercent }}%"></div>
                    </div>
                </div>
            </div>

        @elseif($activeTab === 'interfaces')
            <div wire:poll.30s="loadData" class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                <div class="overflow-x-auto relative">
                    <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                        <thead class="bg-slate-50 dark:bg-slate-800/80">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Name</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Type</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Status</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">TX Speed</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">RX Speed</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-slate-900 divide-y divide-slate-200 dark:divide-slate-800">
                            @forelse($interfaces as $interface)
                                <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50 transition-colors">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center gap-3">
                                            <div class="w-8 h-8 rounded-lg bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400">
                                                <span class="material-symbols-outlined notranslate text-[16px]" translate="no">settings_ethernet</span>
                                            </div>
                                            <span class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ $interface['name'] ?? '-' }}</span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-500 dark:text-slate-400 font-mono">{{ $interface['type'] ?? '-' }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @if(($interface['running'] ?? 'false') === 'true' || ($interface['status'] ?? '') === 'link-up')
                                            <span class="px-2.5 py-1 inline-flex text-xs font-semibold rounded-full bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800/60">
                                                Connected
                                            </span>
                                        @else
                                            <span class="px-2.5 py-1 inline-flex text-xs font-semibold rounded-full bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400 border border-slate-200 dark:border-slate-700">
                                                Disconnected
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-blue-600 dark:text-blue-400 font-mono">
                                        <span class="material-symbols-outlined notranslate text-[14px] align-middle mr-1" translate="no">arrow_upward</span>{{ number_format(($interface['tx-bps'] ?? 0) / 1000000, 2) }} Mbps
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-emerald-600 dark:text-emerald-400 font-mono">
                                        <span class="material-symbols-outlined notranslate text-[14px] align-middle mr-1" translate="no">arrow_downward</span>{{ number_format(($interface['rx-bps'] ?? 0) / 1000000, 2) }} Mbps
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-6 py-12 text-center text-sm text-slate-500 dark:text-slate-400">
                                        Tidak ada interface.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        @elseif($activeTab === 'vlan' || $activeTab === 'network-profiles')
            <div class="space-y-6">
                {{-- Flash Message --}}
                @if(session('success'))
                    <div class="flex items-center gap-3 px-4 py-3 bg-emerald-50 dark:bg-emerald-900/30 border border-emerald-200 dark:border-emerald-700 rounded-xl text-emerald-700 dark:text-emerald-400 text-sm font-medium">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">check_circle</span>
                        {{ session('success') }}
                    </div>
                @endif
                @if(session('error'))
                    <div class="flex items-center gap-3 px-4 py-3 bg-rose-50 dark:bg-rose-900/30 border border-rose-200 dark:border-rose-700 rounded-xl text-rose-700 dark:text-rose-400 text-sm font-medium">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">error</span>
                        {{ session('error') }}
                    </div>
                @endif

                {{-- Header / Action Bar --}}
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white dark:bg-slate-800 p-4 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                            <span class="material-symbols-outlined notranslate text-[22px]" translate="no">alt_route</span>
                        </div>
                        <div>
                            <h2 class="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                                Network Profile & VLAN
                                <span class="text-xs font-mono font-medium px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300">
                                    {{ $router->name }}
                                </span>
                            </h2>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                Profil jaringan (VLAN Tagging, Mode Layanan PPPoE / Hotspot) khusus untuk router ini.
                            </p>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" wire:click="syncVlansFromRouter" wire:loading.attr="disabled" wire:target="syncVlansFromRouter" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-sm font-semibold shadow-sm transition-all flex items-center gap-1.5 cursor-pointer disabled:opacity-50">
                            <span wire:loading.remove wire:target="syncVlansFromRouter" class="material-symbols-outlined notranslate text-[18px]" translate="no">sync</span>
                            <span wire:loading wire:target="syncVlansFromRouter" class="material-symbols-outlined notranslate text-[18px] animate-spin" translate="no">autorenew</span>
                            Tarik VLAN dari MikroTik
                        </button>
                        <button type="button" wire:click="openCreateVlanModal" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-sm font-semibold shadow-sm shadow-indigo-600/20 transition-all flex items-center gap-1.5 cursor-pointer">
                            <span class="material-symbols-outlined notranslate text-[18px]" translate="no">add</span>
                            Tambah Profile VLAN
                        </button>
                    </div>
                </div>

                {{-- Live VLANs from MikroTik Router (/interface/vlan) --}}
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                    <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/75 dark:bg-slate-800/80 flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span class="material-symbols-outlined notranslate text-emerald-600 dark:text-emerald-400 text-[18px]" translate="no">lan</span>
                            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100">VLAN Terdeteksi di MikroTik (<span class="font-mono text-xs">/interface/vlan</span>)</h3>
                        </div>
                        <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200">
                            {{ count($routerVlans) }} interface
                        </span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-sm">
                            <thead>
                                <tr class="border-b border-slate-200 dark:border-slate-700 bg-slate-50/40 dark:bg-slate-900/30 text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                                    <th class="px-4 py-3">Nama Interface</th>
                                    <th class="px-4 py-3">VLAN ID</th>
                                    <th class="px-4 py-3">Parent Interface</th>
                                    <th class="px-4 py-3">MTU</th>
                                    <th class="px-4 py-3">Status</th>
                                    <th class="px-4 py-3">Komentar</th>
                                    <th class="px-4 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                                @forelse($routerVlans as $idx => $rv)
                                    @php
                                        $rvId = (int) ($rv['vlan-id'] ?? 0);
                                        $alreadyImported = $networkProfiles->contains(fn ($np) => (int) $np->vlan_id === $rvId);
                                        $isDisabled = ($rv['disabled'] ?? 'false') === 'true';
                                        $isRunning = ($rv['running'] ?? 'false') === 'true';
                                    @endphp
                                    <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors">
                                        <td class="px-4 py-3 font-mono font-semibold text-slate-900 dark:text-white">{{ $rv['name'] ?? '-' }}</td>
                                        <td class="px-4 py-3 font-mono font-bold text-emerald-700 dark:text-emerald-400">{{ $rv['vlan-id'] ?? '-' }}</td>
                                        <td class="px-4 py-3 font-mono text-xs text-slate-700 dark:text-slate-300">{{ $rv['interface'] ?? '-' }}</td>
                                        <td class="px-4 py-3 font-mono text-xs text-slate-600 dark:text-slate-400">{{ $rv['mtu'] ?? '-' }}</td>
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            @if($isDisabled)
                                                <span class="px-2 py-0.5 text-[11px] font-semibold rounded-full bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300">Disabled</span>
                                            @elseif($isRunning)
                                                <span class="px-2 py-0.5 text-[11px] font-semibold rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">Running</span>
                                            @else
                                                <span class="px-2 py-0.5 text-[11px] font-semibold rounded-full bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">Active</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-xs text-slate-600 dark:text-slate-400 max-w-xs truncate">{{ $rv['comment'] ?? '-' }}</td>
                                        <td class="px-4 py-3 text-right whitespace-nowrap">
                                            @if($alreadyImported)
                                                <span class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold rounded-lg bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300">
                                                    <span class="material-symbols-outlined notranslate text-[14px]" translate="no">check</span> Terdaftar
                                                </span>
                                            @else
                                                <button type="button" wire:click="importSingleRouterVlan({{ $idx }})" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300 cursor-pointer">
                                                    <span class="material-symbols-outlined notranslate text-[14px]" translate="no">download</span> Simpan ke Profil
                                                </button>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="px-4 py-6 text-center text-xs text-slate-500 dark:text-slate-400">
                                            Tidak ada interface VLAN terbaca dari router saat ini (atau klik <strong>Tarik VLAN dari MikroTik</strong> untuk mengambil ulang via API).
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Table Card --}}
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-sm">
                            <thead>
                                <tr class="border-b border-slate-200 dark:border-slate-700 bg-slate-50/75 dark:bg-slate-800/80 text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                                    <th class="px-4 py-3.5 text-center w-24">Aksi</th>
                                    <th class="px-4 py-3.5">Nama Profile</th>
                                    <th class="px-4 py-3.5">Tipe Layanan</th>
                                    <th class="px-4 py-3.5">VLAN Tag</th>
                                    <th class="px-4 py-3.5">IP Pool</th>
                                    <th class="px-4 py-3.5">Deskripsi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                                @forelse($networkProfiles as $profile)
                                    <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors">
                                        <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                            <div class="flex items-center justify-center gap-1.5">
                                                <button type="button" wire:click="openEditVlanModal({{ $profile->id }})" 
                                                        title="Edit Profil VLAN"
                                                        class="inline-flex items-center justify-center w-8 h-8 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-600 dark:bg-emerald-900/30 dark:hover:bg-emerald-900/50 dark:text-emerald-400 transition-colors cursor-pointer">
                                                    <span class="material-symbols-outlined notranslate text-[18px]" translate="no">edit</span>
                                                </button>
                                                <button type="button" wire:click="deleteVlanProfile({{ $profile->id }})" 
                                                        wire:confirm="Yakin ingin menghapus profile VLAN '{{ $profile->name }}'?" 
                                                        title="Hapus"
                                                        class="inline-flex items-center justify-center w-8 h-8 rounded-md bg-rose-50 hover:bg-rose-100 text-rose-600 dark:bg-rose-900/30 dark:hover:bg-rose-900/50 dark:text-rose-400 transition-colors cursor-pointer">
                                                    <span class="material-symbols-outlined notranslate text-[18px]" translate="no">delete</span>
                                                </button>
                                            </div>
                                        </td>
                                        <td class="px-4 py-3.5 whitespace-nowrap">
                                            <div class="font-bold text-slate-900 dark:text-white">{{ $profile->name }}</div>
                                            @if($profile->uuid)
                                                <div class="text-[10px] font-mono text-slate-400">{{ substr($profile->uuid, 0, 8) }}...</div>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3.5 whitespace-nowrap">
                                            @php
                                                $t = strtolower($profile->type ?? '');
                                                $badge = match($t) {
                                                    'pppoe'   => 'bg-blue-100 text-blue-700 dark:bg-blue-900/50 dark:text-blue-300',
                                                    'hotspot' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/50 dark:text-amber-300',
                                                    default   => 'bg-purple-100 text-purple-700 dark:bg-purple-900/50 dark:text-purple-300',
                                                };
                                            @endphp
                                            <span class="px-2.5 py-1 text-xs font-bold rounded-full uppercase tracking-wider {{ $badge }}">
                                                {{ $profile->type }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3.5 whitespace-nowrap">
                                            @if($profile->vlan_id)
                                                <span class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-mono font-bold rounded-lg bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800">
                                                    <span class="material-symbols-outlined notranslate text-[14px]" translate="no">tag</span>
                                                    VLAN {{ $profile->vlan_id }}
                                                </span>
                                            @else
                                                <span class="text-xs text-slate-400 italic">Untagged</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3.5 whitespace-nowrap text-xs text-slate-700 dark:text-slate-300 font-mono">
                                            {{ $profile->ipPool?->name ?? '-' }}
                                        </td>
                                        <td class="px-4 py-3.5 text-xs text-slate-600 dark:text-slate-300 max-w-xs truncate">
                                            {{ $profile->description ?: '-' }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="p-12 text-center">
                                            <div class="w-16 h-16 mx-auto bg-slate-100 dark:bg-slate-700/50 text-slate-400 rounded-full flex items-center justify-center mb-3">
                                                <span class="material-symbols-outlined notranslate text-[32px]" translate="no">alt_route</span>
                                            </div>
                                            <h3 class="text-base font-bold text-slate-800 dark:text-slate-200">Belum Ada Network Profile (VLAN) di Router Ini</h3>
                                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 max-w-md mx-auto">
                                                Buat Network Profile untuk memetakan VLAN ID (misal VLAN 100, 200, 300) ke router {{ $router->name }} dan ONU pelanggan.
                                            </p>
                                            <div class="mt-4">
                                                <button type="button" wire:click="openCreateVlanModal" class="inline-flex items-center gap-1.5 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-semibold shadow-sm transition-all cursor-pointer">
                                                    <span class="material-symbols-outlined notranslate text-[16px]" translate="no">add</span> Tambah Profile Sekarang
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Modal Tambah / Edit VLAN Profile --}}
                @if($showVlanModal)
                <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
                    <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity" wire:click="closeVlanModal"></div>
                        <span class="hidden sm:inline-block sm:align-middle sm:h-screen">&#8203;</span>
                        <div class="inline-block align-bottom bg-white dark:bg-slate-800 rounded-2xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full border border-slate-200 dark:border-slate-700">
                            <form wire:submit.prevent="saveVlanProfile">
                                <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-700 flex justify-between items-center bg-slate-50 dark:bg-slate-800/80">
                                    <div class="flex items-center gap-2.5">
                                        <div class="w-8 h-8 rounded-lg bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                                            <span class="material-symbols-outlined notranslate text-[18px]" translate="no">alt_route</span>
                                        </div>
                                        <h3 class="text-base font-bold text-slate-900 dark:text-white">
                                            {{ $vlanProfileId ? 'Edit Profile VLAN' : 'Tambah Profile VLAN Baru' }}
                                        </h3>
                                    </div>
                                    <button type="button" wire:click="closeVlanModal" class="text-slate-400 hover:text-slate-500 rounded-lg p-1 transition-colors">
                                        <span class="material-symbols-outlined notranslate text-[20px]" translate="no">close</span>
                                    </button>
                                </div>

                                <div class="p-6 space-y-4">
                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                                            Nama Profile <span class="text-rose-500">*</span>
                                        </label>
                                        <input type="text" wire:model="vlanName" placeholder="Contoh: PPPoE-VLAN-100" class="w-full px-3.5 py-2.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                        @error('vlanName') <span class="text-rose-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                                    </div>

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                                                Tipe Layanan <span class="text-rose-500">*</span>
                                            </label>
                                            <select wire:model="vlanType" class="w-full px-3.5 py-2.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                                <option value="pppoe">PPPoE</option>
                                                <option value="hotspot">Hotspot</option>
                                                <option value="static">Static IP</option>
                                            </select>
                                            @error('vlanType') <span class="text-rose-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                                        </div>

                                        <div>
                                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                                                VLAN ID (1-4094) <span class="text-rose-500">*</span>
                                            </label>
                                            <input type="number" min="1" max="4094" wire:model="vlanTag" placeholder="Contoh: 100" class="w-full px-3.5 py-2.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                            @error('vlanTag') <span class="text-rose-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                                        </div>
                                    </div>

                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                                            IP Pool (Opsional)
                                        </label>
                                        <select wire:model="vlanIpPoolId" class="w-full px-3.5 py-2.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                            <option value="">-- Tanpa IP Pool Khusus --</option>
                                            @foreach($ipPools as $pool)
                                                <option value="{{ $pool->id }}">{{ $pool->name }} ({{ $pool->network }})</option>
                                            @endforeach
                                        </select>
                                        @error('vlanIpPoolId') <span class="text-rose-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                                    </div>

                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                                            Deskripsi / Keterangan
                                        </label>
                                        <textarea wire:model="vlanDescription" rows="2" placeholder="Catatan opsional untuk profil VLAN ini..." class="w-full px-3.5 py-2.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-none"></textarea>
                                        @error('vlanDescription') <span class="text-rose-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                                    </div>
                                </div>

                                <div class="px-6 py-4 bg-slate-50 dark:bg-slate-800/50 border-t border-slate-200 dark:border-slate-700 flex justify-end gap-3 rounded-b-2xl">
                                    <button type="button" wire:click="closeVlanModal" class="px-4 py-2 border border-slate-300 dark:border-slate-600 rounded-xl text-sm font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors">
                                        Batal
                                    </button>
                                    <button type="submit" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-sm font-semibold shadow-sm shadow-indigo-600/20 transition-all flex items-center gap-1.5 cursor-pointer">
                                        <span wire:loading.remove wire:target="saveVlanProfile">Simpan Profile</span>
                                        <span wire:loading wire:target="saveVlanProfile">Menyimpan...</span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                @endif
            </div>

        @elseif($activeTab === 'ppp')
            <div class="space-y-6" x-data="{ subTab: 'active' }">
<div class="flex gap-4 border-b border-slate-200 dark:border-slate-700 mb-2">
<button @click="subTab = 'active'" :class="subTab === 'active' ? 'border-blue-600 text-blue-600 dark:text-blue-400' : 'border-transparent text-slate-500 dark:text-slate-400'" class="px-4 py-3 border-b-2 font-medium text-sm transition-colors">PPPoE Active</button>
<button @click="subTab = 'servers'" :class="subTab === 'servers' ? 'border-blue-600 text-blue-600 dark:text-blue-400' : 'border-transparent text-slate-500 dark:text-slate-400'" class="px-4 py-3 border-b-2 font-medium text-sm transition-colors">PPPoE Servers</button>
<button @click="subTab = 'profiles'" :class="subTab === 'profiles' ? 'border-blue-600 text-blue-600 dark:text-blue-400' : 'border-transparent text-slate-500 dark:text-slate-400'" class="px-4 py-3 border-b-2 font-medium text-sm transition-colors">PPPoE Profiles</button>
</div>
<div x-show="subTab === 'servers'">
                  <!-- PPPoE Servers -->
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                    <div class="p-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/50 flex justify-between items-center">
                        <h3 class="font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <span class="material-symbols-outlined notranslate text-indigo-500 text-[20px]" translate="no">dns</span>
                            PPPoE Servers
                        </h3>
                    </div>
                    <div class="overflow-x-auto relative">
                        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                            <thead class="bg-slate-50 dark:bg-slate-800/80">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Service Name</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Interface</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Default Profile</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-slate-900 divide-y divide-slate-200 dark:divide-slate-800 font-mono text-[13px]">
                                @forelse($pppServers ?? [] as $server)
                                    <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50">
                                        <td class="px-6 py-3 text-slate-900 dark:text-slate-100 font-bold">{{ $server['service-name'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400">{{ $server['interface'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400">{{ $server['default-profile'] ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="px-6 py-6 text-center text-slate-500 dark:text-slate-400">Tidak ada PPPoE Server.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                </div><div x-show="subTab === 'profiles'"><!-- PPPoE Profiles -->
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                    <div class="p-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/50 flex justify-between items-center">
                        <h3 class="font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <span class="material-symbols-outlined notranslate text-indigo-500 text-[20px]" translate="no">tune</span>
                            PPPoE Profiles
                        </h3>
                    </div>
                    <div class="overflow-x-auto relative">
                        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                            <thead class="bg-slate-50 dark:bg-slate-800/80">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Name</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Local Address</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Remote Address</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Rate Limit</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-slate-900 divide-y divide-slate-200 dark:divide-slate-800 font-mono text-[13px]">
                                @forelse($pppProfiles ?? [] as $profile)
                                    <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50">
                                        <td class="px-6 py-3 text-slate-900 dark:text-slate-100 font-bold">{{ $profile['name'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400">{{ $profile['local-address'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400">{{ $profile['remote-address'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400">{{ $profile['rate-limit'] ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="px-6 py-6 text-center text-slate-500 dark:text-slate-400">Tidak ada PPPoE Profile.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                </div><div x-show="subTab === 'active'"><!-- PPPoE Active -->
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                                          <div class="p-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/50 flex justify-between items-center">
                          <h3 class="font-bold text-slate-900 dark:text-white flex items-center gap-2">
                              <span class="material-symbols-outlined notranslate text-indigo-500 text-[20px]" translate="no">dialpad</span>
                              Koneksi PPPoE Aktif
                          </h3>
                          <div class="relative">
                              <span class="material-symbols-outlined notranslate absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px]" translate="no">search</span>
                              <input type="text" wire:model.live.debounce.300ms="searchPpp" placeholder="Cari username, IP, atau MAC..." class="pl-10 pr-4 py-2 border border-slate-200 dark:border-slate-600 rounded-lg text-sm bg-white dark:bg-slate-900 text-slate-900 dark:text-white focus:ring-2 focus:ring-indigo-500 w-72">
                          </div>
                      </div>
                      @php
    $filteredPppActive = collect($pppActive ?? [])->filter(function($session) use ($searchPpp) {
        if (empty(trim($searchPpp))) return true;
        $term = trim($searchPpp);
        $cleanTerm = str_replace([':', '-', '.'], '', strtolower($term));
        $mac = $session['caller_id'] ?? $session['caller-id'] ?? $session['mac_address'] ?? '';
        $cleanMac = str_replace([':', '-', '.'], '', strtolower($mac));
        return stripos($session['name'] ?? '', $term) !== false 
            || stripos($session['address'] ?? '', $term) !== false
            || stripos($mac, $term) !== false
            || (!empty($cleanTerm) && stripos($cleanMac, $cleanTerm) !== false);
    })->values()->all();
@endphp
                    <div class="overflow-x-auto relative">
                        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                            <thead class="bg-slate-50 dark:bg-slate-800/80">
                                <tr>
                                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Username</th>
                                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">IP Address</th>
                                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">MAC Address</th>
                                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Uptime</th>
                                    <th class="px-6 py-4 text-right text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-slate-900 divide-y divide-slate-200 dark:divide-slate-800">
                                @forelse($filteredPppActive as $session)
                                    <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50 transition-colors">
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="flex items-center gap-3">
                                                <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-900/30 flex items-center justify-center text-indigo-500">
                                                    <span class="material-symbols-outlined notranslate text-[16px]" translate="no">person</span>
                                                </div>
                                                <span class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ $session['name'] ?? '-' }}</span>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-500 dark:text-slate-400 font-mono"><x-ui.ip-link :ip="$session['address'] ?? null" /></td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-500 dark:text-slate-400 font-mono font-medium">{{ $session['caller_id'] ?? $session['caller-id'] ?? $session['mac_address'] ?? '-' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-500 dark:text-slate-400">{{ $session['uptime'] ?? '-' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-right">
                                            <button wire:click="disconnectPpp('{{ $session['name'] }}')" wire:confirm="Yakin ingin kick user ini?" class="inline-flex items-center justify-center w-8 h-8 rounded-md bg-rose-50 hover:bg-rose-100 dark:bg-rose-900/30 dark:hover:bg-rose-900/50 text-rose-600 dark:text-rose-400 transition-colors cursor-pointer" title="Kick">
                                                <span class="material-symbols-outlined notranslate text-[18px]" translate="no">power_settings_new</span>
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="px-6 py-12 text-center text-sm text-slate-500 dark:text-slate-400">
                                            <div class="inline-flex items-center justify-center w-12 h-12 rounded-full bg-slate-100 dark:bg-slate-800 mb-3">
                                                <span class="material-symbols-outlined notranslate text-slate-400" translate="no">dialpad</span>
                                            </div>
                                            <p>Tidak ada koneksi PPPoE aktif.</p>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        @elseif($activeTab === 'hotspot')
            <div class="space-y-6" x-data="{ subTab: 'active' }">
<div class="flex gap-4 border-b border-slate-200 dark:border-slate-700 mb-2">
<button @click="subTab = 'active'" :class="subTab === 'active' ? 'border-blue-600 text-blue-600 dark:text-blue-400' : 'border-transparent text-slate-500 dark:text-slate-400'" class="px-4 py-3 border-b-2 font-medium text-sm transition-colors">Hotspot Active</button>
<button @click="subTab = 'servers'" :class="subTab === 'servers' ? 'border-blue-600 text-blue-600 dark:text-blue-400' : 'border-transparent text-slate-500 dark:text-slate-400'" class="px-4 py-3 border-b-2 font-medium text-sm transition-colors">Hotspot Servers</button>
<button @click="subTab = 'profiles'" :class="subTab === 'profiles' ? 'border-blue-600 text-blue-600 dark:text-blue-400' : 'border-transparent text-slate-500 dark:text-slate-400'" class="px-4 py-3 border-b-2 font-medium text-sm transition-colors">Hotspot Profiles</button>
</div>
<div x-show="subTab === 'servers'">
                  <!-- Hotspot Servers -->
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                    <div class="p-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/50 flex justify-between items-center">
                        <h3 class="font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <span class="material-symbols-outlined notranslate text-orange-500 text-[20px]" translate="no">dns</span>
                            Hotspot Servers
                        </h3>
                    </div>
                    <div class="overflow-x-auto relative">
                        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                            <thead class="bg-slate-50 dark:bg-slate-800/80">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Name</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Interface</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Profile</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-slate-900 divide-y divide-slate-200 dark:divide-slate-800 font-mono text-[13px]">
                                @forelse($hotspotServers ?? [] as $server)
                                    <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50">
                                        <td class="px-6 py-3 text-slate-900 dark:text-slate-100 font-bold">{{ $server['name'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400">{{ $server['interface'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400">{{ $server['profile'] ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="px-6 py-6 text-center text-slate-500 dark:text-slate-400">Tidak ada Hotspot Server.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                </div><div x-show="subTab === 'profiles'"><!-- Hotspot Server Profiles (DNS Name) -->
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden mb-6">
                    <div class="p-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/50 flex flex-wrap justify-between items-center gap-3">
                        <div>
                            <h3 class="font-bold text-slate-900 dark:text-white flex items-center gap-2">
                                <span class="material-symbols-outlined notranslate text-indigo-500 text-[20px]" translate="no">language</span>
                                Hotspot Server Profiles (DNS Name)
                            </h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                DNS Name tersimpan untuk voucher:
                                <span class="font-mono font-bold text-indigo-600 dark:text-indigo-400">{{ $router->hotspot_dns_name ?: 'Belum diset' }}</span>
                            </p>
                        </div>
                        <button type="button" wire:click="syncHotspotDnsName" wire:loading.attr="disabled" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-sm transition-colors cursor-pointer">
                            <span wire:loading.remove wire:target="syncHotspotDnsName" class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">sync</span>
                            <span wire:loading wire:target="syncHotspotDnsName" class="material-symbols-outlined notranslate animate-spin" translate="no" style="font-size:16px">sync</span>
                            <span>Sync DNS Name dari MikroTik</span>
                        </button>
                    </div>
                    <div class="overflow-x-auto relative">
                        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                            <thead class="bg-slate-50 dark:bg-slate-800/80">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Name</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">DNS Name</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">HTML Directory</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Login By</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-slate-900 divide-y divide-slate-200 dark:divide-slate-800 font-mono text-[13px]">
                                @forelse($hotspotServerProfiles ?? [] as $sp)
                                    <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50">
                                        <td class="px-6 py-3 text-slate-900 dark:text-slate-100 font-bold">{{ $sp['name'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-indigo-600 dark:text-indigo-400 font-bold">{{ $sp['dns-name'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400">{{ $sp['html-directory'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400">{{ $sp['login-by'] ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="px-6 py-6 text-center text-slate-500 dark:text-slate-400">Tidak ada Hotspot Server Profile.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <!-- Hotspot Profiles -->
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                    <div class="p-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/50 flex justify-between items-center">
                        <h3 class="font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <span class="material-symbols-outlined notranslate text-orange-500 text-[20px]" translate="no">tune</span>
                            Hotspot Profiles
                        </h3>
                    </div>
                    <div class="overflow-x-auto relative">
                        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                            <thead class="bg-slate-50 dark:bg-slate-800/80">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Name</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Shared Users</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Rate Limit</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-slate-900 divide-y divide-slate-200 dark:divide-slate-800 font-mono text-[13px]">
                                @forelse($hotspotProfiles ?? [] as $profile)
                                    <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50">
                                        <td class="px-6 py-3 text-slate-900 dark:text-slate-100 font-bold">{{ $profile['name'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400">{{ $profile['shared-users'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400">{{ $profile['rate-limit'] ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="px-6 py-6 text-center text-slate-500 dark:text-slate-400">Tidak ada Hotspot Profile.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                </div><div x-show="subTab === 'active'"><!-- Hotspot Active -->
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                    <div class="p-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/50 flex justify-between items-center">
    <h3 class="font-bold text-slate-900 dark:text-white flex items-center gap-2">
        <span class="material-symbols-outlined notranslate text-orange-500 text-[20px]" translate="no">wifi</span>
        Koneksi Hotspot Aktif
    </h3>
    <div class="relative">
        <span class="material-symbols-outlined notranslate absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px]" translate="no">search</span>
        <input type="text" wire:model.live.debounce.300ms="searchHotspot" placeholder="Cari username, IP, atau MAC..." class="pl-10 pr-4 py-2 border border-slate-200 dark:border-slate-600 rounded-lg text-sm bg-white dark:bg-slate-900 text-slate-900 dark:text-white focus:ring-2 focus:ring-indigo-500 w-72">
    </div>
</div>
@php
    $filteredHotspotActive = collect($hotspotActive ?? [])->filter(function($session) use ($searchHotspot) {
        if (empty(trim($searchHotspot))) return true;
        $term = trim($searchHotspot);
        $cleanTerm = str_replace([':', '-', '.'], '', strtolower($term));
        $mac = $session['mac_address'] ?? $session['mac-address'] ?? $session['mac'] ?? '';
        $cleanMac = str_replace([':', '-', '.'], '', strtolower($mac));
        return stripos($session['user'] ?? ($session['name'] ?? ''), $term) !== false 
            || stripos($session['address'] ?? ($session['ip'] ?? ''), $term) !== false 
            || stripos($mac, $term) !== false
            || (!empty($cleanTerm) && stripos($cleanMac, $cleanTerm) !== false);
    })->values()->all();
@endphp
                    <div class="overflow-x-auto relative">
                        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                            <thead class="bg-slate-50 dark:bg-slate-800/80">
                                <tr>
                                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Username</th>
                                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">IP Address</th>
                                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">MAC Address</th>
                                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Uptime</th>
                                    <th class="px-6 py-4 text-right text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-slate-900 divide-y divide-slate-200 dark:divide-slate-800">
                                @forelse($filteredHotspotActive as $session)
                                    <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50 transition-colors">
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="flex items-center gap-3">
                                                <div class="w-8 h-8 rounded-lg bg-orange-50 dark:bg-orange-900/30 flex items-center justify-center text-orange-500">
                                                    <span class="material-symbols-outlined notranslate text-[16px]" translate="no">smartphone</span>
                                                </div>
                                                <span class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ $session['user'] ?? $session['name'] ?? '-' }}</span>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-500 dark:text-slate-400 font-mono"><x-ui.ip-link :ip="$session['address'] ?? $session['ip'] ?? null" /></td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-500 dark:text-slate-400 font-mono font-medium">{{ $session['mac_address'] ?? $session['mac-address'] ?? $session['mac'] ?? '-' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-500 dark:text-slate-400">{{ $session['uptime'] ?? '-' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-right">
                                            <button wire:click="disconnectHotspot('{{ $session['user'] ?? ($session['mac_address'] ?? ($session['mac-address'] ?? '')) }}')" wire:confirm="Yakin ingin kick user ini?" class="inline-flex items-center justify-center w-8 h-8 rounded-md bg-rose-50 hover:bg-rose-100 dark:bg-rose-900/30 dark:hover:bg-rose-900/50 text-rose-600 dark:text-rose-400 transition-colors cursor-pointer" title="Kick">
                                                <span class="material-symbols-outlined notranslate text-[18px]" translate="no">power_settings_new</span>
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="px-6 py-12 text-center text-sm text-slate-500 dark:text-slate-400">
                                            <div class="inline-flex items-center justify-center w-12 h-12 rounded-full bg-slate-100 dark:bg-slate-800 mb-3">
                                                <span class="material-symbols-outlined notranslate text-slate-400" translate="no">wifi</span>
                                            </div>
                                            <p>Tidak ada koneksi Hotspot aktif.</p>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        @elseif($activeTab === 'logs')
            <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                <div class="p-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/50 flex justify-between items-center">
                    <h3 class="font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <span class="material-symbols-outlined notranslate text-slate-500 dark:text-slate-400 text-[20px]" translate="no">list_alt</span>
                        Sistem Log (100 Terakhir)
                    </h3>
                </div>
                <div class="overflow-x-auto relative">
                    <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                        <thead class="bg-slate-50 dark:bg-slate-800/80">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider w-48">Waktu</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider w-32">Topik</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Pesan</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-slate-900 divide-y divide-slate-200 dark:divide-slate-800 font-mono text-[13px]">
                            @forelse($logs ?? [] as $log)
                                <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50">
                                    <td class="px-6 py-3 whitespace-nowrap text-slate-500 dark:text-slate-400">{{ $log['time'] ?? '-' }}</td>
                                    <td class="px-6 py-3 whitespace-nowrap">
                                        <span class="px-2 py-1 inline-flex text-xs font-semibold rounded bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                                            {{ $log['topics'] ?? '-' }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-3 text-slate-700 dark:text-slate-300">{{ $log['message'] ?? '-' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="px-6 py-8 text-center text-slate-500 dark:text-slate-400">Tidak ada log tersedia.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        @elseif($activeTab === 'terminal')
            <div class="bg-slate-900 rounded-2xl shadow-xl border border-slate-700 overflow-hidden flex flex-col" style="height: 600px;">
                <div class="px-4 py-3 border-b border-slate-800 bg-black/40 flex justify-between items-center">
                    <div class="flex items-center gap-3">
                        <div class="flex gap-1.5">
                            <div class="w-3 h-3 rounded-full bg-red-500/80"></div>
                            <div class="w-3 h-3 rounded-full bg-amber-500/80"></div>
                            <div class="w-3 h-3 rounded-full bg-green-500/80"></div>
                        </div>
                        <span class="text-xs font-mono text-slate-400 font-semibold tracking-wider">admin@<x-ui.ip-link :ip="$router->ip_address" /></span>
                    </div>
                </div>
                
                <div class="flex-1 overflow-y-auto p-4 font-mono text-[13px] text-slate-300 leading-relaxed bg-[#0a0f18] custom-scrollbar" id="terminal-output">
                    <div class="mb-4 text-emerald-400/90 font-semibold">
                        # RouterOS Web Terminal<br>
                        # Terkoneksi via API ke {{ $router->name }}
                    </div>
                    
                    @foreach($terminalOutput as $output)
                        @if($output['type'] === 'input')
                            <div class="flex items-start gap-2 mb-1">
                                <span class="text-blue-400 select-none">] ></span>
                                <span class="break-all text-white font-semibold">{{ str_replace('> ', '', $output['text']) }}</span>
                            </div>
                        @elseif($output['type'] === 'error')
                            <div class="mb-3 text-red-400 whitespace-pre-wrap pl-5">{{ $output['text'] }}</div>
                        @else
                            <div class="mb-3 text-slate-300 whitespace-pre-wrap pl-5">{{ $output['text'] }}</div>
                        @endif
                    @endforeach
                    
                    @if($isTerminalRunning)
                        <div class="flex items-start gap-2 mb-1 animate-pulse">
                            <span class="text-blue-400">] ></span>
                            <span class="text-slate-500 dark:text-slate-400">Menjalankan perintah...</span>
                        </div>
                    @endif
                </div>

                <div class="p-3 bg-black/40 border-t border-slate-800">
                    <form wire:submit.prevent="executeTerminalCommand" class="flex items-center gap-2">
                        <span class="text-blue-400 font-mono pl-2 font-bold select-none">] ></span>
                        <input type="text" wire:model="terminalInput" 
                               class="flex-1 bg-transparent border-none text-white font-mono text-[13px] focus:ring-0 px-2 py-1 placeholder-slate-600 dark:bg-slate-900 dark:text-slate-100" 
                               placeholder="Ketik perintah (contoh: /ip/address/print) lalu tekan Enter..."
                               autocomplete="off"
                               autofocus
                               @if($isTerminalRunning) disabled @endif>
                    </form>
                </div>
            </div>
            <script>
                document.addEventListener('livewire:initialized', () => {
                    Livewire.hook('morph.updated', (el, component) => {
                        const term = document.getElementById('terminal-output');
                        if (term) term.scrollTop = term.scrollHeight;
                    });
                });
            </script>

        @elseif($activeTab === 'dhcp')
            <div class="space-y-6" x-data="{ subTab: 'leases' }">
                <!-- Sub Tab Navigation: Leases vs Servers -->
                <div class="flex gap-4 border-b border-slate-200 dark:border-slate-700 mb-2">
                    <button @click="subTab = 'leases'" 
                            :class="subTab === 'leases' ? 'border-blue-600 text-blue-600 dark:text-blue-400 font-bold' : 'border-transparent text-slate-500 dark:text-slate-400 font-medium hover:text-slate-700 dark:hover:text-slate-300'" 
                            class="px-4 py-3 border-b-2 text-sm transition-colors flex items-center gap-2 cursor-pointer">
                        <span class="material-symbols-outlined notranslate text-[18px]" translate="no">list_alt</span>
                        DHCP Leases
                        <span class="ml-1 px-2 py-0.5 text-xs rounded-full bg-blue-100 dark:bg-blue-900/40 text-blue-700 dark:text-blue-300 font-semibold">{{ count($dhcpLeases ?? []) }}</span>
                    </button>
                    <button @click="subTab = 'servers'" 
                            :class="subTab === 'servers' ? 'border-blue-600 text-blue-600 dark:text-blue-400 font-bold' : 'border-transparent text-slate-500 dark:text-slate-400 font-medium hover:text-slate-700 dark:hover:text-slate-300'" 
                            class="px-4 py-3 border-b-2 text-sm transition-colors flex items-center gap-2 cursor-pointer">
                        <span class="material-symbols-outlined notranslate text-[18px]" translate="no">lan</span>
                        DHCP Servers
                        <span class="ml-1 px-2 py-0.5 text-xs rounded-full bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-semibold">{{ count($dhcpServers ?? []) }}</span>
                    </button>
                </div>

                <!-- Sub-tab 1: DHCP Leases -->
                <div x-show="subTab === 'leases'">
                <!-- DHCP Leases -->
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                    <div class="p-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/50">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-3">
                            <div class="flex items-center gap-2">
                                <span class="material-symbols-outlined notranslate text-blue-500 text-[22px]" translate="no">list_alt</span>
                                <div>
                                    <h3 class="font-bold text-slate-900 dark:text-white">DHCP Leases</h3>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">Daftar alokasi IP Address yang sedang aktif pada DHCP Server router</p>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                @if(!empty($dhcpSearchIp) || !empty($dhcpSearchMac) || !empty($dhcpFilterServer) || !empty($searchDhcp))
                                    <button type="button" wire:click="resetDhcpFilters" class="px-3 py-1.5 text-xs font-semibold text-rose-600 hover:text-rose-700 dark:text-rose-400 bg-rose-50 dark:bg-rose-950/40 hover:bg-rose-100 rounded-lg transition-colors flex items-center gap-1 cursor-pointer">
                                        <span class="material-symbols-outlined text-[16px] notranslate" translate="no">close</span>
                                        Reset Filter
                                    </button>
                                @endif
                                @php
                                    $filteredDhcpLeases = collect($dhcpLeases ?? [])->filter(function($lease) use ($dhcpSearchIp, $dhcpSearchMac, $dhcpFilterServer, $searchDhcp) {
                                        if (!empty($dhcpFilterServer) && ($lease['server'] ?? '') !== $dhcpFilterServer) {
                                            return false;
                                        }
                                        if (!empty(trim($dhcpSearchIp))) {
                                            $ip = $lease['address'] ?? '';
                                            if (stripos($ip, trim($dhcpSearchIp)) === false) {
                                                return false;
                                            }
                                        }
                                        if (!empty(trim($dhcpSearchMac))) {
                                            $searchMac = str_replace([':', '-', '.'], '', strtolower(trim($dhcpSearchMac)));
                                            $mac = $lease['mac-address'] ?? $lease['mac'] ?? '';
                                            $cleanMac = str_replace([':', '-', '.'], '', strtolower($mac));
                                            if (stripos($mac, trim($dhcpSearchMac)) === false && (!empty($searchMac) && stripos($cleanMac, $searchMac) === false)) {
                                                return false;
                                            }
                                        }
                                        if (!empty(trim($searchDhcp))) {
                                            $q = trim($searchDhcp);
                                            $cleanQ = str_replace([':', '-', '.'], '', strtolower($q));
                                            $mac = $lease['mac-address'] ?? '';
                                            $cleanMac = str_replace([':', '-', '.'], '', strtolower($mac));
                                            $matches = stripos($lease['address'] ?? '', $q) !== false
                                                || stripos($mac, $q) !== false
                                                || (!empty($cleanQ) && stripos($cleanMac, $cleanQ) !== false)
                                                || stripos($lease['server'] ?? '', $q) !== false
                                                || stripos($lease['host-name'] ?? '', $q) !== false
                                                || stripos($lease['comment'] ?? '', $q) !== false;
                                            if (!$matches) {
                                                return false;
                                            }
                                        }
                                        return true;
                                    })->values()->all();
                                @endphp
                                <span class="text-xs font-bold bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 px-3 py-1.5 rounded-lg border border-blue-200 dark:border-blue-800/60">
                                    {{ count($filteredDhcpLeases) }} / {{ count($dhcpLeases ?? []) }} Leases
                                </span>
                            </div>
                        </div>

                        <!-- Baris Filter MAC, IP Address, DHCP Server, & Pencarian -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5 pt-2">
                            <!-- Filter IP Address -->
                            <div class="relative">
                                <span class="material-symbols-outlined notranslate absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px]" translate="no">hub</span>
                                <input type="text" wire:model.live.debounce.300ms="dhcpSearchIp" placeholder="Filter IP Address..." class="w-full pl-9 pr-3 py-2 border border-slate-200 dark:border-slate-600 rounded-lg text-xs font-mono bg-white dark:bg-slate-900 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-500 outline-none">
                            </div>

                            <!-- Filter MAC Address -->
                            <div class="relative">
                                <span class="material-symbols-outlined notranslate absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px]" translate="no">fingerprint</span>
                                <input type="text" wire:model.live.debounce.300ms="dhcpSearchMac" placeholder="Filter MAC Address..." class="w-full pl-9 pr-3 py-2 border border-slate-200 dark:border-slate-600 rounded-lg text-xs font-mono bg-white dark:bg-slate-900 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-500 outline-none">
                            </div>

                            <!-- Filter DHCP Server -->
                            <div class="relative">
                                <span class="material-symbols-outlined notranslate absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px]" translate="no">dns</span>
                                <select wire:model.live="dhcpFilterServer" class="w-full pl-9 pr-8 py-2 border border-slate-200 dark:border-slate-600 rounded-lg text-xs font-medium bg-white dark:bg-slate-900 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-500 outline-none appearance-none cursor-pointer">
                                    <option value="">Semua DHCP Server</option>
                                    @php
                                        $serverOptions = collect($dhcpServers ?? [])->pluck('name')->filter()->unique()->values();
                                        if ($serverOptions->isEmpty()) {
                                            $serverOptions = collect($dhcpLeases ?? [])->pluck('server')->filter()->unique()->values();
                                        }
                                    @endphp
                                    @foreach($serverOptions as $srvName)
                                        <option value="{{ $srvName }}">{{ $srvName }}</option>
                                    @endforeach
                                </select>
                                <span class="material-symbols-outlined notranslate absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-[16px] pointer-events-none" translate="no">expand_more</span>
                            </div>

                            <!-- Pencarian Cepat -->
                            <div class="relative">
                                <span class="material-symbols-outlined notranslate absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px]" translate="no">search</span>
                                <input type="text" wire:model.live.debounce.300ms="searchDhcp" placeholder="Cari hostname / note..." class="w-full pl-9 pr-3 py-2 border border-slate-200 dark:border-slate-600 rounded-lg text-xs bg-white dark:bg-slate-900 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-500 outline-none">
                            </div>
                        </div>
                    </div>

                    <div class="overflow-x-auto relative">
                        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                            <thead class="bg-slate-50 dark:bg-slate-800/80">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Address / Hostname</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">MAC Address</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">DHCP Server</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Status</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Tipe</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Expires / Sisa Waktu</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-slate-900 divide-y divide-slate-200 dark:divide-slate-800">
                                @forelse($filteredDhcpLeases as $lease)
                                    <tr class="hover:bg-slate-50 dark:bg-slate-900/50 transition-colors">
                                        <td class="px-6 py-3">
                                            <div class="font-mono text-[13px] font-bold text-slate-900 dark:text-slate-100">
                                                <x-ui.ip-link :ip="$lease['address'] ?? null" />
                                            </div>
                                            @if(!empty($lease['host-name']))
                                                <div class="text-[11px] text-slate-500 dark:text-slate-400 flex items-center gap-1 mt-0.5">
                                                    <span class="material-symbols-outlined text-[13px] text-slate-400 notranslate" translate="no">devices</span>
                                                    <span>{{ $lease['host-name'] }}</span>
                                                </div>
                                            @endif
                                            @if(!empty($lease['comment']))
                                                <div class="text-[10px] text-slate-400 italic">{{ $lease['comment'] }}</div>
                                            @endif
                                        </td>
                                        <td class="px-6 py-3 text-slate-700 dark:text-slate-300 font-mono text-[13px] font-medium">{{ $lease['mac-address'] ?? '-' }}</td>
                                        <td class="px-6 py-3">
                                            <span class="px-2.5 py-1 rounded-md text-xs font-medium bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                                                {{ $lease['server'] ?? '-' }}
                                            </span>
                                        </td>
                                        <td class="px-6 py-3">
                                            @php
                                                $status = strtolower((string)($lease['status'] ?? ''));
                                            @endphp
                                            <span class="px-2.5 py-1 inline-flex text-xs font-semibold rounded-full {{ $status === 'bound' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800/60' : 'bg-slate-100 text-slate-700 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700' }}">
                                                {{ $lease['status'] ?? '-' }}
                                            </span>
                                        </td>
                                        <td class="px-6 py-3 text-xs">
                                            @if(($lease['dynamic'] ?? 'true') === 'true')
                                                <span class="text-blue-600 dark:text-blue-400 font-semibold">Dynamic</span>
                                            @else
                                                <span class="text-amber-600 dark:text-amber-400 font-semibold">Static</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-3 text-xs text-slate-500 dark:text-slate-400">
                                            {{ $lease['expires-after'] ?? $lease['last-seen'] ?? '-' }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="px-6 py-12 text-center text-slate-500 dark:text-slate-400">
                                            <div class="inline-flex items-center justify-center w-12 h-12 rounded-full bg-slate-100 dark:bg-slate-800 mb-3">
                                                <span class="material-symbols-outlined text-slate-400 notranslate" translate="no">search_off</span>
                                            </div>
                                            <p class="text-sm font-medium">Tidak ada data DHCP Leases yang cocok.</p>
                                            @if(!empty($dhcpSearchIp) || !empty($dhcpSearchMac) || !empty($dhcpFilterServer) || !empty($searchDhcp))
                                                <button type="button" wire:click="resetDhcpFilters" class="mt-2 text-xs text-blue-600 hover:underline cursor-pointer font-bold">
                                                    Reset semua filter
                                                </button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                </div>

                <!-- Sub-tab 2: DHCP Servers -->
                <div x-show="subTab === 'servers'">
                    <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                        <div class="p-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/50 flex justify-between items-center">
                            <h3 class="font-bold text-slate-900 dark:text-white flex items-center gap-2">
                                <span class="material-symbols-outlined notranslate text-blue-500 text-[20px]" translate="no">lan</span>
                                DHCP Servers
                            </h3>
                            <span class="text-xs font-bold bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 px-3 py-1.5 rounded-lg border border-blue-200 dark:border-blue-800/60">
                                {{ count($dhcpServers ?? []) }} Server
                            </span>
                        </div>
                        <div class="overflow-x-auto relative">
                            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                                <thead class="bg-slate-50 dark:bg-slate-800/80">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Name</th>
                                        <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Interface</th>
                                        <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Address Pool</th>
                                        <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Lease Time</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white dark:bg-slate-900 divide-y divide-slate-200 dark:divide-slate-800">
                                    @forelse($dhcpServers ?? [] as $server)
                                        <tr class="hover:bg-slate-50 dark:bg-slate-900/50">
                                            <td class="px-6 py-3 text-slate-900 dark:text-slate-100 font-bold">{{ $server['name'] ?? '-' }}</td>
                                            <td class="px-6 py-3 text-slate-500 dark:text-slate-400 font-mono text-[13px]">{{ $server['interface'] ?? '-' }}</td>
                                            <td class="px-6 py-3 text-slate-500 dark:text-slate-400 font-mono text-[13px]">{{ $server['address-pool'] ?? '-' }}</td>
                                            <td class="px-6 py-3 text-slate-500 dark:text-slate-400">{{ $server['lease-time'] ?? '-' }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="px-6 py-6 text-center text-slate-500 dark:text-slate-400">Tidak ada DHCP Server.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        @elseif($activeTab === 'firewall')
            <div class="space-y-6" x-data="{ subTab: 'filter' }">
                <div class="flex gap-4 border-b border-slate-200 dark:border-slate-700 mb-2">
                    <button @click="subTab = 'filter'" :class="subTab === 'filter' ? 'border-blue-600 text-blue-600 dark:text-blue-400' : 'border-transparent text-slate-500 dark:text-slate-400'" class="px-4 py-3 border-b-2 font-medium text-sm transition-colors">Filter Rules</button>
                    <button @click="subTab = 'nat'" :class="subTab === 'nat' ? 'border-blue-600 text-blue-600 dark:text-blue-400' : 'border-transparent text-slate-500 dark:text-slate-400'" class="px-4 py-3 border-b-2 font-medium text-sm transition-colors">NAT Rules</button>
                </div>

                <div x-show="subTab === 'filter'" class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                    <div class="overflow-x-auto relative">
                        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                            <thead class="bg-slate-50 dark:bg-slate-800/80">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Action</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Chain</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Protocol</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Dst Port</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Comment</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-slate-900 divide-y divide-slate-200 dark:divide-slate-800">
                                @forelse($firewallFilters ?? [] as $rule)
                                    <tr class="hover:bg-slate-50 dark:bg-slate-900/50">
                                        <td class="px-6 py-3 font-mono text-[13px] {{ ($rule['action'] ?? '') === 'drop' ? 'text-red-500' : 'text-slate-700 dark:text-slate-300' }}">{{ $rule['action'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400">{{ $rule['chain'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400 font-mono">{{ $rule['protocol'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400 font-mono">{{ $rule['dst-port'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400 text-sm">{{ $rule['comment'] ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="px-6 py-6 text-center text-slate-500 dark:text-slate-400">Tidak ada Firewall Filter.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div x-show="subTab === 'nat'" class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                    <div class="overflow-x-auto relative">
                        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                            <thead class="bg-slate-50 dark:bg-slate-800/80">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Action</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Chain</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Src Address</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Out Interface</th>
                                    <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Comment</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-slate-900 divide-y divide-slate-200 dark:divide-slate-800">
                                @forelse($firewallNat ?? [] as $rule)
                                    <tr class="hover:bg-slate-50 dark:bg-slate-900/50">
                                        <td class="px-6 py-3 text-slate-700 dark:text-slate-300 font-mono text-[13px]">{{ $rule['action'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400">{{ $rule['chain'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400 font-mono">{{ $rule['src-address'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400 font-mono">{{ $rule['out-interface'] ?? '-' }}</td>
                                        <td class="px-6 py-3 text-slate-500 dark:text-slate-400 text-sm">{{ $rule['comment'] ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="px-6 py-6 text-center text-slate-500 dark:text-slate-400">Tidak ada NAT Rules.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
            </div>
        </div>
        @elseif($activeTab === 'routing')
            <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                <div class="p-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/50 flex justify-between items-center">
                    <h3 class="font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <span class="material-symbols-outlined notranslate text-emerald-500 text-[20px]" translate="no">route</span>
                        Tabel Routing
                    </h3>
                </div>
                <div class="overflow-x-auto relative">
                    <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
                        <thead class="bg-slate-50 dark:bg-slate-800/80">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Dst Address</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Gateway</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Distance</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Status</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-slate-900 divide-y divide-slate-200 dark:divide-slate-800">
                            @forelse($routes ?? [] as $route)
                                <tr class="hover:bg-slate-50 dark:bg-slate-900/50">
                                    <td class="px-6 py-3 text-slate-900 dark:text-slate-100 font-mono text-[13px] font-bold">{{ $route['dst-address'] ?? '-' }}</td>
                                    <td class="px-6 py-3 text-slate-500 dark:text-slate-400 font-mono text-[13px]">{{ $route['gateway'] ?? '-' }}</td>
                                    <td class="px-6 py-3 text-slate-500 dark:text-slate-400">{{ $route['distance'] ?? '-' }}</td>
                                    <td class="px-6 py-3">
                                        <div class="flex gap-1">
                                            @if(($route['active'] ?? 'false') === 'true')
                                                <span class="px-2 inline-flex text-[10px] font-semibold rounded-full bg-green-100 text-green-800">Active</span>
                                            @endif
                                            @if(($route['dynamic'] ?? 'false') === 'true')
                                                <span class="px-2 inline-flex text-[10px] font-semibold rounded-full bg-blue-100 text-blue-800">Dynamic</span>
                                            @endif
                                            @if(($route['static'] ?? 'false') === 'true')
                                                <span class="px-2 inline-flex text-[10px] font-semibold rounded-full bg-slate-100 text-slate-800">Static</span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-6 py-6 text-center text-slate-500 dark:text-slate-400">Tidak ada Routing Rules.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @elseif($activeTab === 'traffic')
            <div wire:poll.2s="updateTraffic" class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                <div class="p-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/50 flex flex-col sm:flex-row justify-between sm:items-center gap-4">
                    <h3 class="font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <span class="material-symbols-outlined notranslate text-indigo-500 text-[20px]" translate="no">monitoring</span>
                        Live Traffic Graph
                    </h3>
                    <div class="flex items-center gap-4">
                        <div class="flex items-center gap-2 text-xs font-semibold text-emerald-500 animate-pulse">
                            <div class="w-2 h-2 rounded-full bg-emerald-500"></div> Live (2s)
                        </div>
                        <select wire:model.live="selectedTrafficInterface" class="border border-slate-200 dark:border-slate-600 rounded-lg text-sm bg-white dark:bg-slate-900 text-slate-900 dark:text-white focus:ring-2 focus:ring-indigo-500 py-1.5 pl-3 pr-8">
                            <option value="">-- Pilih Interface --</option>
                            @foreach($interfaces ?? [] as $iface)
                                <option value="{{ $iface['name'] }}">{{ $iface['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                
                @if($selectedTrafficInterface)
                    @php
                        if (!function_exists('formatBits')) {
                            function formatBits($bits) {
                                if ($bits >= 1000000000) return number_format($bits / 1000000000, 2) . ' Gbps';
                                if ($bits >= 1000000) return number_format($bits / 1000000, 2) . ' Mbps';
                                if ($bits >= 1000) return number_format($bits / 1000, 2) . ' Kbps';
                                return $bits . ' bps';
                            }
                        }
                        
                        $maxTx = collect($liveTrafficData)->max('tx') ?? 1000000;
                        $maxRx = collect($liveTrafficData)->max('rx') ?? 1000000;
                        $max = max($maxTx, $maxRx, 1000000);
                    @endphp
                    
                    <div class="p-4">
                        <div class="grid grid-cols-2 gap-4 mb-6">
                            <div class="bg-blue-50 dark:bg-blue-900/20 rounded-xl p-4 border border-blue-100 dark:border-blue-800/50">
                                <p class="text-sm font-bold text-blue-600 dark:text-blue-400 mb-1">TX (Upload)</p>
                                <p class="text-2xl font-black text-slate-900 dark:text-white">{{ formatBits($liveTx) }}</p>
                            </div>
                            <div class="bg-green-50 dark:bg-green-900/20 rounded-xl p-4 border border-green-100 dark:border-green-800/50">
                                <p class="text-sm font-bold text-green-600 dark:text-green-400 mb-1">RX (Download)</p>
                                <p class="text-2xl font-black text-slate-900 dark:text-white">{{ formatBits($liveRx) }}</p>
                            </div>
                        </div>
                        
                        <!-- ApexCharts Graph -->
                        <div class="w-full min-h-[280px]" x-data="{ chart: null }" x-init="
                            if (typeof ApexCharts === 'undefined') {
                                let s = document.createElement('script');
                                s.src = 'https://cdn.jsdelivr.net/npm/apexcharts';
                                s.onload = () => window.initRouterChart(chart);
                                document.head.appendChild(s);
                            } else {
                                window.initRouterChart(chart);
                            }
                        " wire:ignore>
                            <div id="routerTrafficChart"></div>
                        </div>
                        
                        <script>
                        window.initRouterChart = function(chartObj) {
                            if (document.querySelector('#routerTrafficChart .apexcharts-canvas')) return;
                            
                            var options = {
                                series: [{ name: 'Upload (TX)', data: [] }, { name: 'Download (RX)', data: [] }],
                                chart: { type: 'area', height: 280, fontFamily: 'inherit', toolbar: { show: false }, animations: { enabled: true, easing: 'linear', dynamicAnimation: { speed: 2000 } }, background: 'transparent' },
                                colors: ['#0ea5e9', '#10b981'],
                                fill: { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: 0.4, opacityTo: 0.05, stops: [0, 90, 100] } },
                                dataLabels: { enabled: false },
                                stroke: { curve: 'smooth', width: 2 },
                                xaxis: { categories: [], axisBorder: { show: false }, axisTicks: { show: false }, labels: { style: { colors: '#94a3b8' } } },
                                yaxis: { labels: { style: { colors: '#94a3b8' }, formatter: function (value) { if (value >= 1000000000) return (value / 1000000000).toFixed(2) + ' Gbps'; if (value >= 1000000) return (value / 1000000).toFixed(2) + ' Mbps'; if (value >= 1000) return (value / 1000).toFixed(2) + ' Kbps'; return Math.round(value) + ' bps'; } }, min: 0 },
                                grid: { borderColor: 'rgba(148, 163, 184, 0.1)' },
                                theme: { mode: (document.documentElement.classList.contains('dark')) ? 'dark' : 'light' }
                            };
                            
                            window.myRouterChart = new ApexCharts(document.getElementById("routerTrafficChart"), options);
                            window.myRouterChart.render();
                            
                            window.addEventListener('trafficUpdated', (e) => {
                                let detail = e.detail;
                                if(Array.isArray(detail)) detail = detail[0];
                                
                                if(window.myRouterChart) {
                                    window.myRouterChart.updateSeries([
                                        { name: 'Upload (TX)', data: detail.tx },
                                        { name: 'Download (RX)', data: detail.rx }
                                    ]);
                                    window.myRouterChart.updateOptions({ xaxis: { categories: detail.time } });
                                }
                            });
                        };
                        </script>
                        
                    </div>
                @else
                    <div class="p-12 text-center text-slate-500 dark:text-slate-400">
                        <span class="material-symbols-outlined notranslate text-[48px] mb-4 opacity-50" translate="no">monitoring</span>
                        <p>Silakan pilih interface untuk mulai memonitor traffic.</p>
                    </div>
                @endif
            </div>


        @endif
    </div>

    @if($showProvisioningModal)
    <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <div class="fixed inset-0 bg-slate-900 bg-opacity-75 transition-opacity backdrop-blur-sm" aria-hidden="true" wire:click="closeProvisioningModal"></div>
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
            <div class="inline-block align-bottom bg-white dark:bg-slate-800 rounded-2xl text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-2xl sm:w-full border border-slate-200 dark:border-slate-700">
                <div class="px-6 py-5 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 flex justify-between items-center">
                    <h3 class="text-lg leading-6 font-bold text-slate-900 dark:text-white flex items-center gap-2" id="modal-title">
                        <span class="material-symbols-outlined notranslate text-indigo-500" translate="no">terminal</span>
                        Skrip Auto Config Mikrotik
                    </h3>
                    <button wire:click="closeProvisioningModal" class="text-slate-400 hover:text-slate-500 focus:outline-none">
                        <span class="material-symbols-outlined notranslate" translate="no">close</span>
                    </button>
                </div>
                <div class="p-4 space-y-4">
                    @include('livewire.isp.router.partials.provisioning-options')
                    <!-- Tab Selector -->
                    <div class="flex items-center gap-2 border-b border-slate-200 dark:border-slate-700 pb-2">
                        <button type="button" wire:click="$set('modalTab', 'oneline')" class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition-colors cursor-pointer {{ $modalTab === 'oneline' ? 'bg-indigo-600 text-white shadow-sm' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200' }}">
                            1. One-Line Fetch &amp; Import
                        </button>
                        <button type="button" wire:click="$set('modalTab', 'manual')" class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition-colors cursor-pointer {{ $modalTab === 'manual' ? 'bg-indigo-600 text-white shadow-sm' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200' }}">
                            2. Skrip Manual (Terminal WinBox)
                        </button>
                    </div>

                    @if($modalTab === 'oneline')
                    <div class="space-y-3">
                        <p class="text-xs text-slate-600 dark:text-slate-400 leading-relaxed">
                            Jalankan perintah ini di WinBox &gt; <strong>New Terminal</strong> pada router MikroTik Anda. Skrip ini akan secara otomatis mengunduh konfigurasi API dan Radius dari dsBilling dan menerapkannya ke router.
                        </p>
                        <div class="p-3 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 rounded-xl">
                            <p class="text-xs text-amber-700 dark:text-amber-400 font-medium flex items-center gap-1.5">
                                <span class="material-symbols-outlined notranslate text-[16px]" translate="no">warning</span>
                                Token ini hanya berlaku 1 kali dan kedaluwarsa dalam {{ $provisioningExpires }}.
                            </p>
                        </div>
                        <div class="relative bg-slate-950 rounded-xl p-4 border border-slate-800 shadow-inner group">
                            <div class="flex items-center gap-2 mb-2 border-b border-slate-800 pb-2">
                                <div class="w-2.5 h-2.5 rounded-full bg-rose-500"></div>
                                <div class="w-2.5 h-2.5 rounded-full bg-amber-500"></div>
                                <div class="w-2.5 h-2.5 rounded-full bg-emerald-500"></div>
                                <span class="text-slate-400 text-[11px] font-mono ml-2">RouterOS Terminal (One-Liner)</span>
                            </div>
                            <code id="oneLineCodeShow" class="text-emerald-400 text-xs font-mono break-all whitespace-pre-wrap select-all">{{ $provisioningOneLiner ?: \App\Services\Provisioning\RouterProvisioningScriptGenerator::buildOneLineFetchCommand(url('/api/v1/provision/router'), (string) $provisioningToken) }}</code>
                            
                            <div x-data="{ copied: false }" class="absolute top-3 right-3 opacity-90 group-hover:opacity-100 transition-opacity">
                                <button type="button" 
                                        @click="window.copyToClipboard(document.getElementById('oneLineCodeShow').innerText, 'Perintah provisioning berhasil disalin!'); copied = true; setTimeout(() => copied = false, 2500)" 
                                        :class="copied ? 'bg-emerald-600 text-white border-emerald-500' : 'bg-slate-800 hover:bg-slate-700 text-slate-200 border-slate-700'"
                                        class="px-3 py-1.5 border rounded-lg text-xs font-semibold flex items-center gap-1.5 shadow-sm cursor-pointer transition-all duration-200" title="Salin Perintah">
                                    <template x-if="!copied">
                                        <span class="flex items-center gap-1.5">
                                            <span class="material-symbols-outlined notranslate text-[16px]" translate="no">content_copy</span>
                                            Salin Perintah
                                        </span>
                                    </template>
                                    <template x-if="copied">
                                        <span class="flex items-center gap-1.5">
                                            <span class="material-symbols-outlined notranslate text-[16px]" translate="no">check</span>
                                            Tersalin!
                                        </span>
                                    </template>
                                </button>
                            </div>
                        </div>
                    </div>
                    @else
                    <div class="space-y-3">
                        <p class="text-xs text-slate-600 dark:text-slate-400 leading-relaxed">
                            Gunakan skrip manual di bawah jika router Anda belum memiliki akses internet atau DNS. Salin dan tempel langsung seluruh baris perintah berikut ke WinBox &gt; <strong>New Terminal</strong>.
                        </p>
                        <div class="relative bg-slate-950 rounded-xl p-4 border border-slate-800 shadow-inner group">
                            <div class="flex items-center justify-between text-[11px] text-slate-400 border-b border-slate-800 pb-2 mb-2">
                                <span>Perintah Terminal WinBox:</span>
                                <span class="text-indigo-400 font-semibold">{{ $router->name }}</span>
                            </div>
                            <pre id="scriptCodeShow" class="text-emerald-400 text-xs font-mono whitespace-pre-wrap select-all overflow-x-auto max-h-60 leading-relaxed">{{ $provisioningRawScript }}</pre>
                            
                            <div x-data="{ copied: false }" class="absolute top-3 right-3 opacity-90 group-hover:opacity-100 transition-opacity">
                                <button type="button" 
                                        @click="window.copyToClipboard(document.getElementById('scriptCodeShow').innerText, 'Skrip manual berhasil disalin!'); copied = true; setTimeout(() => copied = false, 2500)" 
                                        :class="copied ? 'bg-emerald-600 text-white border-emerald-500' : 'bg-slate-800 hover:bg-slate-700 text-slate-200 border-slate-700'"
                                        class="px-3 py-1.5 border rounded-lg text-xs font-semibold flex items-center gap-1.5 shadow-sm cursor-pointer transition-all duration-200">
                                    <template x-if="!copied">
                                        <span class="flex items-center gap-1.5">
                                            <span class="material-symbols-outlined notranslate text-[16px]" translate="no">content_copy</span>
                                            Salin Skrip
                                        </span>
                                    </template>
                                    <template x-if="copied">
                                        <span class="flex items-center gap-1.5">
                                            <span class="material-symbols-outlined notranslate text-[16px]" translate="no">check</span>
                                            Tersalin!
                                        </span>
                                    </template>
                                </button>
                            </div>
                        </div>
                    </div>
                    @endif
                </div>
                <div class="px-6 py-4 border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 flex justify-end">
                    <button type="button" wire:click="closeProvisioningModal" class="inline-flex justify-center px-4 py-2 text-sm font-medium text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-700 border border-slate-300 dark:border-slate-600 rounded-lg shadow-sm hover:bg-slate-50 dark:hover:bg-slate-600 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition-colors">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>












