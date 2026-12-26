<div x-data="{ quickModalOpen: false, activeItem: {}, closeQuickModal() { this.quickModalOpen = false; this.activeItem = {}; } }" class="min-w-0 max-w-full overflow-x-hidden">
    @section('page_title')
        <div class="flex items-center gap-2.5 min-w-0">
            <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-xl bg-blue-500/10 flex items-center justify-center text-blue-600 dark:text-blue-400 shrink-0">
                <span class="material-symbols-outlined notranslate text-[20px] sm:text-[24px]" translate="no">cell_tower</span>
            </div>
            <div class="min-w-0">
                <h1 class="text-base sm:text-xl font-bold text-slate-900 dark:text-slate-100 leading-tight truncate">Session Online</h1>
                <p class="text-[11px] sm:text-sm text-slate-500 dark:text-slate-400 truncate">Monitoring koneksi aktif pelanggan PPPoE, Hotspot & Voucher.</p>
            </div>
        </div>
    @endsection

    <div class="space-y-3 sm:space-y-4" wire:poll.60s>
        {{-- KPI CARDS --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 sm:gap-3.5">
            {{-- PPPoE --}}
            <div wire:click="setActiveTab('pppoe')" class="relative overflow-hidden min-w-0 rounded-xl border {{ $activeTab === 'pppoe' ? 'border-blue-500 shadow-md ring-1 ring-blue-500' : 'border-blue-200 dark:border-blue-800/60 shadow-sm' }} bg-gradient-to-br from-blue-50 to-white dark:from-blue-950/50 dark:to-slate-800 group hover:shadow-md transition-all cursor-pointer">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-blue-500 to-cyan-400 rounded-t-xl"></div>
                <div class="absolute top-2 right-2 opacity-10 text-blue-400 group-hover:opacity-20 transition-all pointer-events-none">
                    <span class="material-symbols-outlined notranslate text-[28px] sm:text-[42px]" translate="no">router</span>
                </div>
                <div class="p-2.5 sm:p-3.5 pt-3">
                    <h3 class="text-[10px] sm:text-xs font-bold text-blue-500 uppercase tracking-wider mb-1 truncate">PPPoE Online</h3>
                    <div class="flex items-baseline gap-1.5">
                        <span class="text-lg sm:text-2xl font-black text-slate-800 dark:text-slate-100 tracking-tight">{{ number_format($stats['pppoe']) }}</span>
                        <span class="text-[10px] sm:text-xs font-medium text-slate-500 dark:text-slate-400">Sesi</span>
                    </div>
                </div>
            </div>

            {{-- Hotspot --}}
            <div wire:click="setActiveTab('hotspot')" class="relative overflow-hidden min-w-0 rounded-xl border {{ $activeTab === 'hotspot' ? 'border-green-500 shadow-md ring-1 ring-green-500' : 'border-green-200 dark:border-green-800/60 shadow-sm' }} bg-gradient-to-br from-green-50 to-white dark:from-green-950/50 dark:to-slate-800 group hover:shadow-md transition-all cursor-pointer">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-green-500 to-emerald-400 rounded-t-xl"></div>
                <div class="absolute top-2 right-2 opacity-10 text-green-400 group-hover:opacity-20 transition-all pointer-events-none">
                    <span class="material-symbols-outlined notranslate text-[28px] sm:text-[42px]" translate="no">wifi</span>
                </div>
                <div class="p-2.5 sm:p-3.5 pt-3">
                    <h3 class="text-[10px] sm:text-xs font-bold text-green-500 uppercase tracking-wider mb-1 truncate">Hotspot Online</h3>
                    <div class="flex items-baseline gap-1.5">
                        <span class="text-lg sm:text-2xl font-black text-slate-800 dark:text-slate-100 tracking-tight">{{ number_format($stats['hotspot']) }}</span>
                        <span class="text-[10px] sm:text-xs font-medium text-slate-500 dark:text-slate-400">Sesi</span>
                    </div>
                </div>
            </div>

            {{-- Voucher --}}
            <div wire:click="setActiveTab('voucher')" class="relative overflow-hidden min-w-0 rounded-xl border {{ $activeTab === 'voucher' ? 'border-purple-500 shadow-md ring-1 ring-purple-500' : 'border-purple-200 dark:border-purple-800/60 shadow-sm' }} bg-gradient-to-br from-purple-50 to-white dark:from-purple-950/50 dark:to-slate-800 group hover:shadow-md transition-all cursor-pointer">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-purple-500 to-fuchsia-400 rounded-t-xl"></div>
                <div class="absolute top-2 right-2 opacity-10 text-purple-400 group-hover:opacity-20 transition-all pointer-events-none">
                    <span class="material-symbols-outlined notranslate text-[28px] sm:text-[42px]" translate="no">confirmation_number</span>
                </div>
                <div class="p-2.5 sm:p-3.5 pt-3">
                    <h3 class="text-[10px] sm:text-xs font-bold text-purple-500 uppercase tracking-wider mb-1 truncate">Voucher Online</h3>
                    <div class="flex items-baseline gap-1.5">
                        <span class="text-lg sm:text-2xl font-black text-slate-800 dark:text-slate-100 tracking-tight">{{ number_format($stats['voucher']) }}</span>
                        <span class="text-[10px] sm:text-xs font-medium text-slate-500 dark:text-slate-400">Sesi</span>
                    </div>
                </div>
            </div>

            {{-- Total --}}
            <div class="relative overflow-hidden min-w-0 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm bg-gradient-to-br from-slate-50 to-white dark:from-slate-800 dark:to-slate-900">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-slate-400 to-slate-300 dark:from-slate-600 dark:to-slate-500 rounded-t-xl"></div>
                <div class="absolute top-2 right-2 opacity-10 text-slate-400 transition-all pointer-events-none">
                    <span class="material-symbols-outlined notranslate text-[28px] sm:text-[42px]" translate="no">group</span>
                </div>
                <div class="p-2.5 sm:p-3.5 pt-3">
                    <h3 class="text-[10px] sm:text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1 truncate">Total Semua</h3>
                    <div class="flex items-baseline gap-1.5">
                        <span class="text-lg sm:text-2xl font-black text-slate-800 dark:text-slate-100 tracking-tight">{{ number_format($stats['total']) }}</span>
                        <span class="text-[10px] sm:text-xs font-medium text-slate-500 dark:text-slate-400">Sesi</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- TOOLBAR --}}
        <div class="flex flex-col sm:flex-row gap-2.5 items-stretch sm:items-center justify-between bg-white dark:bg-slate-800 p-2.5 sm:p-4 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700">
            <div class="w-full sm:w-72 relative">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size: 18px">search</span>
                </span>
                <input type="search" name="reseller_online_table_search" autocomplete="off" autocapitalize="off" spellcheck="false" data-lpignore="true" data-1p-ignore
                       wire:model.live.debounce.300ms="search" placeholder="Cari Nama Pelanggan, Username, IP, MAC..." class="w-full pl-9 pr-3 py-1.5 sm:py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-xs sm:text-sm text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500 transition-all">
            </div>
            <div class="flex items-center justify-between sm:justify-end gap-2.5 w-full sm:w-auto">
                <span class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 truncate">
                    Menampilkan <span class="font-bold text-slate-700 dark:text-slate-300">{{ ucfirst($activeTab) }}</span> online
                </span>
                <select wire:model.live="perPage" aria-label="Jumlah data per halaman"
                        class="shrink-0 pl-3 pr-8 py-1.5 sm:py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-xs sm:text-sm text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-500 cursor-pointer">
                    <option value="20">20 / hal</option>
                    <option value="50">50 / hal</option>
                    <option value="100">100 / hal</option>
                    <option value="999999">Semua</option>
                </select>
            </div>
        </div>

        {{-- DATA TABLE --}}
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm overflow-hidden overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-700 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 bg-slate-50 dark:bg-slate-900/80">
                        <th class="w-[95px] px-2 py-3 text-center font-semibold whitespace-nowrap">Aksi</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Nama Pelanggan</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Akun (Username)</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Owner / Reseller</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Router</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Alamat IP</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">MAC Address</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Uptime</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Traffic (In/Out)</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Mulai Session</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse($results as $session)
                        @php
                            $sessionCustomer = match($activeTab) {
                                'pppoe' => $session->pppoeUser?->real_customer?->name ?? $session->pppoeUser?->customer?->name ?? $session->pppoeUser?->customerService?->customer?->name ?? 'Anonim / Tidak Ditemukan',
                                'voucher' => 'Pengguna Voucher',
                                default => $session->hotspotUser?->real_customer?->name ?? $session->hotspotUser?->customer?->name ?? $session->hotspotUser?->customerService?->customer?->name ?? 'Anonim / Tidak Ditemukan',
                            };
                            $sessionUsername = $activeTab === 'pppoe' ? ($session->name ?? '') : ($session->user ?? '');
                            $sessionOwner = match($activeTab) {
                                'pppoe' => $session->pppoeUser?->reseller?->name ?? $session->pppoeUser?->customer?->reseller?->name ?? $session->pppoeUser?->customerService?->customer?->reseller?->name ?? 'Pusat (HQ)',
                                'voucher' => $session->voucher?->reseller?->name ?? 'Pusat (HQ)',
                                default => $session->hotspotUser?->reseller?->name ?? $session->hotspotUser?->customer?->reseller?->name ?? $session->hotspotUser?->customerService?->customer?->reseller?->name ?? 'Pusat (HQ)',
                            };
                            $sessionMac = $activeTab === 'pppoe'
                                ? ($session->caller_id ?: ($session->pppoeUser?->mac_address ?: '-'))
                                : ($session->mac_address ?? '-');
                            $quickPayload = [
                                'id' => $session->id,
                                'tab' => $activeTab,
                                'session_id' => $session->id,
                                'username' => $sessionUsername,
                                'router_id' => $session->router_id ? (int) $session->router_id : null,
                                'code' => strtoupper($activeTab),
                                'title' => $sessionCustomer,
                                'subtitle' => ($sessionUsername ?: '-') . ' • ' . ($session->address ?? '-'),
                                'status_badge_class' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400',
                                'status_dot_class' => 'bg-emerald-500',
                                'status_label' => 'Online (' . ($session->uptime ?? '-') . ')',
                                'router' => $session->router?->name ?? '-',
                                'owner' => $sessionOwner,
                                'ip_address' => $session->address ?? '-',
                                'mac_address' => $sessionMac,
                                'uptime' => $session->uptime ?? '-',
                                'traffic' => number_format($session->bytes_in ?? 0) . ' / ' . number_format($session->bytes_out ?? 0),
                                'started_at' => $session->session_started_at ? $session->session_started_at->format('d/m/Y H:i:s') : '-',
                            ];
                        @endphp
                        <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50 transition-colors">
                            <td class="w-[95px] px-2 py-3 text-center whitespace-nowrap">
                                <button type="button"
                                        @click="activeItem = {{ \Illuminate\Support\Js::from($quickPayload) }}; quickModalOpen = true;"
                                        class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                    ⚡ Kelola
                                </button>
                            </td>
                            <td class="px-4 py-3 font-medium text-slate-900 dark:text-slate-100">
                                @if($activeTab === 'pppoe')
                                    {{ $session->pppoeUser?->real_customer?->name ?? $session->pppoeUser?->customer?->name ?? $session->pppoeUser?->customerService?->customer?->name ?? 'Anonim / Tidak Ditemukan' }}
                                @elseif($activeTab === 'voucher')
                                    <span class="italic text-slate-500 dark:text-slate-400">Pengguna Voucher</span>
                                @else
                                    {{ $session->hotspotUser?->real_customer?->name ?? $session->hotspotUser?->customer?->name ?? $session->hotspotUser?->customerService?->customer?->name ?? 'Anonim / Tidak Ditemukan' }}
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-400 font-mono text-xs">
                                @if($activeTab === 'pppoe')
                                    {{ $session->name }}
                                @else
                                    {{ $session->user }}
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-400">
                                @if($activeTab === 'pppoe')
                                    @php
                                        $owner = $session->pppoeUser?->reseller?->name ?? $session->pppoeUser?->customer?->reseller?->name ?? $session->pppoeUser?->customerService?->customer?->reseller?->name ?? 'Pusat (HQ)';
                                    @endphp
                                    <span class="inline-flex items-center gap-1"><span class="material-symbols-outlined notranslate text-slate-400" style="font-size:14px" translate="no">storefront</span> {{ $owner }}</span>
                                @elseif($activeTab === 'voucher')
                                    <span class="inline-flex items-center gap-1"><span class="material-symbols-outlined notranslate text-slate-400" style="font-size:14px" translate="no">storefront</span> {{ $session->voucher?->reseller?->name ?? 'Pusat (HQ)' }}</span>
                                @else
                                    @php
                                        $owner = $session->hotspotUser?->reseller?->name ?? $session->hotspotUser?->customer?->reseller?->name ?? $session->hotspotUser?->customerService?->customer?->reseller?->name ?? 'Pusat (HQ)';
                                    @endphp
                                    <span class="inline-flex items-center gap-1"><span class="material-symbols-outlined notranslate text-slate-400" style="font-size:14px" translate="no">storefront</span> {{ $owner }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-400">
                                {{ $session->router?->name ?? '-' }}
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-400 font-mono">
                                <x-ui.ip-link :ip="$session->address" />
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-400 font-mono text-xs">
                                @if($activeTab === 'pppoe')
                                    {{ $session->caller_id ?: ($session->pppoeUser?->mac_address ?: '-') }}
                                @else
                                    {{ $session->mac_address ?? '-' }}
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-400">
                                <span class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md text-xs font-medium bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-400">
                                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size: 14px">schedule</span>
                                    {{ $session->uptime }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-xs font-mono">
                                <span class="text-blue-600 dark:text-blue-400">{{ number_format($session->bytes_in) }}</span> / 
                                <span class="text-green-600 dark:text-green-400">{{ number_format($session->bytes_out) }}</span>
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-400 text-xs">
                                {{ $session->session_started_at ? $session->session_started_at->format('d/m/Y H:i:s') : '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-4 py-12 text-center text-slate-500 dark:text-slate-400">
                                <div class="flex flex-col items-center justify-center">
                                    <span class="material-symbols-outlined notranslate mb-2 text-slate-300 dark:text-slate-600 dark:text-slate-400" translate="no" style="font-size:48px">cell_tower</span>
                                    <p class="text-lg font-medium text-slate-900 dark:text-slate-100 mt-2">Belum ada Sesi Aktif</p>
                                    <p class="text-sm mt-1">Tidak ada pelanggan {{ ucfirst($activeTab) }} yang sedang online saat ini.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            @if($results->hasPages())
                <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 flex justify-center sm:justify-start overflow-x-auto">
                    {{ $results->links() }}
                </div>
            @endif
        </div>
    </div>

    {{-- Quick Action Modal --}}
    <x-quick-action-modal model="quickModalOpen" on-close="closeQuickModal()">
        <div class="space-y-3">
            <div class="grid grid-cols-2 gap-2.5 text-xs bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700/80 rounded-xl p-3">
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Router</div>
                    <div class="font-semibold text-slate-800 dark:text-slate-100 mt-0.5" x-text="activeItem.router || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Owner / Reseller</div>
                    <div class="font-semibold text-slate-800 dark:text-slate-100 mt-0.5" x-text="activeItem.owner || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Alamat IP</div>
                    <div class="font-mono font-semibold text-slate-800 dark:text-slate-100 mt-0.5" x-text="activeItem.ip_address || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">MAC Address</div>
                    <div class="font-mono text-slate-700 dark:text-slate-200 mt-0.5" x-text="activeItem.mac_address || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Traffic (In/Out)</div>
                    <div class="font-mono text-slate-700 dark:text-slate-200 mt-0.5" x-text="activeItem.traffic || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Mulai Session</div>
                    <div class="text-slate-700 dark:text-slate-200 mt-0.5" x-text="activeItem.started_at || '-'"></div>
                </div>
            </div>
        </div>

        <x-slot:destructive>
            <button type="button"
                    @click="if (confirm('Yakin ingin memutuskan koneksi sesi ini?')) { if (activeItem.tab === 'pppoe') { $wire.kickPppoe(activeItem.session_id, activeItem.username, activeItem.router_id); } else { $wire.kickHotspot(activeItem.session_id, activeItem.username, activeItem.router_id); } closeQuickModal(); }"
                    class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium text-rose-700 bg-rose-50 border border-rose-200 rounded-xl hover:bg-rose-100 transition dark:text-rose-300 dark:bg-rose-900/30 dark:border-rose-800/60 cursor-pointer">
                <span>🔌</span>
                <span>Putuskan Sesi (Kick)</span>
            </button>
        </x-slot:destructive>
    </x-quick-action-modal>
</div>
