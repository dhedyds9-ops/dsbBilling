@section('page_title')
    <a href="{{ route('reseller-portal.customers.index') }}" class="flex items-center text-slate-500 hover:text-slate-800 dark:text-slate-200 dark:hover:text-slate-100 transition-colors mr-2">
        <span class="material-symbols-outlined notranslate" translate="no">arrow_back</span>
    </a>
    <div class="w-8 h-8 rounded-full bg-indigo-100 dark:bg-indigo-900/50 flex items-center justify-center text-indigo-600 dark:text-indigo-400 font-bold text-sm mr-2">
        {{ substr($customer->name ?? 'U', 0, 1) }}
    </div>
    <span class="text-lg">Detail Pelanggan</span>
@endsection

<div class="space-y-6 pb-10 min-w-0 max-w-full overflow-x-hidden">
    {{-- Leaflet Dependencies --}}
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    @php
        $customerId = $customer->display_id;
    @endphp

    {{-- Header Content (Responsif Mobile) --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 min-w-0">
        <div class="min-w-0 flex-1">
            <h1 class="text-xl sm:text-2xl font-black text-slate-800 dark:text-slate-100 truncate">{{ $customer->name }}</h1>
            <div class="flex flex-wrap items-center gap-2 mt-1.5 text-xs sm:text-sm text-slate-500 dark:text-slate-400">
                <span class="font-mono text-xs font-semibold text-indigo-600 dark:text-indigo-400 bg-indigo-50 dark:bg-indigo-900/40 px-2 py-0.5 rounded">{{ $customerId }}</span>
                <span class="px-2 py-0.5 font-semibold rounded-md text-xs
                    @if($customer->status === 'active') bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-400
                    @elseif($customer->status === 'inactive') bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400
                    @else bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-400
                    @endif
                ">
                    {{ ucfirst($customer->status) }}
                </span>
                @if($customer->email)
                    <span class="truncate max-w-[180px]">{{ $customer->email }}</span>
                @endif
                <span class="font-mono text-xs">{{ $customer->phone ?? '-' }}</span>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
            <button wire:click="openCashRenewModal" type="button" class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-sm font-semibold shadow-sm transition-all cursor-pointer">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">payments</span>
                Perpanjang / Bayar Cash
            </button>
            <button wire:click="openEditModal" class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 rounded-xl text-sm font-semibold shadow-sm hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-700 transition-all cursor-pointer">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">edit</span>
                Edit Profil
            </button>
        </div>
    </div>

    {{-- KPI Cards --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        {{-- Paket --}}
        <div class="relative overflow-x-auto rounded-xl border border-indigo-200 dark:border-indigo-800/60 shadow-md bg-gradient-to-br from-indigo-50 to-white dark:from-indigo-950/50 dark:to-slate-800 group hover:shadow-lg transition-all">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-indigo-500 to-blue-400 rounded-t-xl"></div>
            <div class="absolute top-3 right-3 opacity-10 text-indigo-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:56px">wifi</span>
            </div>
            <div class="p-4 pt-5">
                <h3 class="text-xs font-bold text-indigo-500 dark:text-indigo-400 uppercase tracking-widest mb-2">Paket</h3>
                <div class="text-xl font-black text-indigo-700 dark:text-indigo-300 mb-1 leading-tight">
                    {{ $customer->customerServices->first()?->serviceProfile?->name ?? $customer->customerServices->first()?->service?->name ?? 'Belum ada paket' }}
                </div>
                @if($customer->customerServices->first()?->serviceProfile)
                    <div class="text-xs text-slate-500 dark:text-slate-400">
                         {{ $customer->customerServices->first()->serviceProfile->download_speed }} Mbps &nbsp; {{ $customer->customerServices->first()->serviceProfile->upload_speed }} Mbps
                    </div>
                @else
                    <div class="text-xs text-slate-500 dark:text-slate-400">-</div>
                @endif
            </div>
        </div>

        {{-- Tagihan Belum Dibayar / Status Tagihan --}}
        <div class="relative overflow-x-auto rounded-xl border {{ $unpaidBill > 0 ? 'border-rose-200 dark:border-rose-800/60 bg-gradient-to-br from-rose-50 to-white dark:from-rose-950/50 dark:to-slate-800' : 'border-emerald-200 dark:border-emerald-800/60 bg-gradient-to-br from-emerald-50 to-white dark:from-emerald-950/50 dark:to-slate-800' }} shadow-md group hover:shadow-lg transition-all">
            <div class="absolute top-0 left-0 right-0 h-1 {{ $unpaidBill > 0 ? 'bg-gradient-to-r from-rose-500 to-red-400' : 'bg-gradient-to-r from-emerald-500 to-teal-400' }} rounded-t-xl"></div>
            <div class="absolute top-3 right-3 opacity-10 {{ $unpaidBill > 0 ? 'text-rose-400' : 'text-emerald-400' }} group-hover:opacity-20 group-hover:scale-110 transition-all">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:56px">receipt_long</span>
            </div>
            <div class="p-4 pt-5">
                <h3 class="text-xs font-bold {{ $unpaidBill > 0 ? 'text-rose-500 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }} uppercase tracking-widest mb-2">
                    {{ $unpaidBill > 0 ? 'Tagihan Belum Lunas' : 'Status Tagihan' }}
                </h3>
                <div class="text-2xl font-black {{ $unpaidBill > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-emerald-700 dark:text-emerald-300' }} mb-1">
                    {{ $unpaidBill > 0 ? 'Rp ' . number_format($unpaidBill, 0, ',', '.') : 'Lunas' }}
                </div>
                <div class="text-xs text-slate-500 dark:text-slate-400">
                    {{ $unpaidBill > 0 ? 'Jatuh tempo: ' : 'Jatuh tempo berikutnya: ' }}{{ $earliestDueDate ? $earliestDueDate->format('d/m/Y') : '-' }}
                </div>
            </div>
        </div>

        {{-- Status Layanan --}}
        @php
            $firstServiceStatus = strtolower($customer->customerServices->first()?->status ?? 'inactive');
            $isSvcSuspended = in_array($firstServiceStatus, ['suspended', 'suspend']);
            $isSvcActive = $firstServiceStatus === 'active';
        @endphp
        <div class="relative overflow-x-auto rounded-xl border {{ $isSvcSuspended ? 'border-rose-200 dark:border-rose-800/60 bg-gradient-to-br from-rose-50 to-white dark:from-rose-950/50 dark:to-slate-800' : ($isSvcActive ? 'border-emerald-200 dark:border-emerald-800/60 bg-gradient-to-br from-emerald-50 to-white dark:from-emerald-950/50 dark:to-slate-800' : 'border-slate-200 dark:border-slate-700 bg-gradient-to-br from-slate-50 to-white dark:from-slate-900 dark:to-slate-800') }} shadow-md group hover:shadow-lg transition-all">
            <div class="absolute top-0 left-0 right-0 h-1 {{ $isSvcSuspended ? 'bg-gradient-to-r from-rose-500 to-red-400' : ($isSvcActive ? 'bg-gradient-to-r from-emerald-500 to-teal-400' : 'bg-slate-400') }} rounded-t-xl"></div>
            <div class="absolute top-3 right-3 opacity-10 {{ $isSvcSuspended ? 'text-rose-400' : ($isSvcActive ? 'text-emerald-400' : 'text-slate-400') }} group-hover:opacity-20 group-hover:scale-110 transition-all">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:56px">{{ $isSvcSuspended ? 'block' : ($isSvcActive ? 'check_circle' : 'pending') }}</span>
            </div>
            <div class="p-4 pt-5">
                <h3 class="text-xs font-bold {{ $isSvcSuspended ? 'text-rose-600 dark:text-rose-400' : ($isSvcActive ? 'text-emerald-500 dark:text-emerald-400' : 'text-slate-500') }} uppercase tracking-widest mb-2">Status Layanan</h3>
                <div class="text-2xl font-black {{ $isSvcSuspended ? 'text-rose-700 dark:text-rose-300' : ($isSvcActive ? 'text-emerald-700 dark:text-emerald-300' : 'text-slate-700 dark:text-slate-300') }} mb-1">
                    {{ ucfirst($customer->customerServices->first()?->status ?? 'inactive') }}
                </div>
                <div class="text-xs text-slate-500 dark:text-slate-400">{{ $isSvcSuspended ? 'layanan ditangguhkan (isolir)' : ($isSvcActive ? 'layanan utama aktif' : 'layanan nonaktif') }}</div>
            </div>
        </div>

        {{-- Jumlah Layanan --}}
        <div class="relative overflow-x-auto rounded-xl border border-sky-200 dark:border-sky-800/60 shadow-md bg-gradient-to-br from-sky-50 to-white dark:from-sky-950/50 dark:to-slate-800 group hover:shadow-lg transition-all">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-sky-500 to-cyan-400 rounded-t-xl"></div>
            <div class="absolute top-3 right-3 opacity-10 text-sky-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:56px">dns</span>
            </div>
            <div class="p-4 pt-5">
                <h3 class="text-xs font-bold text-sky-500 dark:text-sky-400 uppercase tracking-widest mb-2">Jumlah Layanan</h3>
                <div class="text-2xl font-black text-sky-700 dark:text-sky-300 mb-1">{{ $customer->customerServices->count() }}</div>
                <div class="text-xs text-slate-500 dark:text-slate-400">total koneksi terdaftar</div>
            </div>
        </div>
    </div>

    {{-- Tabs Navigation --}}
    <div class="-mx-4 px-4 sm:mx-0 sm:px-0 border-b border-slate-200 dark:border-slate-700 overflow-x-auto">
        <nav class="flex gap-1 whitespace-nowrap" aria-label="Tabs">
            @foreach([
                ['tab' => 'profile',       'label' => 'Profil & Lokasi',       'icon' => 'person'],
                ['tab' => 'finance',       'label' => 'Keuangan & Tagihan',    'icon' => 'payments'],
                ['tab' => 'device',        'label' => 'Perangkat & Jaringan',  'icon' => 'router'],
                ['tab' => 'support',       'label' => 'Support & Teknis',      'icon' => 'engineering'],
                ['tab' => 'history',       'label' => 'Riwayat & Log',         'icon' => 'history'],
            ] as $t)
            <button wire:click="setActiveTab('{{ $t['tab'] }}')"
                    class="inline-flex items-center gap-1.5 px-4 py-3 text-sm font-medium border-b-2 transition-colors whitespace-nowrap
                        @if($activeTab === $t['tab']) border-indigo-500 text-indigo-600 dark:text-indigo-400
                        @else border-transparent text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:text-slate-300 dark:hover:text-slate-300 hover:border-slate-300 dark:border-slate-600
                        @endif">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">{{ $t['icon'] }}</span>
                {{ $t['label'] }}
            </button>
            @endforeach
        </nav>
    </div>

    {{-- Tab Content --}}
    <div class="mt-2">

                {{-- ============ PROFILE & LOKASI TAB ============ --}}
        @if($activeTab === 'profile')
        <div class="space-y-6">
            {{-- Profile Content (Top) --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <x-base.card>
                <x-slot name="header">
                    <h3 class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                        <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:20px">person</span>
                        Informasi Pribadi
                    </h3>
                </x-slot>
                <div class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Customer ID</label>
                        <p class="text-slate-900 dark:text-slate-100 font-mono font-bold text-lg text-indigo-600 dark:text-indigo-400">{{ $customerId }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Nama Lengkap</label>
                        <p class="text-slate-900 dark:text-slate-100 font-semibold">{{ $customer->name }}</p>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Email</label>
                            <p class="text-slate-900 dark:text-slate-100">{{ $customer->email ?? '-' }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">WhatsApp / Telepon</label>
                            <p class="text-slate-900 dark:text-slate-100">{{ $customer->phone ?? '-' }}</p>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Alamat</label>
                        <p class="text-slate-900 dark:text-slate-100">{{ $customer->address ?? '-' }}</p>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Terdaftar Sejak</label>
                            <p class="text-slate-900 dark:text-slate-100">{{ $customer->created_at?->format('d/m/Y') ?? '-' }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Reseller / Owner</label>
                            <p class="text-slate-900 dark:text-slate-100">{{ $customer->reseller?->name ?? 'Default' }}</p>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Status Akun</label>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-sm font-semibold
                            @if($customer->status === 'active') bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-400
                            @elseif($customer->status === 'inactive') bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400
                            @else bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-400
                            @endif">
                            <span class="w-1.5 h-1.5 rounded-full {{ $customer->status === 'active' ? 'bg-emerald-500 animate-pulse' : 'bg-slate-400' }}"></span>
                            {{ ucfirst($customer->status) }}
                        </span>
                    </div>
                </div>
            </x-base.card>

            <x-base.card>
                <x-slot name="header">
                    <h3 class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                        <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:20px">wifi</span>
                        Informasi Layanan
                    </h3>
                </x-slot>
                <div class="space-y-4">
                    @forelse($customer->customerServices as $service)
                    <div class="border border-slate-200 dark:border-slate-700 rounded-lg p-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">Paket Internet</label>
                                <p class="text-slate-900 dark:text-slate-100 font-bold">{{ $service->serviceProfile?->name ?? $service->service?->name ?? 'N/A' }}</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="px-2.5 py-1 rounded-lg text-xs font-semibold
                                    @if($service->status === 'active') bg-emerald-100 dark:bg-emerald-900/50 text-emerald-700
                                    @elseif($service->status === 'suspended') bg-red-100 dark:bg-red-900/50 text-red-600
                                    @else bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400
                                    @endif">
                                    {{ ucfirst($service->status) }}
                                </span>
                                <button wire:click="openEditServiceModal({{ $service->id }})" class="p-1 text-slate-400 hover:text-indigo-600 transition-colors" title="Ganti Layanan / Paket">
                                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">settings</span>
                                </button>
                            </div>
                        </div>

                        <div class="bg-slate-50 dark:bg-slate-900/50 p-3 rounded-lg flex items-center gap-8">
                            <div>
                                <span class="block text-xs text-slate-500 dark:text-slate-400 mb-0.5">Username</span>
                                <div class="flex items-center gap-2">
                                    <span class="font-mono font-semibold text-slate-900 dark:text-slate-100">{{ $service->username ?? '-' }}</span>
                                    <button onclick="window.copyToClipboard('{{ $service->username }}', 'Username tersalin!')" class="text-slate-400 hover:text-indigo-600 transition-colors" title="Copy Username">
                                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">content_copy</span>
                                    </button>
                                </div>
                            </div>
                            <div>
                                <span class="block text-xs text-slate-500 dark:text-slate-400 mb-0.5">Password</span>
                                <div class="flex items-center gap-2">
                                    <span class="font-mono font-semibold text-slate-900 dark:text-slate-100">{{ $service->password ?? '-' }}</span>
                                    <button onclick="window.copyToClipboard('{{ $service->password }}', 'Password tersalin!')" class="text-slate-400 hover:text-indigo-600 transition-colors" title="Copy Password">
                                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">content_copy</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        @if($service->serviceProfile)
                        <div class="grid grid-cols-2 gap-3 text-sm">
                            <div>
                                <label class="block text-xs text-slate-500 dark:text-slate-400 mb-0.5">Download</label>
                                <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $service->serviceProfile->download_speed }} Mbps</span>
                            </div>
                            <div>
                                <label class="block text-xs text-slate-500 dark:text-slate-400 mb-0.5">Upload</label>
                                <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $service->serviceProfile->upload_speed }} Mbps</span>
                            </div>
                            <div>
                                <label class="block text-xs text-slate-500 dark:text-slate-400 mb-0.5">Harga Paket</label>
                                <span class="font-semibold text-slate-800 dark:text-slate-200">Rp {{ number_format($service->serviceProfile->price ?? 0, 0, ',', '.') }}</span>
                            </div>
                            <div>
                                <label class="block text-xs text-slate-500 dark:text-slate-400 mb-0.5">Tgl Aktivasi</label>
                                <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $service->activated_at?->format('d/m/Y') ?? '-' }}</span>
                            </div>
                        </div>
                        @endif
                    </div>
                    @empty
                    <div class="text-center py-8 text-slate-400">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:40px">wifi_off</span>
                        <p class="mt-2 text-sm">Belum ada layanan terdaftar</p>
                    </div>
                    @endforelse
                </div>
            </x-base.card>
        </div>

            {{-- Contract & GIS Side by Side --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="space-y-6">
                    <x-base.card :padding="false">
            <x-slot name="header">
                <h3 class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:20px">description</span>
                    Kontrak Layanan
                </h3>
            </x-slot>
            @if($customer->contracts->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            <th class="px-6 py-3 text-left font-semibold">Nomor Kontrak</th>
                            <th class="px-6 py-3 text-left font-semibold">Tanggal Mulai</th>
                            <th class="px-6 py-3 text-left font-semibold">Tanggal Berakhir</th>
                            <th class="px-6 py-3 text-left font-semibold">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @foreach($customer->contracts as $contract)
                        <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50">
                            <td class="px-6 py-4 font-mono font-semibold text-slate-900 dark:text-slate-100">{{ $contract->contract_number }}</td>
                            <td class="px-6 py-4 text-slate-600 dark:text-slate-400">{{ $contract->start_date?->format('d/m/Y') ?? '-' }}</td>
                            <td class="px-6 py-4 text-slate-600 dark:text-slate-400">{{ $contract->end_date?->format('d/m/Y') ?? '-' }}</td>
                            <td class="px-6 py-4">
                                <span class="px-2 py-1 text-xs font-semibold rounded-lg
                                    @if($contract->status === 'active') bg-emerald-100 dark:bg-emerald-900/50 text-emerald-700
                                    @elseif($contract->status === 'expired') bg-red-100 dark:bg-red-900/50 text-red-600
                                    @else bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400
                                    @endif">
                                    {{ ucfirst($contract->status) }}
                                </span>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @else
            <div class="p-10 text-center text-slate-400">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:40px">description</span>
                <p class="mt-2 text-sm">Belum ada kontrak</p>
            </div>
            @endif
        </x-base.card>
                </div>
                <div class="space-y-6">
                    <x-base.card>
            <x-slot name="header">
                <div class="flex items-center justify-between w-full">
                    <h3 class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                        <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:20px">map</span>
                        Lokasi Pelanggan & Titik Koordinat
                    </h3>
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="detectCustomerGps()"
                                class="px-2.5 py-1 text-xs font-bold rounded-lg bg-sky-50 dark:bg-sky-950/60 text-sky-600 dark:text-sky-300 border border-sky-200 dark:border-sky-800 hover:bg-sky-100 flex items-center gap-1 transition cursor-pointer">
                            <span class="material-symbols-outlined text-sm">my_location</span>
                            <span>Deteksi GPS</span>
                        </button>
                    </div>
                </div>
            </x-slot>

            <div class="space-y-3">
                {{-- Koordinat Status & Inputs --}}
                <div class="p-3 bg-slate-50 dark:bg-slate-900/60 rounded-xl border border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3 text-xs">
                    <div class="flex flex-wrap items-center gap-2 sm:gap-4">
                        <div class="flex items-center gap-1.5">
                            <span class="text-slate-500 font-medium">Lat:</span>
                            <input type="text" id="cust_lat_input" value="{{ $customer->latitude ?? '' }}" placeholder="-6.xxxxxxx"
                                   class="px-2 py-1 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-lg font-mono font-bold text-slate-800 dark:text-slate-100 w-28 text-xs focus:ring-1 focus:ring-indigo-500">
                        </div>
                        <div class="flex items-center gap-1.5">
                            <span class="text-slate-500 font-medium">Lng:</span>
                            <input type="text" id="cust_lng_input" value="{{ $customer->longitude ?? '' }}" placeholder="106.xxxxxxx"
                                   class="px-2 py-1 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-lg font-mono font-bold text-slate-800 dark:text-slate-100 w-28 text-xs focus:ring-1 focus:ring-indigo-500">
                        </div>
                        @if($customer->latitude && $customer->longitude)
                        <a href="https://maps.google.com/?q={{ $customer->latitude }},{{ $customer->longitude }}" target="_blank" rel="noopener noreferrer"
                           class="inline-flex items-center gap-1 text-indigo-600 dark:text-indigo-400 hover:underline font-semibold">
                            <span class="material-symbols-outlined text-sm">open_in_new</span>
                            <span>Google Maps</span>
                        </a>
                        @endif
                    </div>
                    <div>
                        <button type="button" onclick="submitCoordinatesToLivewire()"
                                class="px-3.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg font-bold text-xs shadow-sm flex items-center gap-1.5 transition cursor-pointer">
                            <span class="material-symbols-outlined text-sm">save</span>
                            <span>Simpan Titik Koordinat</span>
                        </button>
                    </div>
                </div>

                <div class="text-[11px] text-slate-500 dark:text-slate-400 flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-sm text-indigo-500">touch_app</span>
                    <span>Klik pada peta atau geser pin marker untuk menentukan titik koordinat rumah pelanggan secara presisi.</span>
                </div>

                {{-- Interactive Map --}}
                <div class="h-80 bg-slate-100 dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 relative z-0 overflow-hidden" wire:ignore>
                    <div id="customer-map" class="w-full h-full rounded-xl"></div>
                </div>
            </div>
        </x-base.card>
                </div>
            </div>
        </div>
        @endif

        {{-- ============ KEUANGAN & TAGIHAN TAB ============ --}}
        @if($activeTab === 'finance')
        <div class="space-y-6">
            {{-- Billing Info (Top) --}}
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <x-base.card class="lg:col-span-2">
                <x-slot name="header">
                    <h3 class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                        <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:20px">payments</span>
                        Ringkasan Tagihan
                    </h3>
                </x-slot>
                <div class="space-y-0 divide-y divide-slate-200 dark:divide-slate-700">
                    <div class="flex justify-between items-center py-4">
                        <span class="text-slate-600 dark:text-slate-400">Tagihan Bulanan (estimasi)</span>
                        <span class="text-lg font-bold text-slate-900 dark:text-slate-100">Rp {{ number_format($monthlyBill, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between items-center py-4">
                        <span class="text-slate-600 dark:text-slate-400">Total Tagihan Belum Lunas</span>
                        <span class="text-lg font-bold {{ $unpaidBill > 0 ? 'text-red-600' : 'text-emerald-600' }}">Rp {{ number_format($unpaidBill, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between items-center py-4">
                        <span class="text-slate-600 dark:text-slate-400">{{ $unpaidBill > 0 ? 'Jatuh Tempo Terdekat' : 'Jatuh Tempo Berikutnya' }}</span>
                        <div class="text-right">
                            <span class="text-lg font-bold text-slate-900 dark:text-slate-100">{{ $earliestDueDate ? $earliestDueDate->format('d/m/Y') : '-' }}</span>
                            @if($unpaidBill <= 0 && $earliestDueDate)
                                <div class="text-[11px] text-emerald-600 dark:text-emerald-400 font-semibold">(Lunas / Periode Aktif)</div>
                            @endif
                        </div>
                    </div>
                    <div class="flex justify-between items-center py-4">
                        <span class="text-slate-600 dark:text-slate-400">Metode Pembayaran Terakhir</span>
                        <span class="text-slate-900 dark:text-slate-100">{{ $payments->first()?->method ?? '-' }}</span>
                    </div>
                </div>
            </x-base.card>
            <x-base.card>
                <x-slot name="header">
                    <h3 class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                        <span class="material-symbols-outlined notranslate {{ $unpaidBill > 0 ? 'text-rose-500' : 'text-emerald-500' }}" translate="no" style="font-size:20px">calendar_today</span>
                        {{ $unpaidBill > 0 ? 'Jatuh Tempo' : 'Jatuh Tempo Berikutnya' }}
                    </h3>
                </x-slot>
                <div class="text-center py-4">
                    @if($earliestDueDate)
                        @php 
                            // Hitung selisih hari dengan startOfDay agar dapat angka bulat (integer)
                            $daysDiff = (int) now()->startOfDay()->diffInDays($earliestDueDate->copy()->startOfDay(), false); 
                        @endphp
                        @if($unpaidBill > 0 && $daysDiff < 0)
                            <p class="text-4xl font-black text-rose-600">
                                {{ abs($daysDiff) }}
                            </p>
                            <p class="text-sm font-semibold text-rose-600 mt-1">Hari Terlambat</p>
                            <span class="inline-flex items-center gap-1 mt-2 px-2.5 py-0.5 rounded-full text-xs font-bold bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300">
                                <span class="material-symbols-outlined notranslate" style="font-size: 14px" translate="no">warning</span>
                                Belum Lunas
                            </span>
                        @else
                            <p class="text-4xl font-black {{ $unpaidBill > 0 ? ($daysDiff < 3 ? 'text-red-600' : ($daysDiff < 7 ? 'text-orange-600' : 'text-slate-800 dark:text-slate-100')) : 'text-emerald-600 dark:text-emerald-400' }}">
                                {{ max(0, $daysDiff) }}
                            </p>
                            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Hari Lagi</p>
                            <span class="inline-flex items-center gap-1 mt-2 px-2.5 py-0.5 rounded-full text-xs font-bold {{ $unpaidBill > 0 ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' }}">
                                <span class="material-symbols-outlined notranslate" style="font-size: 14px" translate="no">{{ $unpaidBill > 0 ? 'hourglass_top' : 'check_circle' }}</span>
                                {{ $unpaidBill > 0 ? 'Menunggu Bayar' : 'Lunas (Periode Aktif)' }}
                            </span>
                        @endif
                        <p class="text-xs text-slate-400 mt-2 font-mono">{{ $earliestDueDate->format('d/m/Y') }}</p>
                        @if(!empty($dueDateExplanation))
                            <p class="text-[11px] text-slate-400 mt-1 italic">{{ $dueDateExplanation }}</p>
                        @endif
                    @else
                        <span class="material-symbols-outlined notranslate text-slate-300" translate="no" style="font-size:40px">check_circle</span>
                        <p class="text-sm text-slate-500 dark:text-slate-400 mt-2">Tidak ada data tagihan</p>
                    @endif
                </div>
            </x-base.card>
        </div>

            {{-- Invoice & Payment Side by Side (or stacked if they are wide) --}}
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                <div>
                    <x-base.card :padding="false">
            <x-slot name="header">
                <h3 class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:20px">receipt</span>
                    Daftar Invoice
                </h3>
            </x-slot>
            @if($invoices->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            <th class="px-6 py-3 text-left font-semibold">Nomor Invoice</th>
                            <th class="px-6 py-3 text-left font-semibold">Tanggal</th>
                            <th class="px-6 py-3 text-left font-semibold">Jatuh Tempo</th>
                            <th class="px-6 py-3 text-left font-semibold">Jumlah</th>
                            <th class="px-6 py-3 text-left font-semibold">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @foreach($invoices as $invoice)
                        <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50">
                            <td class="px-6 py-4 font-mono font-semibold text-slate-900 dark:text-slate-100">{{ $invoice->invoice_number }}</td>
                            <td class="px-6 py-4 text-slate-600 dark:text-slate-400">{{ $invoice->issue_date?->format('d/m/Y') ?? '-' }}</td>
                            <td class="px-6 py-4 text-slate-600 dark:text-slate-400">{{ $invoice->due_date?->format('d/m/Y') ?? '-' }}</td>
                            <td class="px-6 py-4 font-semibold text-slate-900 dark:text-slate-100">Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}</td>
                            <td class="px-6 py-4">
                                <span class="px-2 py-1 text-xs font-semibold rounded-lg
                                    @if($invoice->status === 'paid') bg-emerald-100 dark:bg-emerald-900/50 text-emerald-700
                                    @elseif($invoice->status === 'overdue') bg-red-100 dark:bg-red-900/50 text-red-600
                                    @else bg-orange-100 text-orange-600
                                    @endif">
                                    {{ $invoice->status === 'paid' ? 'Lunas' : ucfirst($invoice->status) }}
                                </span>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @else
            <div class="p-10 text-center text-slate-400">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:40px">receipt</span>
                <p class="mt-2 text-sm">Belum ada invoice</p>
            </div>
            @endif
        </x-base.card>
                </div>
                <div>
                    <x-base.card :padding="false">
            <x-slot name="header">
                <h3 class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:20px">credit_card</span>
                    Riwayat Pembayaran
                </h3>
            </x-slot>
            @if($payments->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            <th class="px-6 py-3 text-left font-semibold">ID Pembayaran</th>
                            <th class="px-6 py-3 text-left font-semibold">Tanggal</th>
                            <th class="px-6 py-3 text-left font-semibold">Jumlah</th>
                            <th class="px-6 py-3 text-left font-semibold">Metode</th>
                            <th class="px-6 py-3 text-left font-semibold">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @foreach($payments as $payment)
                        <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50">
                            <td class="px-6 py-4 font-mono text-xs text-slate-900 dark:text-slate-100">{{ $payment->uuid ?? $payment->id }}</td>
                            <td class="px-6 py-4 text-slate-600 dark:text-slate-400">{{ $payment->paid_at?->format('d/m/Y') ?? $payment->created_at->format('d/m/Y') }}</td>
                            <td class="px-6 py-4 font-semibold text-slate-900 dark:text-slate-100">Rp {{ number_format($payment->amount, 0, ',', '.') }}</td>
                            <td class="px-6 py-4 text-slate-600 dark:text-slate-400">{{ $payment->method ?? '-' }}</td>
                            <td class="px-6 py-4">
                                <span class="px-2 py-1 text-xs font-semibold rounded-lg
                                    @if($payment->status === 'success') bg-emerald-100 dark:bg-emerald-900/50 text-emerald-700
                                    @elseif($payment->status === 'failed') bg-red-100 dark:bg-red-900/50 text-red-600
                                    @else bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400
                                    @endif">
                                    {{ ucfirst($payment->status) }}
                                </span>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @else
            <div class="p-10 text-center text-slate-400">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:40px">credit_card_off</span>
                <p class="mt-2 text-sm">Belum ada riwayat pembayaran</p>
            </div>
            @endif
        </x-base.card>
                </div>
            </div>
        </div>
        @endif

        {{-- ============ PERANGKAT & JARINGAN TAB ============ --}}
        @if($activeTab === 'device')
            <div class="space-y-6">
            {{-- ROUTER PELANGGAN (TR-069) --}}
            <x-base.card>
                <x-slot name="header">
                    <div class="flex justify-between items-center w-full">
                        <h3 class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                            <span class="material-symbols-outlined notranslate text-indigo-500" translate="no">router</span>
                            Router Pelanggan (ACS / TR-069)
                        </h3>
                    </div>
                </x-slot>
                
                <div class="space-y-4">
                    @php $hasRouter = false; @endphp
                    @foreach($customer->customerServices as $service)
                        @if($service->acsDevice)
                            @php $hasRouter = true; @endphp
                            <div class="border border-slate-200 dark:border-slate-700 rounded-xl p-5 bg-slate-50 dark:bg-slate-900/50 relative overflow-hidden">
                                {{-- Background Decoration --}}
                                <div class="absolute right-0 top-0 w-48 h-48 bg-indigo-50 dark:bg-indigo-900/30 rounded-full blur-3xl -mr-10 -mt-10 pointer-events-none"></div>
                                
                                <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-6">
                                    <div>
                                        <div class="flex items-center gap-3 mb-2">
                                            <span class="font-bold text-lg text-slate-900 dark:text-slate-100">{{ $service->acsDevice->serial_number }}</span>
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[10px] font-bold uppercase tracking-wider {{ $service->acsDevice->status === 'online' ? 'bg-emerald-100 dark:bg-emerald-900/50 text-emerald-700' : 'bg-rose-100 dark:bg-rose-900/50 text-rose-700' }}">
                                                <span class="w-2 h-2 rounded-full {{ $service->acsDevice->status === 'online' ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                                                {{ $service->acsDevice->status }}
                                            </span>
                                        </div>
                                        <div class="text-sm font-medium text-slate-600 dark:text-slate-400 mb-1">
                                            {{ $service->acsDevice->manufacturer ?? 'Unknown Vendor' }} - {{ $service->acsDevice->model ?? 'Unknown Model' }}
                                        </div>
                                        <div class="text-xs text-slate-500 dark:text-slate-400 font-mono">
                                            IP: <x-ui.ip-link :ip="$service->acsDevice->ip_address" /> | MAC: {{ $service->acsDevice->mac_address ?? '-' }}
                                        </div>
                                        <div class="text-xs text-slate-400 mt-2 flex items-center gap-1">
                                            <span class="material-symbols-outlined notranslate" style="font-size:14px" translate="no">update</span>
                                            Last Inform: {{ $service->acsDevice->last_inform ? $service->acsDevice->last_inform->diffForHumans() : '-' }}
                                        </div>
                                        
                                        <div class="mt-4 pt-4 border-t border-slate-200 dark:border-slate-700">
                                            <div class="text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-2">Topologi Jaringan</div>
                                        @if($service->onu)
                                            <div class="flex flex-wrap items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-300">
                                                <div class="flex items-center gap-1.5 bg-slate-100 dark:bg-slate-800 px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700">
                                                    <span class="material-symbols-outlined text-slate-400" style="font-size: 16px;">dns</span>
                                                    <span>{{ $service->onu->olt->name ?? 'N/A' }}</span>
                                                </div>
                                                <span class="material-symbols-outlined text-slate-300" style="font-size: 14px;">arrow_forward</span>
                                                <div class="flex items-center gap-1.5 bg-slate-100 dark:bg-slate-800 px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700">
                                                    <span class="material-symbols-outlined text-slate-400" style="font-size: 16px;">lan</span>
                                                    <span>PON: {{ $service->onu->formatted_pon_port ?? $service->onu->ponPort->name ?? '-' }}</span>
                                                </div>
                                                <span class="material-symbols-outlined text-slate-300" style="font-size: 14px;">arrow_forward</span>
                                                <div class="flex items-center gap-1.5 bg-slate-100 dark:bg-slate-800 px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700">
                                                    <span class="material-symbols-outlined text-slate-400" style="font-size: 16px;">device_hub</span>
                                                    <span>ODP: {{ $service->onu->odp->name ?? '-' }}</span>
                                                </div>
                                            </div>
                                        @else
                                            <div class="flex items-center gap-2 text-xs text-slate-400 italic">
                                                <span class="material-symbols-outlined" style="font-size:16px;">link_off</span>
                                                Topologi belum dipetakan ke ODP / OLT.
                                            </div>
                                        @endif
                                        </div>
                                    </div>
                                    
                                    <div class="flex flex-wrap items-center gap-3 bg-white dark:bg-slate-800 p-3 rounded-lg border border-slate-100 dark:border-slate-700 shadow-sm">
                                        <button wire:click="openWifiModal({{ $service->acsDevice->id }})" class="px-4 py-2 bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 border border-indigo-200 hover:bg-indigo-100 dark:bg-indigo-900/50 rounded-lg text-sm font-semibold flex items-center gap-2 transition-colors">
                                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">wifi</span> Ubah WiFi
                                        </button>
                                        <button wire:click="rebootModem({{ $service->acsDevice->id }})" wire:confirm="Yakin ingin merestart modem ini dari jarak jauh?" class="px-4 py-2 bg-amber-50 dark:bg-amber-900/30 text-amber-700 border border-amber-200 hover:bg-amber-100 dark:bg-amber-900/50 rounded-lg text-sm font-semibold flex items-center gap-2 transition-colors">
                                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">restart_alt</span> Reboot
                                        </button>
                                        @php
                                            $showAcsRoute = \Illuminate\Support\Facades\Route::has('reseller-portal.network.acs-devices.show')
                                                ? route('reseller-portal.network.acs-devices.show', $service->acsDevice->id)
                                                : (\Illuminate\Support\Facades\Route::has('reseller-portal.acs-devices.show')
                                                    ? route('reseller-portal.acs-devices.show', $service->acsDevice->id)
                                                    : route('acs.devices.show', $service->acsDevice->id));
                                        @endphp
                                        <a href="{{ $showAcsRoute }}" class="px-4 py-2 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:bg-slate-900/50 rounded-lg text-sm font-semibold flex items-center gap-2 transition-colors" target="_blank">
                                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">open_in_new</span> Detail Penuh
                                        </a>
                                    </div>
                                </div>
                            </div>
                        @endif
                    @endforeach
                    
                    @if(!$hasRouter)
                        <div class="text-center py-12 text-slate-500 dark:text-slate-400 bg-slate-50 dark:bg-slate-900/50 rounded-xl border border-dashed border-slate-300 dark:border-slate-600">
                            <span class="material-symbols-outlined notranslate text-5xl text-slate-300 mb-3" translate="no">router</span>
                            <p class="text-base font-medium text-slate-600 dark:text-slate-400">Belum ada perangkat modem (ACS)</p>
                            <p class="text-sm mt-1">Perangkat akan otomatis terdaftar saat terhubung ke internet dan melakukan Inform.</p>
                        </div>
                    @endif
                </div>
            </x-base.card>

                        {{-- TOPOLOGI JARINGAN (Standalone) --}}
            <x-base.card>
                <x-slot name="header">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                        <span class="material-symbols-outlined notranslate text-emerald-500" translate="no" style="font-size:20px">share</span>
                        Topologi Jaringan FTTH
                    </h3>
                </x-slot>
                
                <div class="space-y-4">
                    @php $hasAnyTopology = false; @endphp
                    @foreach($customer->customerServices as $service)
                        @if($service->onu)
                            @php $hasAnyTopology = true; @endphp
                            <div class="p-4 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl">
                                <div class="text-xs font-bold text-slate-500 dark:text-slate-400 mb-3 uppercase tracking-wider">Koneksi Layanan: {{ $service->serviceProfile->name ?? 'Layanan Utama' }}</div>
                                <div class="flex flex-wrap items-center gap-3 text-sm font-medium text-slate-700 dark:text-slate-300">
                                    <div class="flex items-center gap-2 bg-white dark:bg-slate-800 px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-700 shadow-sm">
                                        <span class="material-symbols-outlined text-slate-400" style="font-size: 20px;">dns</span>
                                        <div class="flex flex-col">
                                            <span class="text-[10px] text-slate-400 leading-none">OLT SERVER</span>
                                            <span>{{ $service->onu->olt->name ?? 'N/A' }}</span>
                                        </div>
                                    </div>
                                    <span class="material-symbols-outlined text-slate-300" style="font-size: 20px;">arrow_forward</span>
                                    <div class="flex items-center gap-2 bg-white dark:bg-slate-800 px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-700 shadow-sm">
                                        <span class="material-symbols-outlined text-slate-400" style="font-size: 20px;">lan</span>
                                        <div class="flex flex-col">
                                            <span class="text-[10px] text-slate-400 leading-none">PON PORT</span>
                                            <span>{{ $service->onu->formatted_pon_port ?? $service->onu->ponPort->name ?? '-' }}</span>
                                        </div>
                                    </div>
                                    <span class="material-symbols-outlined text-slate-300" style="font-size: 20px;">arrow_forward</span>
                                    <div class="flex items-center gap-2 bg-white dark:bg-slate-800 px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-700 shadow-sm">
                                        <span class="material-symbols-outlined text-slate-400" style="font-size: 20px;">device_hub</span>
                                        <div class="flex flex-col">
                                            <span class="text-[10px] text-slate-400 leading-none">ODP BOX</span>
                                            <span>{{ $service->onu->odp->name ?? '-' }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    @endforeach
                    
                    @if(!$hasAnyTopology)
                        <div class="text-center py-8 text-slate-500 dark:text-slate-400 bg-slate-50 dark:bg-slate-900/50 rounded-xl border border-dashed border-slate-300 dark:border-slate-600">
                            <span class="material-symbols-outlined notranslate text-4xl text-slate-300 mb-2" translate="no">link_off</span>
                            <p class="text-sm font-medium text-slate-600 dark:text-slate-400">Pelanggan belum dipetakan ke ODP / OLT</p>
                            <p class="text-xs mt-1 text-slate-400">Teknisi dapat melakukan pemetaan melalui modul Jaringan.</p>
                        </div>
                    @endif
                </div>
            </x-base.card>

            {{-- LEGACY ONU DEVICES --}}
            @if(!empty($devices))
            <x-base.card :padding="false">
                <x-slot name="header">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                        <span class="material-symbols-outlined notranslate text-slate-400" translate="no" style="font-size:20px">inventory_2</span>
                        Perangkat Inventaris (Legacy ONU)
                    </h3>
                </x-slot>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                <th class="px-6 py-3 text-left font-semibold">Perangkat</th>
                                <th class="px-6 py-3 text-left font-semibold">Topologi FTTH</th>
                                <th class="px-6 py-3 text-left font-semibold">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                            @foreach($devices as $device)
                            <tr class="hover:bg-slate-50 dark:bg-slate-900/50">
                                <td class="px-6 py-4">
                                    <div class="font-bold text-slate-900 dark:text-slate-100">{{ $device['brand'] }} {{ $device['model'] }}</div>
                                    <div class="font-mono text-xs text-slate-500 dark:text-slate-400 mt-1">SN: {{ $device['serial'] }}</div>
                                </td>
                                <td class="px-6 py-4">
                                    @if(isset($device['topology']))
                                        <div class="flex items-center gap-2 text-xs font-medium text-slate-600 dark:text-slate-400">
                                            <div class="flex flex-col items-center">
                                                <span class="material-symbols-outlined text-slate-400" style="font-size: 16px;">dns</span>
                                                <span>{{ $device['topology']['olt'] }}</span>
                                            </div>
                                            <span class="material-symbols-outlined text-slate-300" style="font-size: 14px;">arrow_forward</span>
                                            <div class="flex flex-col items-center">
                                                <span class="material-symbols-outlined text-slate-400" style="font-size: 16px;">lan</span>
                                                <span>PON: {{ $device['topology']['pon_port'] }}</span>
                                            </div>
                                            <span class="material-symbols-outlined text-slate-300" style="font-size: 14px;">arrow_forward</span>
                                            <div class="flex flex-col items-center">
                                                <span class="material-symbols-outlined text-slate-400" style="font-size: 16px;">device_hub</span>
                                                <span>ODP: {{ $device['topology']['odp'] }}</span>
                                            </div>
                                        </div>
                                    @else
                                        <span class="text-slate-400 italic">Topologi tidak tersedia</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4">
                                    <span class="px-2 py-1 text-xs font-semibold rounded-lg {{ $device['status'] === 'active' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400' }}">
                                        {{ ucfirst($device['status']) }}
                                    </span>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-base.card>
            @endif
        </div>
            <div class="mt-8">
                <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2 mb-4">
                    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:20px">monitor_heart</span>
                    Status Koneksi
                </h3>
{{-- ============ MONITORING TAB ============ --}}
        
        @if(!empty($monitoring))
        <div class="space-y-4">
            @foreach($monitoring as $mon)
            <x-base.card>
                <x-slot name="header">
                    <h3 class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                        <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:20px">monitor_heart</span>
                        Status Koneksi: {{ $mon['service'] }}
                    </h3>
                </x-slot>
                <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
                    <div class="p-3 bg-slate-50 dark:bg-slate-900/50 rounded-lg">
                        <label class="block text-xs text-slate-500 dark:text-slate-400 mb-1">Status Layanan</label>
                        <span class="inline-flex items-center gap-1.5 text-sm font-bold {{ $mon['status'] === 'active' ? 'text-emerald-600' : 'text-red-600' }}">
                            <span class="w-2 h-2 rounded-full {{ $mon['status'] === 'active' ? 'bg-emerald-500 animate-pulse' : 'bg-red-500' }}"></span>
                            {{ ucfirst($mon['status']) }}
                        </span>
                    </div>
                    <div class="p-3 bg-slate-50 dark:bg-slate-900/50 rounded-lg">
                        <label class="block text-xs text-slate-500 dark:text-slate-400 mb-1">IP Address</label>
                        <span class="font-mono font-semibold text-slate-900 dark:text-slate-100"><x-ui.ip-link :ip="$mon['ip'] ?? 'Dynamic'" fallback="Dynamic" /></span>
                    </div>
                    <div class="p-3 bg-slate-50 dark:bg-slate-900/50 rounded-lg">
                        <label class="block text-xs text-slate-500 dark:text-slate-400 mb-1">MAC Address</label>
                        <span class="font-mono text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $mon['mac'] ?? 'N/A' }}</span>
                    </div>
                    <div class="p-3 bg-slate-50 dark:bg-slate-900/50 rounded-lg">
                        <label class="block text-xs text-slate-500 dark:text-slate-400 mb-1">ONU Status</label>
                        <span class="font-semibold text-slate-900 dark:text-slate-100">{{ $mon['onu_status'] ?? 'N/A' }}</span>
                    </div>
                    <div class="p-3 bg-slate-50 dark:bg-slate-900/50 rounded-lg">
                        <label class="block text-xs text-slate-500 dark:text-slate-400 mb-1">RX Power (ONU)</label>
                        <span class="font-mono font-semibold text-slate-900 dark:text-slate-100">{{ $mon['onu_rx'] !== 'N/A' ? $mon['onu_rx'] . ' dBm' : 'N/A' }}</span>
                    </div>
                    <div class="p-3 bg-slate-50 dark:bg-slate-900/50 rounded-lg">
                        <label class="block text-xs text-slate-500 dark:text-slate-400 mb-1">TX Power (ONU)</label>
                        <span class="font-mono font-semibold text-slate-900 dark:text-slate-100">{{ $mon['onu_tx'] !== 'N/A' ? $mon['onu_tx'] . ' dBm' : 'N/A' }}</span>
                    </div>
                    <div class="p-3 bg-slate-50 dark:bg-slate-900/50 rounded-lg col-span-2 md:col-span-1">
                        <label class="block text-xs text-slate-500 dark:text-slate-400 mb-1">Terakhir Terlihat</label>
                        <span class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                            {{ $mon['last_seen'] !== 'Never' ? (is_string($mon['last_seen']) ? $mon['last_seen'] : $mon['last_seen']->diffForHumans()) : 'Belum pernah' }}
                        </span>
                    </div>
                </div>
            </x-base.card>
            @endforeach
        </div>
        @else
        <x-base.card>
            <div class="p-10 text-center text-slate-400">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:48px">signal_disconnected</span>
                <p class="mt-2 text-sm font-semibold text-slate-500 dark:text-slate-400">Tidak ada data monitoring</p>
                <p class="text-xs mt-1">Pelanggan ini belum memiliki perangkat yang terhubung</p>
            </div>
        </x-base.card>
        @endif
        
            </div>
        </div>
        @endif

        {{-- ============ SUPPORT & TEKNIS TAB ============ --}}
        @if($activeTab === 'support')
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
            <div class="space-y-6">
                <x-base.card :padding="false">
            <x-slot name="header">
                <h3 class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:20px">confirmation_number</span>
                    Tiket Support
                </h3>
            </x-slot>
            @if(!empty($tickets))
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            <th class="px-6 py-3 text-left font-semibold">ID Tiket</th>
                            <th class="px-6 py-3 text-left font-semibold">Judul</th>
                            <th class="px-6 py-3 text-left font-semibold">Prioritas</th>
                            <th class="px-6 py-3 text-left font-semibold">Status</th>
                            <th class="px-6 py-3 text-left font-semibold">Dibuat</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @foreach($tickets as $ticket)
                        <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50">
                            <td class="px-6 py-4 font-mono font-semibold text-slate-900 dark:text-slate-100">{{ $ticket['id'] }}</td>
                            <td class="px-6 py-4 text-slate-600 dark:text-slate-400">{{ $ticket['title'] }}</td>
                            <td class="px-6 py-4">
                                <span class="px-2 py-1 text-xs font-semibold rounded-lg
                                    @if($ticket['priority'] === 'high') bg-red-100 dark:bg-red-900/50 text-red-600
                                    @elseif($ticket['priority'] === 'medium') bg-orange-100 text-orange-600
                                    @else bg-blue-100 dark:bg-blue-900/50 text-blue-600
                                    @endif">
                                    {{ $ticket['priority'] === 'high' ? 'Tinggi' : ($ticket['priority'] === 'medium' ? 'Sedang' : 'Rendah') }}
                                </span>
                            </td>
                            <td class="px-6 py-4">
                                <span class="px-2 py-1 text-xs font-semibold rounded-lg
                                    @if($ticket['status'] === 'open') bg-emerald-100 dark:bg-emerald-900/50 text-emerald-700
                                    @elseif($ticket['status'] === 'in_progress') bg-blue-100 dark:bg-blue-900/50 text-blue-600
                                    @else bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400
                                    @endif">
                                    {{ $ticket['status'] === 'open' ? 'Buka' : ($ticket['status'] === 'in_progress' ? 'Dalam Proses' : 'Selesai') }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-slate-600 dark:text-slate-400">{{ $ticket['created_at']->format('d/m/Y') }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @else
            <div class="p-10 text-center text-slate-400">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:40px">confirmation_number</span>
                <p class="mt-2 text-sm font-semibold text-slate-500 dark:text-slate-400">Belum ada tiket support</p>
                <p class="text-xs mt-1">Modul tiket akan aktif setelah integrasi selesai</p>
            </div>
            @endif
        </x-base.card>
            </div>
            <div class="space-y-6">
                <x-base.card :padding="false">
            <x-slot name="header">
                <h3 class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:20px">engineering</span>
                    Riwayat Instalasi
                </h3>
            </x-slot>
            @if($installations->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            <th class="px-6 py-3 text-left font-semibold">ID</th>
                            <th class="px-6 py-3 text-left font-semibold">Tanggal</th>
                            <th class="px-6 py-3 text-left font-semibold">Teknisi</th>
                            <th class="px-6 py-3 text-left font-semibold">Status</th>
                            <th class="px-6 py-3 text-left font-semibold">Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @foreach($installations as $installation)
                        <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50">
                            <td class="px-6 py-4 font-mono text-xs text-slate-900 dark:text-slate-100">{{ $installation->uuid ?? $installation->id }}</td>
                            <td class="px-6 py-4 text-slate-600 dark:text-slate-400">{{ $installation->completed_at?->format('d/m/Y') ?? $installation->scheduled_at?->format('d/m/Y') ?? '-' }}</td>
                            <td class="px-6 py-4 text-slate-600 dark:text-slate-400">{{ $installation->assignedTo?->name ?? '-' }}</td>
                            <td class="px-6 py-4">
                                <span class="px-2 py-1 text-xs font-semibold rounded-lg
                                    @if($installation->status === 'completed') bg-emerald-100 dark:bg-emerald-900/50 text-emerald-700
                                    @elseif($installation->status === 'in_progress') bg-blue-100 dark:bg-blue-900/50 text-blue-600
                                    @else bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400
                                    @endif">
                                    {{ ucfirst($installation->status) }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-slate-600 dark:text-slate-400">{{ $installation->notes ?? '-' }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @else
            <div class="p-10 text-center text-slate-400">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:40px">engineering</span>
                <p class="mt-2 text-sm">Belum ada riwayat instalasi</p>
            </div>
            @endif
        </x-base.card>
            </div>
        </div>
        @endif

        {{-- ============ RIWAYAT & LOG TAB ============ --}}
        @if($activeTab === 'history')
        <div class="space-y-6">

            {{-- 1. RIWAYAT SESI LOGIN RADIUS (ONLINE / OFFLINE) --}}
            <x-base.card>
                <x-slot name="header">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 w-full">
                        <div class="flex items-center gap-2">
                            <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:22px">wifi_tethering</span>
                            <div>
                                <h3 class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                                    Riwayat Sesi Login RADIUS
                                    <span class="text-xs font-normal px-2 py-0.5 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400">
                                        PPPoE & Hotspot
                                    </span>
                                </h3>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                    Histori lengkap koneksi online (login), offline (logout), durasi aktif, IP, MAC, kuota, serta alasan disconnect.
                                </p>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            @if(!empty($radiusStats['currently_online']))
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 shadow-xs">
                                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                    Sedang Online
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-medium bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400">
                                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                    Saat Ini Offline
                                </span>
                            @endif
                            <button type="button" wire:click="$refresh" class="p-1.5 text-slate-500 hover:text-slate-700 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700 rounded-lg transition-colors" title="Segarkan Data Sesi">
                                <span class="material-symbols-outlined notranslate text-sm" translate="no">refresh</span>
                            </button>
                        </div>
                    </div>
                </x-slot>

                {{-- STAT KARTU RINGKASAN --}}
                <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
                    <div class="p-3.5 bg-slate-50 dark:bg-slate-900/50 rounded-xl border border-slate-100 dark:border-slate-800">
                        <div class="flex items-center gap-2 text-slate-500 dark:text-slate-400 text-xs font-medium mb-1">
                            <span class="material-symbols-outlined text-sm notranslate" translate="no">signal_cellular_alt</span>
                            Status Terkini
                        </div>
                        @if(!empty($radiusStats['currently_online']))
                            <div class="text-sm font-bold text-emerald-600 dark:text-emerald-400 flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-ping"></span>
                                Online (Aktif)
                            </div>
                            <div class="text-[11px] font-mono text-slate-500 dark:text-slate-400 truncate mt-0.5" title="IP: {{ $radiusStats['current_session']?->framed_ip_address ?? '-' }}">
                                IP: <x-ui.ip-link :ip="$radiusStats['current_session']?->framed_ip_address" />
                            </div>
                        @else
                            <div class="text-sm font-bold text-slate-600 dark:text-slate-300">
                                Terputus (Offline)
                            </div>
                            <div class="text-[11px] text-slate-400 truncate mt-0.5">
                                Tidak ada sesi aktif
                            </div>
                        @endif
                    </div>

                    <div class="p-3.5 bg-slate-50 dark:bg-slate-900/50 rounded-xl border border-slate-100 dark:border-slate-800">
                        <div class="flex items-center gap-2 text-slate-500 dark:text-slate-400 text-xs font-medium mb-1">
                            <span class="material-symbols-outlined text-sm notranslate" translate="no">history</span>
                            Total Sesi Login
                        </div>
                        <div class="text-base font-bold text-slate-900 dark:text-slate-100">
                            {{ number_format($radiusStats['total_sessions'] ?? 0) }} <span class="text-xs font-normal text-slate-500">kali</span>
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5">
                            Histori koneksi tercatat
                        </div>
                    </div>

                    <div class="p-3.5 bg-slate-50 dark:bg-slate-900/50 rounded-xl border border-slate-100 dark:border-slate-800">
                        <div class="flex items-center gap-2 text-slate-500 dark:text-slate-400 text-xs font-medium mb-1">
                            <span class="material-symbols-outlined text-sm notranslate" translate="no">timer</span>
                            Total Waktu Online
                        </div>
                        <div class="text-base font-bold text-slate-900 dark:text-slate-100">
                            {{ $this->formatSeconds($radiusStats['total_time_seconds'] ?? 0) }}
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5">
                            Akumulasi uptime sesi
                        </div>
                    </div>

                    <div class="p-3.5 bg-slate-50 dark:bg-slate-900/50 rounded-xl border border-slate-100 dark:border-slate-800">
                        <div class="flex items-center gap-2 text-slate-500 dark:text-slate-400 text-xs font-medium mb-1">
                            <span class="material-symbols-outlined text-sm notranslate" translate="no">swap_vert</span>
                            Total Trafik Data
                        </div>
                        <div class="text-base font-bold text-indigo-600 dark:text-indigo-400">
                            {{ $this->formatBytes(($radiusStats['total_input_octets'] ?? 0) + ($radiusStats['total_output_octets'] ?? 0)) }}
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5 flex items-center gap-1">
                            <span>↓ {{ $this->formatBytes($radiusStats['total_output_octets'] ?? 0) }}</span>
                            <span>•</span>
                            <span>↑ {{ $this->formatBytes($radiusStats['total_input_octets'] ?? 0) }}</span>
                        </div>
                    </div>
                </div>

                {{-- TABEL RIWAYAT SESI RADIUS --}}
                <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700/60">
                    <table class="w-full text-left text-xs text-slate-600 dark:text-slate-300">
                        <thead class="bg-slate-50 dark:bg-slate-900/70 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700">
                            <tr>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Username & MAC</th>
                                <th class="px-4 py-3">Tgl & Jam Online (Login)</th>
                                <th class="px-4 py-3">Tgl & Jam Offline (Logout)</th>
                                <th class="px-4 py-3">Durasi</th>
                                <th class="px-4 py-3">IP Address & NAS</th>
                                <th class="px-4 py-3">Download / Upload</th>
                                <th class="px-4 py-3">Alasan Putus</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @forelse($radiusSessions as $sess)
                                @php
                                    $isSessOnline = empty($sess->acct_stop_time);
                                @endphp
                                <tr class="hover:bg-slate-50/75 dark:hover:bg-slate-800/40 transition-colors">
                                    {{-- Status --}}
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        @if($isSessOnline)
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300">
                                                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                                ONLINE
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-medium bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400">
                                                <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                                OFFLINE
                                            </span>
                                        @endif
                                    </td>

                                    {{-- Username & MAC --}}
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <div class="font-semibold text-slate-900 dark:text-slate-100">{{ $sess->username }}</div>
                                        <div class="text-[11px] font-mono text-slate-400">{{ $sess->calling_station_id ?: '-' }}</div>
                                    </td>

                                    {{-- Online Start --}}
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        @if($sess->acct_start_time)
                                            <div class="font-semibold text-slate-800 dark:text-slate-200">
                                                {{ \Carbon\Carbon::parse($sess->acct_start_time)->format('d/m/Y H:i:s') }}
                                            </div>
                                            <div class="text-[11px] text-slate-400">
                                                {{ \Carbon\Carbon::parse($sess->acct_start_time)->diffForHumans() }}
                                            </div>
                                        @else
                                            <span class="text-slate-400">-</span>
                                        @endif
                                    </td>

                                    {{-- Offline Stop --}}
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        @if($sess->acct_stop_time)
                                            <div class="font-semibold text-slate-800 dark:text-slate-200">
                                                {{ \Carbon\Carbon::parse($sess->acct_stop_time)->format('d/m/Y H:i:s') }}
                                            </div>
                                            <div class="text-[11px] text-slate-400">
                                                {{ \Carbon\Carbon::parse($sess->acct_stop_time)->diffForHumans() }}
                                            </div>
                                        @elseif($isSessOnline)
                                            <span class="text-emerald-600 dark:text-emerald-400 font-semibold text-[11px] flex items-center gap-1.5">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span> Sedang Berjalan
                                            </span>
                                        @else
                                            <span class="text-slate-400">-</span>
                                        @endif
                                    </td>

                                    {{-- Durasi --}}
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        @if($sess->acct_session_time > 0)
                                            <span class="font-mono font-medium text-slate-800 dark:text-slate-200">
                                                {{ $this->formatSeconds($sess->acct_session_time) }}
                                            </span>
                                        @elseif($isSessOnline && $sess->acct_start_time)
                                            <span class="font-mono text-emerald-600 dark:text-emerald-400 font-medium">
                                                {{ $this->formatSeconds(\Carbon\Carbon::parse($sess->acct_start_time)->diffInSeconds(now())) }}
                                            </span>
                                        @else
                                            <span class="text-slate-400">-</span>
                                        @endif
                                    </td>

                                    {{-- IP Address & NAS --}}
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <div class="font-mono font-semibold text-slate-900 dark:text-slate-100">
                                            <x-ui.ip-link :ip="$sess->framed_ip_address" />
                                        </div>
                                        <div class="text-[11px] text-slate-400 truncate max-w-[150px]" title="{{ $sess->nasDevice?->name ?? $sess->radiusNas?->nas_name ?? $sess->nas_ip_address ?? '-' }}">
                                            NAS: <x-ui.ip-link :ip="$sess->nasDevice?->name ?? $sess->radiusNas?->nas_name ?? $sess->nas_ip_address" />
                                        </div>
                                    </td>

                                    {{-- Upload / Download --}}
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <div class="text-[11px] text-slate-700 dark:text-slate-300">
                                            <span class="text-blue-500 font-semibold">↓</span> {{ $this->formatBytes($sess->acct_output_octets) }}
                                        </div>
                                        <div class="text-[11px] text-slate-500 dark:text-slate-400">
                                            <span class="text-emerald-500 font-semibold">↑</span> {{ $this->formatBytes($sess->acct_input_octets) }}
                                        </div>
                                    </td>

                                    {{-- Alasan Putus (Terminate Cause) --}}
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        @if($isSessOnline)
                                            <span class="text-emerald-600 dark:text-emerald-400 text-[11px] font-medium flex items-center gap-1">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Koneksi Aktif
                                            </span>
                                        @elseif($sess->acct_terminate_cause)
                                            @php
                                                $cause = $sess->acct_terminate_cause;
                                                $badgeClass = 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300';
                                                $desc = $cause;
                                                if (stripos($cause, 'User-Request') !== false) {
                                                    $badgeClass = 'bg-sky-100 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300';
                                                    $desc = 'User Request (Modem dimatikan / logout normal)';
                                                } elseif (stripos($cause, 'Lost-Carrier') !== false || stripos($cause, 'Lost-Service') !== false) {
                                                    $badgeClass = 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300';
                                                    $desc = 'Lost Carrier (Mati lampu / FO putus / modem padam mendadak)';
                                                } elseif (stripos($cause, 'NAS-Reboot') !== false) {
                                                    $badgeClass = 'bg-purple-100 text-purple-700 dark:bg-purple-900/40 dark:text-purple-300';
                                                    $desc = 'NAS Reboot (Router MikroTik restart)';
                                                } elseif (stripos($cause, 'Admin-Reset') !== false) {
                                                    $badgeClass = 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300';
                                                    $desc = 'Admin Reset (Diputus paksa oleh Administrator)';
                                                } elseif (stripos($cause, 'Session-Timeout') !== false || stripos($cause, 'NAS-Timeout') !== false) {
                                                    $badgeClass = 'bg-orange-100 text-orange-700 dark:bg-orange-900/40 dark:text-orange-300';
                                                    $desc = 'Timeout (Batas waktu sesi habis / reaper)';
                                                }
                                            @endphp
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium {{ $badgeClass }}" title="{{ $desc }}">
                                                {{ $cause }}
                                            </span>
                                        @else
                                            <span class="text-slate-400 text-[11px]">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center py-8 text-slate-400">
                                        <span class="material-symbols-outlined notranslate text-4xl mb-1 block" translate="no">wifi_off</span>
                                        <p class="text-sm font-medium">Belum ada riwayat sesi login RADIUS untuk pelanggan ini</p>
                                        <p class="text-xs text-slate-500 mt-0.5">Sesi PPPoE atau Hotspot akan otomatis tercatat di sini begitu pelanggan online.</p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($radiusSessions->hasPages())
                    <div class="mt-4">
                        {{ $radiusSessions->links() }}
                    </div>
                @endif
            </x-base.card>

            {{-- 2. TIMELINE PELANGGAN & AKTIVITAS TERBARU --}}
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            <div class="xl:col-span-2 space-y-6">
                <x-base.card>
            <x-slot name="header">
                <h3 class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:20px">history</span>
                    Timeline Pelanggan
                </h3>
            </x-slot>
            @if(!empty($timeline))
            <div class="space-y-6">
                @foreach($timeline as $item)
                <div class="flex gap-4">
                    <div class="flex flex-col items-center">
                        <div class="w-3 h-3 rounded-full mt-1 flex-shrink-0
                            @if($item['type'] === 'create') bg-indigo-500
                            @elseif($item['type'] === 'survey') bg-sky-500
                            @elseif($item['type'] === 'contract') bg-emerald-500
                            @elseif($item['type'] === 'installation') bg-orange-500
                            @elseif($item['type'] === 'activation') bg-purple-500
                            @else bg-slate-400
                            @endif">
                        </div>
                        @if(!$loop->last)
                        <div class="w-0.5 flex-1 bg-slate-200 dark:bg-slate-700 mt-1"></div>
                        @endif
                    </div>
                    <div class="flex-1 pb-6">
                        <p class="text-xs text-slate-500 dark:text-slate-400 mb-1">{{ $item['date']->format('d/m/Y H:i') }}</p>
                        <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $item['title'] }}</p>
                        <p class="text-sm text-slate-600 dark:text-slate-400 mt-1">{{ $item['description'] }}</p>
                    </div>
                </div>
                @endforeach
            </div>
            @else
            <div class="text-center py-8 text-slate-400">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:40px">history</span>
                <p class="mt-2 text-sm">Belum ada riwayat</p>
            </div>
            @endif
        </x-base.card>
            </div>
            <div class="space-y-6">
                <x-base.card>
            <x-slot name="header">
                <h3 class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:20px">timeline</span>
                    Aktivitas Terbaru
                </h3>
            </x-slot>
            @if(!empty($activities))
            <div class="space-y-3">
                @foreach($activities as $activity)
                <div class="flex items-start gap-3 p-3 hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50 rounded-xl transition-colors">
                    <div class="w-9 h-9 rounded-full bg-indigo-100 dark:bg-indigo-900/50 flex items-center justify-center flex-shrink-0">
                        <span class="text-sm font-bold text-indigo-600 dark:text-indigo-400">{{ substr($activity['user'], 0, 1) }}</span>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm text-slate-900 dark:text-slate-100">
                            <span class="font-semibold">{{ $activity['user'] }}</span> {{ $activity['action'] }}
                        </p>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 flex items-center gap-2">
                            <span class="px-2 py-0.5 bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-400 rounded-full text-xs">{{ $activity['module'] }}</span>
                            {{ $activity['time'] }}
                        </p>
                    </div>
                </div>
                @endforeach
            </div>
            @else
            <div class="text-center py-8 text-slate-400">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:40px">timeline</span>
                <p class="mt-2 text-sm">Belum ada aktivitas tercatat</p>
            </div>
            @endif
        </x-base.card>
                
                
            </div>
        </div>
        </div>
        @endif

    </div>

    {{-- EDIT MODAL --}}
    @if($showEditModal)
    <div class="fixed inset-0 z-50 flex items-start sm:items-center justify-center overflow-y-auto p-2 sm:p-4 bg-slate-900/60 backdrop-blur-sm" wire:click.self="$set('showEditModal', false)">
        <div class="my-auto flex w-full max-w-lg max-h-[calc(100dvh-1rem)] sm:max-h-[90vh] min-h-0 flex-col overflow-hidden bg-white dark:bg-slate-800 rounded-2xl shadow-2xl" @click.stop>
            <div class="px-4 sm:px-6 py-4 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between gap-3 shrink-0">
                <h3 class="text-lg font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:20px">edit</span>
                    Edit Profil Pelanggan
                </h3>
                <button wire:click="$set('showEditModal', false)" class="text-slate-400 hover:text-slate-600 dark:text-slate-400 dark:hover:text-slate-200 transition-colors">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:22px">close</span>
                </button>
            </div>
            <div class="px-4 sm:px-6 py-4 space-y-4 min-h-0 flex-1 overflow-y-auto">
                <div>
                    <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Nama <span class="text-red-500">*</span></label>
                    <input wire:model="edit_name" type="text" class="w-full px-4 py-2.5 border border-slate-200 dark:border-slate-600 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="Nama lengkap">
                    @error('edit_name') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Telepon / WhatsApp</label>
                        <input wire:model="edit_phone" type="text" class="w-full px-4 py-2.5 border border-slate-200 dark:border-slate-600 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="08xx...">
                        @error('edit_phone') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Email</label>
                        <input wire:model="edit_email" type="email" class="w-full px-4 py-2.5 border border-slate-200 dark:border-slate-600 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="email@domain.com">
                        @error('edit_email') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Status Akun</label>
                    <select wire:model="edit_status" class="w-full px-4 py-2.5 border border-slate-200 dark:border-slate-600 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100">
                        <option value="active">Aktif</option>
                        <option value="inactive">Nonaktif (Suspend)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                        Serial Number ONU / Modem (ONT)
                        <span class="text-xs text-slate-400 font-normal ml-1">(Contoh: ZTEGC1234567, FHTT980E4928)</span>
                    </label>
                    <input wire:model="edit_onu_sn" type="text" class="w-full px-4 py-2.5 border border-slate-200 dark:border-slate-600 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 font-mono uppercase dark:bg-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="Ketik Serial Number ONU...">
                    @error('edit_onu_sn') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Alamat</label>
                    <textarea wire:model="edit_address" rows="3" class="w-full px-4 py-2.5 border border-slate-200 dark:border-slate-600 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100 resize-none dark:bg-slate-900 dark:text-slate-100" placeholder="Alamat lengkap..."></textarea>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Latitude</label>
                        <input wire:model="edit_latitude" type="text" class="w-full px-4 py-2.5 border border-slate-200 dark:border-slate-600 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100" placeholder="-7.xxx">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Longitude</label>
                        <input wire:model="edit_longitude" type="text" class="w-full px-4 py-2.5 border border-slate-200 dark:border-slate-600 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100" placeholder="110.xxx">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Reseller / Owner</label>
                        <select wire:model="edit_reseller_id" class="w-full px-4 py-2.5 border border-slate-200 dark:border-slate-600 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100">
                            <option value="">-- Pilih Reseller --</option>
                            @foreach(\App\Models\User::whereHas('roles', fn($q) => $q->where('name', 'reseller'))->whereDoesntHave('roles', fn($q) => $q->where('name', 'customer'))->where('is_active', true)->orderBy('name')->get() as $user)
                                <option value="{{ $user->id }}">{{ $user->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Cabang (Branch)</label>
                        <select wire:model="edit_branch_id" class="w-full px-4 py-2.5 border border-slate-200 dark:border-slate-600 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100">
                            <option value="">-- Pilih Cabang --</option>
                            @foreach(\App\Models\Master\Branch::all() as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Catatan</label>
                    <textarea wire:model="edit_notes" rows="2" class="w-full px-4 py-2.5 border border-slate-200 dark:border-slate-600 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100 resize-none dark:bg-slate-900 dark:text-slate-100" placeholder="Catatan tambahan..."></textarea>
                </div>
            </div>
            <div class="px-4 sm:px-6 py-4 border-t border-slate-200 dark:border-slate-700 grid grid-cols-2 gap-2 shrink-0">
                <button wire:click="$set('showEditModal', false)" class="min-h-11 px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-sm font-semibold hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-700 transition-colors cursor-pointer">
                    Batal
                </button>
                <button wire:click="updateCustomer" class="min-h-11 px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold shadow transition-colors cursor-pointer">
                    Simpan Perubahan
                </button>
            </div>
        </div>
    </div>
    @endif

    {{-- EDIT SERVICE MODAL --}}
    @if($showEditServiceModal)
    <div class="fixed inset-0 z-50 flex items-start sm:items-center justify-center overflow-y-auto p-2 sm:p-4 bg-slate-900/60 backdrop-blur-sm" wire:click.self="$set('showEditServiceModal', false)">
        <div class="my-auto flex w-full max-w-lg max-h-[calc(100dvh-1rem)] sm:max-h-[90vh] min-h-0 flex-col overflow-hidden bg-white dark:bg-slate-800 rounded-2xl shadow-2xl" @click.stop>
            <div class="px-4 sm:px-6 py-4 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between gap-3 shrink-0">
                <h3 class="text-lg font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:20px">wifi_protected_setup</span>
                    Ganti Layanan / Paket
                </h3>
                <button wire:click="$set('showEditServiceModal', false)" class="text-slate-400 hover:text-slate-600 dark:text-slate-400 dark:hover:text-slate-200 transition-colors">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:22px">close</span>
                </button>
            </div>
            <div class="px-4 sm:px-6 py-4 space-y-4 min-h-0 flex-1 overflow-y-auto">
                <div>
                    <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Jenis Layanan</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label class="cursor-pointer">
                            <input type="radio" wire:model.live="edit_service_type" value="pppoe" class="peer sr-only dark:bg-slate-900 dark:text-slate-100">
                            <div class="px-4 py-3 rounded-xl border border-slate-200 dark:border-slate-700 text-center peer-checked:bg-indigo-50 dark:bg-indigo-900/30 peer-checked:border-indigo-500 peer-checked:text-indigo-700 dark:peer-checked:bg-indigo-900/30 dark:peer-checked:text-indigo-400 transition-all">
                                <span class="block font-bold">PPPoE</span>
                                <span class="text-xs text-slate-500 dark:text-slate-400">Rumahan / Broadband</span>
                            </div>
                        </label>
                        <label class="cursor-pointer">
                            <input type="radio" wire:model.live="edit_service_type" value="hotspot" class="peer sr-only dark:bg-slate-900 dark:text-slate-100">
                            <div class="px-4 py-3 rounded-xl border border-slate-200 dark:border-slate-700 text-center peer-checked:bg-indigo-50 dark:bg-indigo-900/30 peer-checked:border-indigo-500 peer-checked:text-indigo-700 dark:peer-checked:bg-indigo-900/30 dark:peer-checked:text-indigo-400 transition-all">
                                <span class="block font-bold">Hotspot</span>
                                <span class="text-xs text-slate-500 dark:text-slate-400">Voucher / Warkop</span>
                            </div>
                        </label>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Profil Paket</label>
                    <select wire:model="edit_service_profile_id" class="w-full px-4 py-2.5 border border-slate-200 dark:border-slate-600 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100">
                        <option value="">-- Pilih Paket Baru --</option>
                        @foreach(\App\Models\ISP\ServiceProfile::where('service_type', $edit_service_type)->get() as $profile)
                            <option value="{{ $profile->id }}">{{ $profile->name }} (Rp {{ number_format($profile->price, 0, ',', '.') }})</option>
                        @endforeach
                    </select>
                    @error('edit_service_profile_id') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Metode Autentikasi</label>
                    <select wire:model.live="edit_service_password_mode" class="w-full px-4 py-2.5 border border-slate-200 dark:border-slate-600 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100 mb-3 dark:bg-slate-900 dark:text-slate-100">
                        <option value="custom">Username & Password Berbeda</option>
                        <option value="same">Username = Password</option>
                    </select>
                </div>
                <div class="grid {{ $edit_service_password_mode === 'same' ? 'grid-cols-1' : 'grid-cols-1 sm:grid-cols-2' }} gap-4" x-data="{ copyToClipboard(text) { window.copyToClipboard(text, 'Tersalin ke clipboard!'); } }">
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Username</label>
                        <div class="relative">
                            <input wire:model.live="edit_service_username" x-ref="uname" type="text" class="w-full pl-4 pr-10 py-2.5 border border-slate-200 dark:border-slate-600 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="Username">
                            <button @click="copyToClipboard($refs.uname.value)" type="button" class="absolute right-2 top-1.5 p-1.5 text-slate-400 hover:text-indigo-600 transition-colors" title="Copy Username">
                                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">content_copy</span>
                            </button>
                        </div>
                        @error('edit_service_username') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                    </div>
                    
                    @if($edit_service_password_mode !== 'same')
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Password</label>
                        <div class="relative">
                            <input wire:model="edit_service_password" x-ref="pwd" type="text" class="w-full pl-4 pr-10 py-2.5 border border-slate-200 dark:border-slate-600 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="Password">
                            <button @click="copyToClipboard($refs.pwd.value)" type="button" class="absolute right-2 top-1.5 p-1.5 text-slate-400 hover:text-indigo-600 transition-colors" title="Copy Password">
                                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">content_copy</span>
                            </button>
                        </div>
                        @error('edit_service_password') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                    </div>
                    @endif
                </div>
                <div class="p-3 bg-amber-50 dark:bg-amber-900/30 rounded-xl border border-amber-200 dark:border-amber-800 text-sm text-amber-700 dark:text-amber-400">
                    <strong>Penting:</strong> Jika Anda mengubah jenis layanan (misal PPPoE ke Hotspot), akun lama di RADIUS akan otomatis dihapus dan diganti dengan yang baru.
                </div>
            </div>
            <div class="px-4 sm:px-6 py-4 border-t border-slate-200 dark:border-slate-700 grid grid-cols-2 gap-2 shrink-0">
                <button wire:click="$set('showEditServiceModal', false)" class="min-h-11 px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-sm font-semibold hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-700 transition-colors cursor-pointer">
                    Batal
                </button>
                <button wire:click="updateService" class="min-h-11 px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold shadow transition-colors cursor-pointer">
                    Simpan Layanan
                </button>
            </div>
        </div>
    </div>
    @endif


    {{-- MODAL GANTI WIFI --}}
    @if($showWifiModal)
    <div class="fixed inset-0 z-50 flex items-start sm:items-center justify-center overflow-y-auto p-2 sm:p-4 bg-slate-900/50 backdrop-blur-sm">
        <div class="my-auto flex w-full max-w-md max-h-[calc(100dvh-1rem)] sm:max-h-[90vh] min-h-0 flex-col overflow-hidden bg-white dark:bg-slate-800 rounded-xl shadow-xl transform transition-all">
            <div class="px-4 sm:px-5 py-4 border-b border-slate-100 dark:border-slate-700 flex items-center justify-between gap-3 shrink-0">
                <h3 class="text-lg font-bold text-slate-900 dark:text-slate-100">Ganti Nama/Pass WiFi</h3>
                <button wire:click="$set('showWifiModal', false)" class="text-slate-400 hover:text-slate-600 dark:text-slate-400">
                    <span class="material-symbols-outlined notranslate" translate="no">close</span>
                </button>
            </div>
            
            <form wire:submit.prevent="saveWifi" class="min-h-0 flex flex-col">
                <div class="p-4 sm:p-5 space-y-4 min-h-0 flex-1 overflow-y-auto">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Target WLAN</label>
                        <select wire:model.live="wlanTarget" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100">
                            <option value="1">WLAN 1 (Utama - 2.4GHz)</option>
                            <option value="5">WLAN 5 (Utama - 5GHz)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Nama WiFi (SSID)</label>
                        <input type="text" wire:model="wifiSsid" required class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100">
                        @error('wifiSsid') <span class="text-xs text-red-500">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Password Baru</label>
                        <input type="text" wire:model="wifiPassword" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Minimal 8 karakter. Biarkan sama jika tidak ingin mengganti sandi.</p>
                        @error('wifiPassword') <span class="text-xs text-red-500">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div class="px-4 sm:px-5 py-3 bg-slate-50 dark:bg-slate-900/50 border-t border-slate-100 dark:border-slate-700 grid grid-cols-2 gap-2 shrink-0">
                    <button type="button" wire:click="$set('showWifiModal', false)" class="min-h-11 px-3 py-2 text-sm font-medium text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 rounded-lg hover:bg-slate-50 dark:bg-slate-900/50">Batal</button>
                    <button type="submit" class="min-h-11 px-3 py-2 text-sm font-medium text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 flex items-center justify-center gap-2">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">send</span> Kirim ke Modem
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>



<script>
document.addEventListener('livewire:initialized', () => {
    let map = null;
    let customerMarker = null;

    window.submitCoordinatesToLivewire = function() {
        const latInput = document.getElementById('cust_lat_input');
        const lngInput = document.getElementById('cust_lng_input');
        const lat = latInput ? latInput.value.trim() : '';
        const lng = lngInput ? lngInput.value.trim() : '';

        if (!lat || !lng) {
            alert('Silakan klik pada peta terlebih dahulu untuk menentukan titik koordinat.');
            return;
        }

        @this.saveCoordinates(lat, lng);
    };

    window.detectCustomerGps = function() {
        if (!("geolocation" in navigator)) {
            alert("Browser tidak mendukung geolokasi.");
            return;
        }
        navigator.geolocation.getCurrentPosition(function(pos) {
            const lat = pos.coords.latitude.toFixed(6);
            const lng = pos.coords.longitude.toFixed(6);
            updatePinPosition(lat, lng, true);
        }, function(err) {
            alert("Gagal membaca GPS: " + (err.message || 'Izin lokasi ditolak'));
        }, { enableHighAccuracy: true, timeout: 10000 });
    };

    function updatePinPosition(lat, lng, panTo = false) {
        const latIn = document.getElementById('cust_lat_input');
        const lngIn = document.getElementById('cust_lng_input');
        if (latIn) latIn.value = lat;
        if (lngIn) lngIn.value = lng;

        if (customerMarker) {
            customerMarker.setLatLng([lat, lng]);
        } else if (map) {
            customerMarker = L.marker([lat, lng], { draggable: true }).addTo(map);
            customerMarker.on('dragend', function(e) {
                const pos = e.target.getLatLng();
                if (latIn) latIn.value = pos.lat.toFixed(6);
                if (lngIn) lngIn.value = pos.lng.toFixed(6);
            });
        }
        if (panTo && map) {
            map.setView([lat, lng], 17);
        }
    }

    function initMap() {
        if (typeof L === 'undefined') {
            setTimeout(initMap, 100);
            return;
        }
        const mapEl = document.getElementById('customer-map');
        if (!mapEl) return;
        
        if (map !== null) {
            map.invalidateSize();
            return;
        }
        
        let hasCoords = {{ ($customer->latitude && $customer->longitude) ? 'true' : 'false' }};
        let lat = {{ $customer->latitude ? (float)$customer->latitude : -6.800278 }};
        let lng = {{ $customer->longitude ? (float)$customer->longitude : 105.939159 }};
        let zoom = hasCoords ? 17 : 14;
        
        map = L.map('customer-map').setView([lat, lng], zoom);
        
        let osm = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors'
        });
        
        let googleSat = L.tileLayer('https://mt{s}.google.com/vt/lyrs=y&x={x}&y={y}&z={z}', {
            maxZoom: 20,
            subdomains: ['0', '1', '2', '3']
        });
        
        googleSat.addTo(map);
        
        L.control.layers({
            "Satellite (Google)": googleSat,
            "Street (OSM)": osm
        }).addTo(map);
        
        if (hasCoords) {
            customerMarker = L.marker([lat, lng], { draggable: true }).addTo(map).bindPopup("{{ $customer->name }}");
            customerMarker.on('dragend', function(e) {
                const pos = e.target.getLatLng();
                const latIn = document.getElementById('cust_lat_input');
                const lngIn = document.getElementById('cust_lng_input');
                if (latIn) latIn.value = pos.lat.toFixed(6);
                if (lngIn) lngIn.value = pos.lng.toFixed(6);
            });
        }

        // Click on map to place/move pin
        map.on('click', function(e) {
            updatePinPosition(e.latlng.lat.toFixed(6), e.latlng.lng.toFixed(6), false);
        });

        setTimeout(() => { if (map) map.invalidateSize(); }, 300);
        setTimeout(() => { if (map) map.invalidateSize(); }, 800);
    }
    
    initMap();
    
    Livewire.hook('commit', ({ succeed }) => {
        succeed(() => {
            setTimeout(() => {
                initMap();
            }, 50);
        });
    });
});
</script>
@include('livewire.isp.partials.cash-renewal-modal')
</div>

