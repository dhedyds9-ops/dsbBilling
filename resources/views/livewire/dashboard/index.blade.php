<div class="space-y-6 pb-10" wire:poll.300s="loadData">
    {{-- A. HEADER SECTION --}}
    <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <div class="hidden md:flex items-center gap-2 px-3 py-1.5 {{ ($kpi['network']['router_offline'] ?? 0) > 0 || ($kpi['network']['onu_los'] ?? 0) > 0 ? 'bg-amber-50 dark:bg-amber-900/20 text-amber-700 dark:text-amber-400 border-amber-200 dark:border-amber-800' : 'bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 border-green-200 dark:border-green-800' }} rounded-lg text-sm font-medium border">
                <span class="relative flex h-2 w-2">
                  <span class="animate-ping absolute inline-flex h-full w-full rounded-full {{ ($kpi['network']['router_offline'] ?? 0) > 0 || ($kpi['network']['onu_los'] ?? 0) > 0 ? 'bg-amber-400' : 'bg-green-400' }} opacity-75"></span>
                  <span class="relative inline-flex rounded-full h-2 w-2 {{ ($kpi['network']['router_offline'] ?? 0) > 0 || ($kpi['network']['onu_los'] ?? 0) > 0 ? 'bg-amber-500' : 'bg-green-500' }}"></span>
                </span>
                {{ ($kpi['network']['router_offline'] ?? 0) > 0 || ($kpi['network']['onu_los'] ?? 0) > 0 ? 'Perlu Perhatian' : 'System Healthy' }}
            </div>
            
            <select wire:model="dateRange" wire:change="setDateRange($event.target.value)" class="px-4 py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-primary-500 dark:bg-slate-900 dark:text-slate-100">
                <option value="today">Hari Ini</option>
                <option value="yesterday">Kemarin</option>
                <option value="this_week">Minggu Ini</option>
                <option value="last_week">Minggu Lalu</option>
                <option value="this_month">Bulan Ini</option>
                <option value="last_month">Bulan Lalu</option>
            </select>
            <div class="px-4 py-2 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 rounded-lg text-sm font-medium border border-slate-200 dark:border-slate-700 flex items-center gap-2"
                x-data="{
                    time: '',
                    fmt() {
                        const d = new Date();
                        const days = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];
                        const months = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
                        const hh = String(d.getHours()).padStart(2,'0');
                        const mm = String(d.getMinutes()).padStart(2,'0');
                        return days[d.getDay()] + ', ' + d.getDate() + ' ' + months[d.getMonth()] + ' ' + d.getFullYear() + ' ' + hh + ':' + mm;
                    }
                }"
                x-init="time = fmt(); setInterval(() => time = fmt(), 10000)">
                <span class="material-symbols-outlined" style="font-size: 18px;">schedule</span>
                <span x-text="time">{{ date('l, d F Y H:i') }}</span>
            </div>
        </div>
    </div>

    {{-- QUICK ACTION BAR --}}
    <div class="flex flex-wrap items-center gap-2 p-3 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm">
        <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider ml-2 mr-1 flex items-center gap-1">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">bolt</span>
            Aksi Cepat
        </span>
        <a href="{{ route('crm.customers.index') }}" class="inline-flex items-center justify-center p-2 sm:px-3 sm:py-1.5 bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-900/30 dark:hover:bg-indigo-800/50 text-indigo-700 dark:text-indigo-300 rounded-lg text-sm font-semibold transition-all duration-200 cursor-pointer hover:shadow-sm hover:-translate-y-px" title="Pelanggan">
            <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:15px">person_add</span>
            <span class="hidden sm:inline">Pelanggan</span>
        </a>
        <a href="{{ route('isp.pppoe-users.index') }}" class="inline-flex items-center justify-center p-2 sm:px-3 sm:py-1.5 bg-sky-50 hover:bg-sky-100 dark:bg-sky-900/30 dark:hover:bg-sky-800/50 text-sky-700 dark:text-sky-300 rounded-lg text-sm font-semibold transition-all duration-200 cursor-pointer hover:shadow-sm hover:-translate-y-px" title="PPPoE">
            <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:15px">router</span>
            <span class="hidden sm:inline">PPPoE</span>
        </a>
        <a href="{{ route('isp.hotspot-users.index') }}" class="inline-flex items-center justify-center p-2 sm:px-3 sm:py-1.5 bg-orange-50 hover:bg-orange-100 dark:bg-orange-900/30 dark:hover:bg-orange-800/50 text-orange-700 dark:text-orange-300 rounded-lg text-sm font-semibold transition-all duration-200 cursor-pointer hover:shadow-sm hover:-translate-y-px" title="Hotspot">
            <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:15px">wifi_tethering</span>
            <span class="hidden sm:inline">Hotspot</span>
        </a>
        <a href="{{ route('billing.invoices.create') }}" class="inline-flex items-center justify-center p-2 sm:px-3 sm:py-1.5 bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-900/30 dark:hover:bg-emerald-800/50 text-emerald-700 dark:text-emerald-300 rounded-lg text-sm font-semibold transition-all duration-200 cursor-pointer hover:shadow-sm hover:-translate-y-px" title="Buat Tagihan">
            <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:15px">receipt_long</span>
            <span class="hidden sm:inline">Buat Tagihan</span>
        </a>
        <a href="{{ route('isp.routers.index') }}" class="inline-flex items-center justify-center p-2 sm:px-3 sm:py-1.5 bg-purple-50 hover:bg-purple-100 dark:bg-purple-900/30 dark:hover:bg-purple-800/50 text-purple-700 dark:text-purple-300 rounded-lg text-sm font-semibold transition-all duration-200 cursor-pointer hover:shadow-sm hover:-translate-y-px" title="Router">
            <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:15px">device_hub</span>
            <span class="hidden sm:inline">Router</span>
        </a>
    </div>

    {{-- B. KPI CARDS --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">

        {{-- Card: Pelanggan --}}
        <div class="relative overflow-hidden min-w-0 rounded-xl border border-indigo-200 dark:border-indigo-800/60 shadow-md bg-gradient-to-br from-indigo-50 to-white dark:from-indigo-950/50 dark:to-slate-800 group hover:shadow-lg transition-all">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-indigo-500 to-blue-400"></div>
            <div class="absolute top-3 right-3 opacity-10 text-indigo-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                <span class="material-symbols-outlined" style="font-size:56px">group</span>
            </div>
            <div class="p-4 pt-5 min-w-0">
                <h3 class="text-xs font-bold text-indigo-500 dark:text-indigo-400 uppercase tracking-widest mb-2">Pelanggan</h3>
                <div class="text-3xl xl:text-4xl font-black text-indigo-700 dark:text-indigo-300 mb-3 truncate">{{ number_format($kpi['customer']['total'] ?? 0) }}</div>
                <div class="grid grid-cols-3 gap-1.5">
                    <a href="{{ route('crm.customers.index') }}" class="min-w-0 rounded-lg px-1.5 py-1.5 bg-emerald-100 dark:bg-emerald-900/50 hover:bg-emerald-200 dark:hover:bg-emerald-800/70 transition-colors text-center">
                        <span class="block text-emerald-700 dark:text-emerald-400 font-semibold text-[11px] xl:text-xs truncate">Aktif</span>
                        <span class="block text-emerald-800 dark:text-emerald-300 font-black text-xs xl:text-sm truncate">{{ $kpi['customer']['active'] ?? 0 }}</span>
                    </a>
                    <a href="{{ route('crm.customers.index') }}" class="min-w-0 rounded-lg px-1.5 py-1.5 bg-red-100 dark:bg-red-900/50 hover:bg-red-200 dark:hover:bg-red-800/70 transition-colors text-center">
                        <span class="block text-red-600 dark:text-red-400 font-semibold text-[11px] xl:text-xs truncate">Suspend</span>
                        <span class="block text-red-700 dark:text-red-300 font-black text-xs xl:text-sm truncate">{{ $kpi['customer']['suspend'] ?? 0 }}</span>
                    </a>
                    <div class="min-w-0 rounded-lg px-1.5 py-1.5 bg-blue-100 dark:bg-blue-900/50 text-center">
                        <span class="block text-blue-600 dark:text-blue-400 font-semibold text-[11px] xl:text-xs truncate">Baru</span>
                        <span class="block text-blue-700 dark:text-blue-300 font-black text-xs xl:text-sm truncate">+{{ $kpi['customer']['new'] ?? 0 }}</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Card: Layanan Internet --}}
        <div class="relative overflow-hidden min-w-0 rounded-xl border border-sky-200 dark:border-sky-800/60 shadow-md bg-gradient-to-br from-sky-50 to-white dark:from-sky-950/50 dark:to-slate-800 group hover:shadow-lg transition-all">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-sky-500 to-cyan-400"></div>
            <div class="absolute top-3 right-3 opacity-10 text-sky-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                <span class="material-symbols-outlined" style="font-size:56px">wifi</span>
            </div>
            <div class="p-4 pt-5 min-w-0">
                <h3 class="text-xs font-bold text-sky-500 dark:text-sky-400 uppercase tracking-widest mb-2">Layanan Internet</h3>
                <div class="text-3xl xl:text-4xl font-black text-sky-700 dark:text-sky-300 mb-3 truncate">
                    {{ number_format(($kpi['service']['pppoe_online'] ?? 0) + ($kpi['service']['hotspot_online'] ?? 0)) }}
                    <span class="text-sm font-normal text-sky-500">online</span>
                </div>
                <div class="grid grid-cols-3 gap-1.5">
                    <a href="{{ route('isp.pppoe-users.index') }}" class="min-w-0 rounded-lg px-1.5 py-1.5 bg-blue-100 dark:bg-blue-900/50 hover:bg-blue-200 dark:hover:bg-blue-800/70 transition-colors text-center" title="PPPoE Online">
                        <span class="block text-blue-600 dark:text-blue-400 font-semibold text-[11px] xl:text-xs truncate">PPPoE</span>
                        <span class="block text-blue-700 dark:text-blue-300 font-black text-xs xl:text-sm truncate">{{ $kpi['service']['pppoe_online'] ?? 0 }}</span>
                    </a>
                    <a href="{{ route('isp.pppoe-users.index') }}" class="min-w-0 rounded-lg px-1.5 py-1.5 bg-slate-200 dark:bg-slate-700/60 hover:bg-slate-300 dark:hover:bg-slate-600/70 transition-colors text-center" title="PPPoE Offline">
                        <span class="block text-slate-500 dark:text-slate-400 font-semibold text-[11px] xl:text-xs truncate">Off</span>
                        <span class="block text-slate-700 dark:text-slate-300 font-black text-xs xl:text-sm truncate">{{ $kpi['service']['pppoe_offline'] ?? 0 }}</span>
                    </a>
                    <a href="{{ route('isp.hotspot-users.index') }}" class="min-w-0 rounded-lg px-1.5 py-1.5 bg-orange-100 dark:bg-orange-900/50 hover:bg-orange-200 dark:hover:bg-orange-800/70 transition-colors text-center" title="Hotspot Online">
                        <span class="block text-orange-600 dark:text-orange-400 font-semibold text-[11px] xl:text-xs truncate">Hotspot</span>
                        <span class="block text-orange-700 dark:text-orange-300 font-black text-xs xl:text-sm truncate">{{ $kpi['service']['hotspot_online'] ?? 0 }}</span>
                    </a>
                </div>
            </div>
        </div>

        {{-- Card: Billing --}}
        @php
            $fmtBillingCompact = function ($value): string {
                $amount = (float) ($value ?? 0);
                if ($amount >= 1000000) {
                    return number_format($amount / 1000000, 1) . 'Jt';
                }
                return number_format($amount, 0, ',', '.');
            };
        @endphp
        <div class="relative overflow-hidden min-w-0 rounded-xl border border-emerald-200 dark:border-emerald-800/60 shadow-md bg-gradient-to-br from-emerald-50 to-white dark:from-emerald-950/50 dark:to-slate-800 group hover:shadow-lg transition-all">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-emerald-500 to-teal-400"></div>
            <div class="absolute top-3 right-3 opacity-10 text-emerald-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                <span class="material-symbols-outlined" style="font-size:56px">account_balance_wallet</span>
            </div>
            <div class="p-4 pt-5 min-w-0">
                <h3 class="text-xs font-bold text-emerald-500 dark:text-emerald-400 uppercase tracking-widest mb-2">Tagihan Periode Ini</h3>
                <div class="text-xl xl:text-2xl font-black text-emerald-700 dark:text-emerald-300 mb-3 truncate" title="Rp {{ number_format($kpi['billing']['tagihan'] ?? 0, 0, ',', '.') }}">Rp {{ number_format($kpi['billing']['tagihan'] ?? 0, 0, ',', '.') }}</div>
                <div class="grid grid-cols-3 gap-1.5">
                    <a href="{{ route('billing.invoices.index') }}" class="min-w-0 rounded-lg px-1.5 py-1.5 bg-emerald-100 dark:bg-emerald-900/50 hover:bg-emerald-200 dark:hover:bg-emerald-800/70 transition-colors text-center" title="Lunas: Rp {{ number_format($kpi['billing']['paid'] ?? 0, 0, ',', '.') }}">
                        <span class="block text-emerald-700 dark:text-emerald-400 font-semibold text-[11px] xl:text-xs truncate">Lunas</span>
                        <span class="block text-emerald-800 dark:text-emerald-300 font-black text-xs xl:text-sm truncate">{{ $fmtBillingCompact($kpi['billing']['paid'] ?? 0) }}</span>
                    </a>
                    <a href="{{ route('billing.invoices.index') }}" class="min-w-0 rounded-lg px-1.5 py-1.5 bg-amber-100 dark:bg-amber-900/50 hover:bg-amber-200 dark:hover:bg-amber-800/70 transition-colors text-center" title="Belum: Rp {{ number_format($kpi['billing']['unpaid'] ?? 0, 0, ',', '.') }}">
                        <span class="block text-amber-600 dark:text-amber-400 font-semibold text-[11px] xl:text-xs truncate">Belum</span>
                        <span class="block text-amber-700 dark:text-amber-300 font-black text-xs xl:text-sm truncate">{{ $fmtBillingCompact($kpi['billing']['unpaid'] ?? 0) }}</span>
                    </a>
                    <a href="{{ route('billing.invoices.index') }}" class="min-w-0 rounded-lg px-1.5 py-1.5 bg-red-100 dark:bg-red-900/50 hover:bg-red-200 dark:hover:bg-red-800/70 transition-colors text-center" title="Overdue: Rp {{ number_format($kpi['billing']['overdue'] ?? 0, 0, ',', '.') }}">
                        <span class="block text-red-600 dark:text-red-400 font-semibold text-[11px] xl:text-xs truncate">Overdue</span>
                        <span class="block text-red-700 dark:text-red-300 font-black text-xs xl:text-sm truncate">{{ $fmtBillingCompact($kpi['billing']['overdue'] ?? 0) }}</span>
                    </a>
                </div>
            </div>
        </div>

        {{-- Card: Voucher --}}
        <div class="relative overflow-hidden min-w-0 rounded-xl border border-orange-200 dark:border-orange-800/60 shadow-md bg-gradient-to-br from-orange-50 to-white dark:from-orange-950/50 dark:to-slate-800 group hover:shadow-lg transition-all">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-orange-500 to-amber-400"></div>
            <div class="absolute top-3 right-3 opacity-10 text-orange-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                <span class="material-symbols-outlined" style="font-size:56px">confirmation_number</span>
            </div>
            <div class="p-4 pt-5 min-w-0">
                <h3 class="text-xs font-bold text-orange-500 dark:text-orange-400 uppercase tracking-widest mb-2">Penjualan Voucher</h3>
                <div class="text-xl xl:text-2xl font-black text-orange-700 dark:text-orange-300 mb-3 truncate" title="Rp {{ number_format($kpi['voucher']['revenue'] ?? 0, 0, ',', '.') }}">Rp {{ number_format($kpi['voucher']['revenue'] ?? 0, 0, ',', '.') }}</div>
                <div class="grid grid-cols-2 gap-1.5">
                    <a href="{{ route('isp.vouchers.index') }}" class="min-w-0 rounded-lg px-1.5 py-1.5 bg-orange-100 dark:bg-orange-900/50 hover:bg-orange-200 dark:hover:bg-orange-800/70 transition-colors text-center">
                        <span class="block text-orange-700 dark:text-orange-400 font-semibold text-[11px] xl:text-xs truncate">Terjual</span>
                        <span class="block text-orange-800 dark:text-orange-300 font-black text-xs xl:text-sm truncate">{{ number_format($kpi['voucher']['sold'] ?? 0, 0, ',', '.') }}</span>
                    </a>
                    <a href="{{ route('isp.vouchers.index') }}" class="min-w-0 rounded-lg px-1.5 py-1.5 bg-slate-100 dark:bg-slate-700/50 hover:bg-slate-200 dark:hover:bg-slate-600/70 transition-colors text-center">
                        <span class="block text-slate-700 dark:text-slate-400 font-semibold text-[11px] xl:text-xs truncate">Tersedia</span>
                        <span class="block text-slate-800 dark:text-slate-300 font-black text-xs xl:text-sm truncate">{{ number_format($kpi['voucher']['available'] ?? 0, 0, ',', '.') }}</span>
                    </a>
                </div>
            </div>
        </div>

        {{-- Card: PON & Akses --}}
        <div class="relative overflow-hidden min-w-0 rounded-xl border border-purple-200 dark:border-purple-800/60 shadow-md bg-gradient-to-br from-purple-50 to-white dark:from-purple-950/50 dark:to-slate-800 group hover:shadow-lg transition-all">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-purple-500 to-violet-400"></div>
            <div class="absolute top-3 right-3 opacity-10 text-purple-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                <span class="material-symbols-outlined" style="font-size:56px">hub</span>
            </div>
            <div class="p-4 pt-5 min-w-0">
                <h3 class="text-xs font-bold text-purple-500 dark:text-purple-400 uppercase tracking-widest mb-2">PON & Akses</h3>
                <div class="text-3xl xl:text-4xl font-black text-purple-700 dark:text-purple-300 mb-3 truncate">
                    {{ number_format($kpi['network']['onu_online'] ?? 0) }}
                    <span class="text-sm font-normal text-purple-500">/ {{ number_format($kpi['network']['onu_total'] ?? 0) }} ONU</span>
                </div>
                <div class="grid grid-cols-3 gap-1.5">
                    <a href="{{ route('isp.routers.index') }}" class="min-w-0 rounded-lg px-1.5 py-1.5 bg-violet-100 dark:bg-violet-900/50 hover:bg-violet-200 dark:hover:bg-violet-800/70 transition-colors text-center" title="Router Online / Total">
                        <span class="block text-violet-600 dark:text-violet-400 font-semibold text-[11px] xl:text-xs truncate">Router</span>
                        <span class="block text-violet-700 dark:text-violet-300 font-black text-xs xl:text-sm truncate">{{ $kpi['network']['router_online'] ?? 0 }}/{{ $kpi['network']['router_total'] ?? 0 }}</span>
                    </a>
                    <a href="{{ route('isp.olts.index') }}" class="min-w-0 rounded-lg px-1.5 py-1.5 bg-emerald-100 dark:bg-emerald-900/50 hover:bg-emerald-200 dark:hover:bg-emerald-800/70 transition-colors text-center" title="OLT Aktif / Total">
                        <span class="block text-emerald-600 dark:text-emerald-400 font-semibold text-[11px] xl:text-xs truncate">OLT</span>
                        <span class="block text-emerald-700 dark:text-emerald-300 font-black text-xs xl:text-sm truncate">{{ $kpi['network']['olt_online'] ?? 0 }}/{{ $kpi['network']['olt_total'] ?? 0 }}</span>
                    </a>
                    <a href="{{ route('isp.onus.index') }}" class="min-w-0 rounded-lg px-1.5 py-1.5 bg-red-100 dark:bg-red-900/50 hover:bg-red-200 dark:hover:bg-red-800/70 transition-colors text-center" title="ONU Status LOS">
                        <span class="block text-red-600 dark:text-red-400 font-semibold text-[11px] xl:text-xs truncate">LOS</span>
                        <span class="block text-red-700 dark:text-red-300 font-black text-xs xl:text-sm truncate">{{ $kpi['network']['onu_los'] ?? 0 }}</span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    {{-- C. NETWORK TRAFFIC & HEALTH --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        
        <!-- Main Traffic Chart -->
        <div class="lg:col-span-2 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm p-5">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 dark:text-slate-100">Live Traffic Monitoring</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Rerata lalu lintas throughput router MikroTik (Mbps)</p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="px-2.5 py-1 bg-emerald-50 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 text-xs font-semibold rounded-md border border-emerald-200 dark:border-emerald-800 flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                        Realtime Log
                    </span>
                </div>
            </div>
            <div id="trafficChart" class="w-full h-72"></div>
        </div>

        <!-- Network Health & RADIUS Performance -->
        <div class="space-y-6">
            <!-- Informasi Layanan & Kuota (SaaS & Core) -->
            <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-700/80 flex items-center justify-between bg-slate-50/50 dark:bg-slate-800/80">
                    <div class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <h2 class="text-sm font-bold text-slate-800 dark:text-slate-100 tracking-wide">INFORMASI LAYANAN</h2>
                    </div>
                    @if(!empty($licenseInfo['package']))
                        <span class="px-2 py-0.5 text-[11px] font-bold rounded {{ ($licenseInfo['valid'] ?? false) ? 'bg-indigo-50 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800' : 'bg-amber-50 dark:bg-amber-900/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800' }}">
                            {{ $licenseInfo['package'] }}
                        </span>
                    @endif
                </div>

                <div class="divide-y divide-slate-100 dark:divide-slate-700/60 text-xs">
                    <!-- 1. CORE RADIUS -->
                    <div class="px-5 py-3 flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2 1.5 3 3.5 3h9c2 0 3.5-1 3.5-3V7c0-2-1.5-3-3.5-3h-9C5.5 4 4 5 4 7zm0 5h16M4 12c0 2 1.5 3 3.5 3h9c2 0 3.5-1 3.5-3"/>
                            </svg>
                            <span class="font-bold text-slate-700 dark:text-slate-300">CORE RADIUS</span>
                        </div>
                        <div class="flex items-center gap-2">
                            @if($systemInfo['radius_running'] ?? true)
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-500 text-white shadow-sm">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    Running
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-rose-500 text-white shadow-sm">
                                    Stopped
                                </span>
                            @endif

                            @if(auth()->user()?->isSuperAdmin())
                            <button wire:click="restartRadius" wire:loading.attr="disabled" type="button" class="inline-flex items-center gap-1 px-2 py-0.5 rounded border border-slate-300 dark:border-slate-600 text-[10px] font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 transition active:scale-95">
                                <svg wire:loading.remove wire:target="restartRadius" class="w-3 h-3 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                <svg wire:loading wire:target="restartRadius" class="w-3 h-3 text-slate-500 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                                RESTART
                            </button>
                            @endif
                        </div>
                    </div>

                    <!-- 2. MIKROTIK ROUTERS -->
                    @php
                        $routerTotal = $kpi['network']['router_total'] ?? ($systemInfo['router_total'] ?? 0);
                        $maxRouters = (int) ($licenseInfo['max_routers'] ?? 0);
                        $routerRemaining = $maxRouters > 0 ? max(0, $maxRouters - $routerTotal) : 0;
                        $routerPct = $maxRouters > 0 ? min(100, round(($routerTotal / $maxRouters) * 100)) : 0;
                    @endphp
                    <div class="px-5 py-3">
                        <div class="flex items-center justify-between mb-1.5">
                            <div class="flex items-center gap-2.5">
                                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01"/></svg>
                                <span class="font-bold text-slate-700 dark:text-slate-300">MIKROTIK</span>
                            </div>
                            <span class="font-semibold text-slate-700 dark:text-slate-200">
                                <span class="text-emerald-600 dark:text-emerald-400 font-bold">{{ $routerTotal }} Router</span>
                                <span class="text-slate-400 mx-1">|</span>
                                <span class="text-slate-500 dark:text-slate-400">{{ $maxRouters > 0 ? ($routerRemaining . ' Kuota Sisa') : 'Tanpa Batas / N/A' }}</span>
                            </span>
                        </div>
                        <div class="w-full bg-slate-100 dark:bg-slate-700 rounded-full h-1.5">
                            <div class="bg-emerald-500 h-1.5 rounded-full transition-all duration-500" style="width: {{ max(4, $routerPct) }}%"></div>
                        </div>
                    </div>

                    <!-- 3. SESSION ONLINE -->
                    @php
                        $activeSessions = $kpi['service']['total_online'] ?? ($systemInfo['radius_active_sessions'] ?? 0);
                        $maxUsers = (int) ($licenseInfo['max_users'] ?? 0);
                        $sessionRemaining = $maxUsers > 0 ? max(0, $maxUsers - $activeSessions) : 0;
                        $sessionPct = $maxUsers > 0 ? min(100, round(($activeSessions / $maxUsers) * 100)) : 0;
                    @endphp
                    <div class="px-5 py-3">
                        <div class="flex items-center justify-between mb-1.5">
                            <div class="flex items-center gap-2.5">
                                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9"/></svg>
                                <span class="font-bold text-slate-700 dark:text-slate-300">SESSION</span>
                            </div>
                            <span class="font-semibold text-slate-700 dark:text-slate-200">
                                <span class="text-emerald-600 dark:text-emerald-400 font-bold">{{ number_format($activeSessions) }} Online</span>
                                <span class="text-slate-400 mx-1">|</span>
                                <span class="text-slate-500 dark:text-slate-400">{{ $maxUsers > 0 ? (number_format($sessionRemaining) . ' Kuota Sisa') : 'Kuota N/A' }}</span>
                            </span>
                        </div>
                        <div class="w-full bg-slate-100 dark:bg-slate-700 rounded-full h-1.5">
                            <div class="bg-emerald-500 h-1.5 rounded-full transition-all duration-500" style="width: {{ max(4, $sessionPct) }}%"></div>
                        </div>
                    </div>

                    <!-- 4. PELANGGAN -->
                    @php
                        $custTotal = $kpi['customer']['total'] ?? 0;
                        $custPct = $maxUsers > 0 ? min(100, round(($custTotal / $maxUsers) * 100)) : 0;
                    @endphp
                    <div class="px-5 py-3">
                        <div class="flex items-center justify-between mb-1.5">
                            <div class="flex items-center gap-2.5">
                                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                                <span class="font-bold text-slate-700 dark:text-slate-300">PELANGGAN</span>
                            </div>
                            <span class="font-semibold text-slate-700 dark:text-slate-200">
                                <span class="text-emerald-600 dark:text-emerald-400 font-bold">{{ number_format($custTotal) }} Terdaftar</span>
                                <span class="text-slate-400 mx-1">|</span>
                                <span class="text-slate-500 dark:text-slate-400">{{ $maxUsers > 0 ? ('Maks ' . number_format($maxUsers)) : 'Maks N/A' }}</span>
                            </span>
                        </div>
                        <div class="w-full bg-slate-100 dark:bg-slate-700 rounded-full h-1.5">
                            <div class="bg-emerald-500 h-1.5 rounded-full transition-all duration-500" style="width: {{ max(4, $custPct) }}%"></div>
                        </div>
                    </div>

                    <!-- 5. VOUCHER -->
                    <div class="px-5 py-3 flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                            <span class="font-bold text-slate-700 dark:text-slate-300">VOUCHER</span>
                        </div>
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md font-bold text-xs bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800">
                            {{ number_format($kpi['voucher']['available'] ?? 0) }} Tersedia
                        </span>
                    </div>

                    <!-- 6. GENIEACS TR-069 & DATABASE -->
                    <div class="px-5 py-3 flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z"/></svg>
                            <span class="font-bold text-slate-700 dark:text-slate-300">TR-069 / ACS</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-semibold text-slate-700 dark:text-slate-300 font-mono">{{ $systemInfo['acs_online_count'] ?? 0 }} / {{ $systemInfo['acs_device_count'] ?? 0 }} CPE Online</span>
                            <span class="w-1.5 h-1.5 rounded-full {{ ($systemInfo['acs_online_count'] ?? 0) > 0 ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                        </div>
                    </div>

                    <!-- 7. JATUH TEMPO -->
                    <div class="px-5 py-3 flex items-center justify-between bg-slate-50/70 dark:bg-slate-850">
                        <div class="flex items-center gap-2.5">
                            <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            <span class="font-bold text-slate-700 dark:text-slate-300">LISENSI</span>
                        </div>
                        @php
                            $licenseValid = (bool) ($licenseInfo['valid'] ?? false);
                            $expiryRaw = $licenseInfo['expires_at'] ?? null;
                            if ($licenseValid) {
                                $expiryFormatted = $expiryRaw ? \Illuminate\Support\Carbon::parse($expiryRaw)->translatedFormat('d F Y') : 'Aktif / Lifetime';
                            } else {
                                $expiryFormatted = ($licenseInfo['status'] ?? '') === 'missing_key' ? 'Belum Dikonfigurasi' : 'Tidak Terverifikasi';
                            }
                        @endphp
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-md text-xs font-bold {{ $licenseValid ? 'bg-emerald-600' : 'bg-amber-600' }} text-white shadow-sm">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            {{ $expiryFormatted }}
                        </span>
                    </div>
                </div>
            </div>

            <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm p-5">
                <h2 class="text-base font-bold text-slate-900 dark:text-slate-100 mb-4">Statistik Sesi & Autentikasi</h2>
                <div class="space-y-4">
                    @php
                        $pppoePct = ($kpi['service']['pppoe_total'] ?? 0) > 0 
                            ? round((($kpi['service']['pppoe_online'] ?? 0) / $kpi['service']['pppoe_total']) * 100, 1) 
                            : 0;
                        $hotspotPct = ($kpi['service']['hotspot_total'] ?? 0) > 0 
                            ? round((($kpi['service']['hotspot_online'] ?? 0) / $kpi['service']['hotspot_total']) * 100, 1) 
                            : 0;
                    @endphp
                    <div>
                        <div class="flex justify-between text-xs mb-1">
                            <span class="text-slate-600 dark:text-slate-400">Sesi PPPoE Aktif</span>
                            <span class="text-blue-600 font-semibold">{{ $kpi['service']['pppoe_online'] ?? 0 }} / {{ $kpi['service']['pppoe_total'] ?? 0 }} ({{ $pppoePct }}%)</span>
                        </div>
                        <div class="w-full bg-slate-100 dark:bg-slate-700 rounded-full h-1.5">
                            <div class="bg-blue-500 h-1.5 rounded-full transition-all duration-500" style="width: {{ min(100, $pppoePct) }}%"></div>
                        </div>
                    </div>
                    <div>
                        <div class="flex justify-between text-xs mb-1">
                            <span class="text-slate-600 dark:text-slate-400">Sesi Hotspot Aktif</span>
                            <span class="text-orange-600 font-semibold">{{ $kpi['service']['hotspot_online'] ?? 0 }} / {{ $kpi['service']['hotspot_total'] ?? 0 }} ({{ $hotspotPct }}%)</span>
                        </div>
                        <div class="w-full bg-slate-100 dark:bg-slate-700 rounded-full h-1.5">
                            <div class="bg-orange-500 h-1.5 rounded-full transition-all duration-500" style="width: {{ min(100, $hotspotPct) }}%"></div>
                        </div>
                    </div>
                    <div class="pt-2 grid grid-cols-2 gap-4 border-t border-slate-100 dark:border-slate-700">
                        <div>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">Total Sesi Aktif</span>
                            <span class="block text-base font-bold text-slate-900 dark:text-slate-100">{{ number_format($kpi['service']['total_online'] ?? 0) }}</span>
                        </div>
                        <div>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">Paket Acct Hari Ini</span>
                            <span class="block text-base font-bold text-slate-900 dark:text-slate-100">{{ number_format($systemInfo['radius_acct_today'] ?? 0) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- D. BILLING & ANALYTICS --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Revenue Overview -->
        <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm p-5">
            <h2 class="text-base font-bold text-slate-900 dark:text-slate-100 mb-1">Tren Tagihan & Pembayaran</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mb-4">Perbandingan nominal lunas vs belum lunas (Rupiah)</p>
            <div id="revenueChart" class="w-full h-64"></div>
        </div>

        <!-- Distribution & System Alerts -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm p-5">
                <h2 class="text-base font-bold text-slate-900 dark:text-slate-100 mb-1">Distribusi Layanan</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mb-4">Akun PPPoE · Hotspot &amp; voucher terjual</p>
                <div id="customerChart" class="w-full h-48"></div>
            </div>

            <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm p-5 flex flex-col">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-base font-bold text-slate-900 dark:text-slate-100">Peringatan Sistem</h2>
                    @if(count($alerts ?? []) > 0)
                        <span class="px-2 py-0.5 bg-red-100 dark:bg-red-900/50 text-red-600 rounded text-xs font-semibold">{{ count($alerts) }} Peringatan</span>
                    @else
                        <span class="px-2 py-0.5 bg-green-100 dark:bg-green-900/50 text-green-600 rounded text-xs font-semibold">Normal</span>
                    @endif
                </div>
                <div class="flex-1 space-y-3 overflow-y-auto pr-1">
                    @forelse($alerts ?? [] as $alert)
                    <div class="p-3 {{ ($alert['level'] ?? '') === 'red' ? 'bg-red-50 dark:bg-red-900/10 border-red-200 dark:border-red-900/30' : 'bg-amber-50 dark:bg-amber-900/10 border-amber-200 dark:border-amber-900/30' }} border rounded-lg">
                        <div class="flex items-start gap-2">
                            <span class="material-symbols-outlined notranslate text-{{ ($alert['level'] ?? '') === 'red' ? 'red' : 'amber' }}-500 text-[18px] mt-0.5" translate="no">
                                {{ ($alert['level'] ?? '') === 'red' ? 'error' : 'warning' }}
                            </span>
                            <div>
                                <p class="text-sm font-semibold {{ ($alert['level'] ?? '') === 'red' ? 'text-red-800 dark:text-red-400' : 'text-amber-800 dark:text-amber-400' }}">{{ $alert['title'] }}</p>
                                <p class="text-xs {{ ($alert['level'] ?? '') === 'red' ? 'text-red-600 dark:text-red-500' : 'text-amber-600 dark:text-amber-500' }} mt-0.5">{{ $alert['desc'] }}</p>
                            </div>
                        </div>
                    </div>
                    @empty
                    <div class="p-4 text-center flex flex-col items-center justify-center h-full">
                        <span class="material-symbols-outlined notranslate text-emerald-500 text-[36px] mb-2" translate="no">check_circle</span>
                        <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">Semua Layanan Normal</p>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Tidak ada gangguan jaringan atau tagihan tertunda kritis.</p>
                    </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    {{-- E. MONITORING STAF & KARYAWAN AKTIF HARI INI (WORKFORCE LIVE MONITOR) --}}
    <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm overflow-hidden">
        {{-- Header Bar --}}
        <div class="p-4 sm:p-5 border-b border-slate-200 dark:border-slate-700 flex flex-col md:flex-row md:items-center justify-between gap-4 bg-slate-50/50 dark:bg-slate-800/80">
            <div>
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-bold shadow-xs">
                        <span class="material-symbols-outlined text-[20px]">badge</span>
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                            Pusat Kendali Personel & Karyawan
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse mr-1"></span>
                                Live Hari Ini
                            </span>
                        </h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Monitoring real-time staf yang sudah absen, sedang bertugas di lapangan/kantor, dan yang belum check-in.</p>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <button wire:click="refreshWorkforce" wire:loading.attr="disabled" type="button" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 transition cursor-pointer" title="Segarkan Data Kehadiran">
                    <span wire:loading.remove wire:target="refreshWorkforce" class="material-symbols-outlined text-[16px]">sync</span>
                    <span wire:loading wire:target="refreshWorkforce" class="material-symbols-outlined text-[16px] animate-spin">progress_activity</span>
                    <span>Segarkan</span>
                </button>
                <a href="{{ route('admin.attendance.index') }}" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-950/60 dark:hover:bg-indigo-900/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 text-xs font-semibold transition" title="Rekap Absensi Lengkap">
                    <span>Rekap Lengkap</span>
                    <span class="material-symbols-outlined text-[16px]">arrow_forward</span>
                </a>
            </div>
        </div>

        {{-- Interactive Filter Tabs & KPI Stats --}}
        <div class="px-4 sm:px-5 py-3 border-b border-slate-100 dark:border-slate-700/60 flex flex-wrap items-center justify-between gap-3 bg-white dark:bg-slate-800">
            <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                <button wire:click="setWorkforceTab('working')" type="button" class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer {{ $workforceTab === 'working' ? 'bg-emerald-600 text-white shadow-sm ring-2 ring-emerald-500/30' : 'bg-slate-100 dark:bg-slate-700/60 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700' }}">
                    <span class="w-2 h-2 rounded-full {{ $workforceTab === 'working' ? 'bg-white' : 'bg-emerald-500' }}"></span>
                    <span>Sedang Bekerja</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] {{ $workforceTab === 'working' ? 'bg-emerald-700 text-white' : 'bg-emerald-100 dark:bg-emerald-950/80 text-emerald-700 dark:text-emerald-300' }}">{{ $workforceStats['working'] ?? 0 }}</span>
                </button>

                <button wire:click="setWorkforceTab('unattended')" type="button" class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer {{ $workforceTab === 'unattended' ? 'bg-rose-600 text-white shadow-sm ring-2 ring-rose-500/30' : 'bg-slate-100 dark:bg-slate-700/60 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700' }}">
                    <span class="w-2 h-2 rounded-full {{ $workforceTab === 'unattended' ? 'bg-white' : 'bg-rose-500' }}"></span>
                    <span>Belum Absen</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] {{ $workforceTab === 'unattended' ? 'bg-rose-700 text-white' : 'bg-rose-100 dark:bg-rose-950/80 text-rose-700 dark:text-rose-300' }}">{{ $workforceStats['unattended'] ?? 0 }}</span>
                </button>

                <button wire:click="setWorkforceTab('done')" type="button" class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer {{ $workforceTab === 'done' ? 'bg-sky-600 text-white shadow-sm ring-2 ring-sky-500/30' : 'bg-slate-100 dark:bg-slate-700/60 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700' }}">
                    <span class="w-2 h-2 rounded-full {{ $workforceTab === 'done' ? 'bg-white' : 'bg-sky-500' }}"></span>
                    <span>Selesai Dinas</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] {{ $workforceTab === 'done' ? 'bg-sky-700 text-white' : 'bg-sky-100 dark:bg-sky-950/80 text-sky-700 dark:text-sky-300' }}">{{ $workforceStats['done'] ?? 0 }}</span>
                </button>

                <button wire:click="setWorkforceTab('leave')" type="button" class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer {{ $workforceTab === 'leave' ? 'bg-amber-600 text-white shadow-sm ring-2 ring-amber-500/30' : 'bg-slate-100 dark:bg-slate-700/60 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700' }}">
                    <span class="w-2 h-2 rounded-full {{ $workforceTab === 'leave' ? 'bg-white' : 'bg-amber-500' }}"></span>
                    <span>Izin / Sakit</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] {{ $workforceTab === 'leave' ? 'bg-amber-700 text-white' : 'bg-amber-100 dark:bg-amber-950/80 text-amber-700 dark:text-amber-300' }}">{{ $workforceStats['leave'] ?? 0 }}</span>
                </button>

                <button wire:click="setWorkforceTab('all')" type="button" class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer {{ $workforceTab === 'all' ? 'bg-slate-800 dark:bg-slate-200 text-white dark:text-slate-900 shadow-sm' : 'bg-slate-100 dark:bg-slate-700/60 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700' }}">
                    <span>Semua Personel</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] {{ $workforceTab === 'all' ? 'bg-slate-700 dark:bg-slate-300 text-white dark:text-slate-900' : 'bg-slate-200 dark:bg-slate-600 text-slate-700 dark:text-slate-200' }}">{{ $workforceStats['total'] ?? 0 }}</span>
                </button>
            </div>

            <div class="text-[11px] text-slate-400 font-medium hidden lg:flex items-center gap-1.5">
                <span class="material-symbols-outlined text-[15px] text-slate-400">info</span>
                <span>Wajib absen berlaku untuk Teknisi, NOC, Gudang, Kasir & CS</span>
            </div>
        </div>

        {{-- Table Content --}}
        @php
            $currentList = $workforceList[$workforceTab] ?? [];
        @endphp

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/80 dark:bg-slate-800/40 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700">
                        <th class="p-3.5 pl-5 font-bold">Karyawan / Personel</th>
                        <th class="p-3.5 font-bold">Peran & Cabang</th>
                        <th class="p-3.5 font-bold">Status Kehadiran</th>
                        <th class="p-3.5 font-bold">Waktu Masuk & Durasi</th>
                        <th class="p-3.5 font-bold">Tugas / Aktivitas Berjalan</th>
                        <th class="p-3.5 pr-5 text-right font-bold">Kontak / Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50 text-sm">
                    @forelse($currentList as $staf)
                    @php
                        $roleLower = strtolower($staf['role']);
                        $roleColor = 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300 border-slate-200 dark:border-slate-700';
                        if (str_contains($roleLower, 'teknisi') || str_contains($roleLower, 'technician')) {
                            $roleColor = 'bg-sky-50 text-sky-700 dark:bg-sky-950/50 dark:text-sky-300 border-sky-200 dark:border-sky-800';
                        } elseif (str_contains($roleLower, 'noc')) {
                            $roleColor = 'bg-purple-50 text-purple-700 dark:bg-purple-950/50 dark:text-purple-300 border-purple-200 dark:border-purple-800';
                        } elseif (str_contains($roleLower, 'gudang') || str_contains($roleLower, 'logistik')) {
                            $roleColor = 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300 border-amber-200 dark:border-amber-800';
                        } elseif (str_contains($roleLower, 'kasir') || str_contains($roleLower, 'billing')) {
                            $roleColor = 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800';
                        } elseif (str_contains($roleLower, 'cs') || str_contains($roleLower, 'service')) {
                            $roleColor = 'bg-pink-50 text-pink-700 dark:bg-pink-950/50 dark:text-pink-300 border-pink-200 dark:border-pink-800';
                        }
                    @endphp
                    <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-750/50 transition">
                        {{-- Karyawan --}}
                        <td class="p-3.5 pl-5">
                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 rounded-full bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200 flex items-center justify-center font-bold text-xs shrink-0 shadow-xs uppercase overflow-hidden">
                                    @if(!empty($staf['avatar']))
                                        <img src="{{ $staf['avatar'] }}" alt="{{ $staf['name'] }}" class="w-full h-full object-cover">
                                    @else
                                        {{ substr($staf['name'], 0, 2) }}
                                    @endif
                                </div>
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-900 dark:text-slate-100 text-sm truncate flex items-center gap-1.5">
                                        {{ $staf['name'] }}
                                        @if($staf['status'] === 'checked_in' || $staf['status'] === 'present')
                                            <span class="inline-block w-2 h-2 rounded-full bg-emerald-500" title="Aktif Bekerja"></span>
                                        @endif
                                    </div>
                                    <div class="text-[11px] text-slate-400 truncate">{{ $staf['phone'] ?: 'Tanpa No. HP' }}</div>
                                </div>
                            </div>
                        </td>

                        {{-- Peran & Cabang --}}
                        <td class="p-3.5">
                            <div class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold border {{ $roleColor }}">
                                {{ $staf['role'] }}
                            </div>
                            <div class="text-[11px] text-slate-400 mt-1 flex items-center gap-1">
                                <span class="material-symbols-outlined text-[13px]">location_on</span>
                                <span>{{ $staf['branch'] }}</span>
                            </div>
                        </td>

                        {{-- Status Kehadiran --}}
                        <td class="p-3.5">
                            @if($staf['status'] === 'unattended')
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-bold bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-400 border border-rose-200 dark:border-rose-800">
                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                    Belum Check-In
                                </span>
                            @elseif($staf['status'] === 'checked_out')
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-bold bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-400 border border-sky-200 dark:border-sky-800">
                                    <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span>
                                    Selesai Dinas
                                </span>
                            @elseif(in_array($staf['status'], ['permission', 'sick']))
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-bold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-800">
                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                    {{ ucfirst($staf['status']) }}
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-bold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                    Sedang Bekerja
                                </span>
                            @endif
                        </td>

                        {{-- Waktu Masuk & Durasi --}}
                        <td class="p-3.5">
                            @if($staf['status'] === 'unattended')
                                <span class="text-xs text-slate-400 italic">Off-Duty</span>
                            @else
                                <div class="text-xs font-semibold text-slate-800 dark:text-slate-200">
                                    Masuk: <span class="font-bold text-slate-900 dark:text-slate-100">{{ $staf['check_in_time'] }}</span>
                                    @if(!empty($staf['check_out_time']))
                                        <span class="text-slate-400">· Pulang: {{ $staf['check_out_time'] }}</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 flex items-center gap-1">
                                    <span class="material-symbols-outlined text-[13px] text-slate-400">schedule</span>
                                    <span>Durasi: {{ $staf['duration'] }}</span>
                                </div>
                            @endif
                        </td>

                        {{-- Tugas / Aktivitas Berjalan --}}
                        <td class="p-3.5">
                            @if(!empty($staf['active_task']))
                                <div class="flex items-center gap-1.5 max-w-xs">
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-indigo-100 dark:bg-indigo-900/60 text-indigo-700 dark:text-indigo-300 shrink-0">
                                        {{ $staf['active_task']['code'] }}
                                    </span>
                                    <span class="text-xs font-medium text-slate-800 dark:text-slate-200 truncate" title="{{ $staf['active_task']['title'] }}">
                                        {{ $staf['active_task']['title'] }}
                                    </span>
                                </div>
                                <div class="text-[10px] text-slate-400 mt-0.5 capitalize">Status: {{ str_replace('_', ' ', $staf['active_task']['status']) }}</div>
                            @elseif($staf['status'] === 'unattended')
                                <span class="text-xs text-slate-400">-</span>
                            @else
                                <div class="inline-flex items-center gap-1 text-xs text-slate-500 dark:text-slate-400">
                                    <span class="material-symbols-outlined text-[14px] text-emerald-500">task_alt</span>
                                    <span>Standby / Tersedia</span>
                                </div>
                            @endif
                        </td>

                        {{-- Kontak / Aksi --}}
                        <td class="p-3.5 pr-5 text-right">
                            <div class="inline-flex items-center justify-end gap-1.5">
                                @if($staf['has_gps'])
                                    <a href="{{ $staf['gps_url'] }}" target="_blank" rel="noopener noreferrer" class="p-1.5 rounded-lg border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 hover:text-indigo-600 dark:hover:text-indigo-400 transition cursor-pointer" title="Lihat Lokasi GPS Absen di Google Maps">
                                        <span class="material-symbols-outlined text-[16px]">location_on</span>
                                    </a>
                                @endif

                                @if(!empty($staf['wa_phone']))
                                    <a href="https://wa.me/{{ $staf['wa_phone'] }}?text=Halo%20{{ urlencode($staf['name']) }},%20bagaimana%20update%20pekerjaan%20hari%20ini?" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/60 dark:hover:bg-emerald-900/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 text-xs font-bold transition cursor-pointer" title="Hubungi via WhatsApp">
                                        <span class="material-symbols-outlined text-[14px]">chat</span>
                                        <span>WA</span>
                                    </a>
                                @else
                                    <span class="text-xs text-slate-300 dark:text-slate-600">-</span>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="p-8 text-center text-slate-400">
                            <div class="flex flex-col items-center justify-center">
                                <span class="material-symbols-outlined text-[36px] text-slate-300 dark:text-slate-600 mb-2">group_off</span>
                                <p class="text-sm font-semibold text-slate-700 dark:text-slate-300">Tidak ada staf dalam kategori ini</p>
                                <p class="text-xs text-slate-400 mt-0.5">Pilih tab lain di atas untuk melihat status kehadiran karyawan lainnya.</p>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    
    {{-- F. RECENT PAYMENTS & TOP TRAFFIC USERS --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm overflow-hidden">
            <div class="p-5 border-b border-slate-200 dark:border-slate-700 flex justify-between items-center">
                <div>
                    <h2 class="text-base font-bold text-slate-900 dark:text-slate-100">Top Penggunaan Bandwidth</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Pengguna aktif dengan akumulasi kuota tertinggi</p>
                </div>
                <a href="{{ route('isp.user-online.index') }}" class="text-sm text-primary-600 hover:text-primary-700 font-medium flex items-center gap-1">
                    Lihat Semua
                    <span class="material-symbols-outlined text-[16px]">arrow_forward</span>
                </a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-slate-800/50 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700">
                            <th class="p-4 font-medium">Customer / User</th>
                            <th class="p-4 font-medium">Layanan</th>
                            <th class="p-4 font-medium">IP Address</th>
                            <th class="p-4 font-medium text-right">Download</th>
                            <th class="p-4 font-medium text-right">Upload</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50 text-sm">
                        @forelse($topTraffic ?? [] as $tt)
                        <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50">
                            <td class="p-4 font-medium text-slate-900 dark:text-slate-100">{{ $tt['name'] }}</td>
                            <td class="p-4 text-slate-600 dark:text-slate-400">
                                <span class="px-2 py-0.5 {{ ($tt['service'] ?? '') == 'PPPOE' ? 'bg-blue-100 dark:bg-blue-900/50 text-blue-700 dark:text-blue-300' : 'bg-orange-100 dark:bg-orange-900/50 text-orange-700 dark:text-orange-300' }} rounded text-xs font-semibold">{{ $tt['service'] }}</span>
                            </td>
                            <td class="p-4 font-mono text-xs text-slate-500 dark:text-slate-400"><x-ui.ip-link :ip="$tt['ip'] ?? null" /></td>
                            <td class="p-4 text-right font-medium text-emerald-600 dark:text-emerald-400">{{ $tt['download'] }}</td>
                            <td class="p-4 text-right font-medium text-amber-600 dark:text-amber-400">{{ $tt['upload'] }}</td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="p-8 text-center text-slate-400 text-sm">
                                <span class="material-symbols-outlined text-[32px] text-slate-300 dark:text-slate-600 block mb-1">signal_cellular_off</span>
                                Belum ada statistik traffic sesi aktif yang terekam
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm p-5 flex flex-col">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-2">
                    <svg class="w-5 h-5 text-indigo-600 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <h2 class="text-base font-bold text-slate-900 dark:text-slate-100">Aktivitas Terkini</h2>
                </div>
                <span class="text-xs text-slate-400 font-medium">Log Sistem</span>
            </div>

            <div class="space-y-3.5 flex-1 overflow-y-auto">
                @forelse($activities ?? [] as $act)
                <div class="flex items-start gap-3 p-2.5 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700/40 transition">
                    @if(($act['type'] ?? '') === 'payment')
                        <div class="w-8 h-8 rounded-full bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0 shadow-sm">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                            </svg>
                        </div>
                    @elseif(($act['type'] ?? '') === 'customer')
                        <div class="w-8 h-8 rounded-full bg-indigo-50 dark:bg-indigo-950/50 border border-indigo-200 dark:border-indigo-800 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0 shadow-sm">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/>
                            </svg>
                        </div>
                    @else
                        <div class="w-8 h-8 rounded-full bg-sky-50 dark:bg-sky-950/50 border border-sky-200 dark:border-sky-800 text-sky-600 dark:text-sky-400 flex items-center justify-center shrink-0 shadow-sm">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                            </svg>
                        </div>
                    @endif

                    <div class="flex-1 min-w-0">
                        <p class="text-xs font-semibold text-slate-800 dark:text-slate-200 truncate">{{ $act['text'] ?? '' }}</p>
                        <div class="flex items-center gap-1.5 mt-0.5 text-[11px] text-slate-400 dark:text-slate-500">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <span>{{ $act['time'] ?? '' }}</span>
                        </div>
                    </div>
                </div>
                @empty
                <div class="py-10 text-center text-slate-400 text-xs">
                    Belum ada riwayat aktivitas terbaru
                </div>
                @endforelse
            </div>
        </div>
    </div>

    @push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
    <script>
        document.addEventListener('livewire:init', () => {
            const isDark = (localStorage.getItem('darkMode') === 'true');

            // 1. Traffic Chart (Live Area)
            var trafficCategories = @json($chartData['traffic']['categories'] ?? []);
            var downloadData = @json($chartData['traffic']['download'] ?? []);
            var uploadData = @json($chartData['traffic']['upload'] ?? []);

            var trafficOptions = {
                series: [{
                    name: 'Download (Mbps)',
                    data: downloadData
                }, {
                    name: 'Upload (Mbps)',
                    data: uploadData
                }],
                chart: {
                    type: 'area',
                    height: 280,
                    fontFamily: 'inherit',
                    toolbar: { show: false },
                    animations: { enabled: true },
                    background: 'transparent'
                },
                colors: ['#0ea5e9', '#8b5cf6'],
                fill: {
                    type: 'gradient',
                    gradient: {
                        shadeIntensity: 1,
                        opacityFrom: 0.4,
                        opacityTo: 0.05,
                        stops: [0, 90, 100]
                    }
                },
                dataLabels: { enabled: false },
                stroke: { curve: 'smooth', width: 2 },
                xaxis: {
                    categories: trafficCategories,
                    axisBorder: { show: false },
                    axisTicks: { show: false },
                    labels: { style: { colors: '#94a3b8' } }
                },
                yaxis: {
                    labels: { 
                        style: { colors: '#94a3b8' },
                        formatter: (val) => val + ' Mbps'
                    }
                },
                tooltip: {
                    y: {
                        formatter: (val) => val + ' Mbps'
                    }
                },
                grid: { borderColor: 'rgba(148, 163, 184, 0.1)' },
                theme: { mode: isDark ? 'dark' : 'light' }
            };
            var trafficChart = new ApexCharts(document.querySelector("#trafficChart"), trafficOptions);
            trafficChart.render();

            // 2. Revenue Chart (Bar)
            var revenueCategories = @json($chartData['revenue']['categories'] ?? []);
            var revenuePaid = @json($chartData['revenue']['paid'] ?? []);
            var revenueUnpaid = @json($chartData['revenue']['unpaid'] ?? []);

            var revenueOptions = {
                theme: { mode: isDark ? 'dark' : 'light' },
                series: [{
                    name: 'Lunas',
                    data: revenuePaid
                }, {
                    name: 'Belum Lunas / Overdue',
                    data: revenueUnpaid
                }],
                chart: {
                    type: 'bar',
                    height: 256,
                    stacked: true,
                    toolbar: { show: false },
                    fontFamily: 'inherit',
                    background: 'transparent'
                },
                colors: ['#10b981', '#f59e0b'],
                plotOptions: {
                    bar: { horizontal: false, borderRadius: 4, columnWidth: '40%' },
                },
                dataLabels: { enabled: false },
                xaxis: {
                    categories: revenueCategories,
                    labels: { style: { colors: '#94a3b8' } }
                },
                yaxis: {
                    labels: { 
                        style: { colors: '#94a3b8' },
                        formatter: function(val) {
                            if (val >= 1000000) return 'Rp ' + (val/1000000).toFixed(1) + 'Jt';
                            if (val >= 1000) return 'Rp ' + (val/1000).toFixed(0) + 'Rb';
                            return 'Rp ' + val;
                        }
                    }
                },
                tooltip: {
                    y: {
                        formatter: (val) => 'Rp ' + new Intl.NumberFormat('id-ID').format(val)
                    }
                },
                grid: { borderColor: 'rgba(148, 163, 184, 0.1)' }
            };
            var revenueChart = new ApexCharts(document.querySelector("#revenueChart"), revenueOptions);
            revenueChart.render();

            // 3. Customer Distribution (Donut)
            var distData = @json($chartData['distribution'] ?? [0, 0, 0]);
            var custOptions = {
                series: distData,
                chart: {
                    type: 'donut',
                    height: 200,
                    fontFamily: 'inherit',
                    background: 'transparent'
                },
                labels: ['PPPoE', 'Hotspot', 'Voucher Terjual'],
                colors: ['#3b82f6', '#f97316', '#10b981'],
                stroke: { show: false },
                dataLabels: { enabled: false },
                plotOptions: {
                    pie: {
                        donut: { size: '75%' }
                    }
                },
                legend: { position: 'right', fontSize: '12px' },
                theme: { mode: isDark ? 'dark' : 'light' }
            };
            var custChart = new ApexCharts(document.querySelector("#customerChart"), custOptions);
            custChart.render();

            // Perbarui seluruh chart secara reaktif ketika filter dateRange atau wire:poll berjalan
            Livewire.on('dashboard-charts-updated', ({ chartData }) => {
                if (!chartData) return;

                if (chartData.traffic && trafficChart) {
                    trafficChart.updateOptions({
                        xaxis: { categories: chartData.traffic.categories || [] }
                    });
                    trafficChart.updateSeries([
                        { name: 'Download (Mbps)', data: chartData.traffic.download || [] },
                        { name: 'Upload (Mbps)', data: chartData.traffic.upload || [] }
                    ]);
                }

                if (chartData.revenue && revenueChart) {
                    revenueChart.updateOptions({
                        xaxis: { categories: chartData.revenue.categories || [] }
                    });
                    revenueChart.updateSeries([
                        { name: 'Lunas', data: chartData.revenue.paid || [] },
                        { name: 'Belum Lunas / Overdue', data: chartData.revenue.unpaid || [] }
                    ]);
                }

                if (chartData.distribution && custChart) {
                    custChart.updateSeries(chartData.distribution);
                }
            });
        });
    </script>
    @endpush
</div>
