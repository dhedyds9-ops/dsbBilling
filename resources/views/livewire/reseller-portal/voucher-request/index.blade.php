<div x-data="{ quickModalOpen: false, activeItem: {}, closeQuickModal() { this.quickModalOpen = false; this.activeItem = {}; } }" class="min-w-0 max-w-full overflow-x-hidden">
    @section('page_title')
        <div class="flex items-center gap-2.5 min-w-0">
            <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-xl bg-indigo-500/10 flex items-center justify-center text-indigo-600 dark:text-indigo-400 shrink-0">
                <span class="material-symbols-outlined notranslate text-[20px] sm:text-[24px]" translate="no">local_printshop</span>
            </div>
            <div class="min-w-0">
                <h1 class="text-base sm:text-xl font-bold text-slate-900 dark:text-slate-100 leading-tight truncate">Permintaan Cetak Voucher</h1>
                <p class="text-[11px] sm:text-xs text-slate-500 dark:text-slate-400 truncate">Ajukan pencetakan batch voucher fisik atau pembuatan voucher digital ke admin pusat</p>
            </div>
        </div>
    @endsection

    <div class="space-y-3 sm:space-y-4">
        {{-- Flash Alert --}}
        @if (session()->has('success'))
            <div class="p-3 sm:p-4 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 text-xs sm:text-sm flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined notranslate text-emerald-600" translate="no">check_circle</span>
                    <span>{{ session('success') }}</span>
                </div>
                <button type="button" onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-700">✕</button>
            </div>
        @endif
        @if (session()->has('error'))
            <div class="p-3 sm:p-4 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-300 text-xs sm:text-sm flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined notranslate text-rose-600" translate="no">error</span>
                    <span>{{ session('error') }}</span>
                </div>
                <button type="button" onclick="this.parentElement.remove()" class="text-rose-500 hover:text-rose-700">✕</button>
            </div>
        @endif

        {{-- KPI STATS CARDS --}}
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-2 sm:gap-3">
            {{-- Total --}}
            <div wire:click="setTab('all')" class="relative overflow-hidden min-w-0 rounded-xl border border-slate-200 dark:border-slate-700/60 shadow-sm bg-white dark:bg-slate-800 p-2.5 sm:p-3.5 cursor-pointer hover:shadow transition-all {{ $activeTab === 'all' ? 'ring-2 ring-indigo-500' : '' }}">
                <div class="flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <span class="text-[10px] sm:text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider block truncate">Total Diajukan</span>
                        <div class="text-lg sm:text-2xl font-black text-slate-800 dark:text-slate-100 mt-0.5">{{ number_format($stats['total'] ?? 0) }}</div>
                    </div>
                    <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg bg-slate-100 dark:bg-slate-700 flex items-center justify-center text-slate-500 shrink-0">
                        <span class="material-symbols-outlined notranslate text-[18px] sm:text-[22px]" translate="no">receipt_long</span>
                    </div>
                </div>
            </div>

            {{-- Pending --}}
            <div wire:click="setTab('pending')" class="relative overflow-hidden min-w-0 rounded-xl border border-amber-200 dark:border-amber-800/60 shadow-sm bg-gradient-to-br from-amber-50/50 to-white dark:from-amber-950/30 dark:to-slate-800 p-2.5 sm:p-3.5 cursor-pointer hover:shadow transition-all {{ $activeTab === 'pending' ? 'ring-2 ring-amber-500' : '' }}">
                <div class="flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <span class="text-[10px] sm:text-[11px] font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wider block truncate">Menunggu</span>
                        <div class="text-lg sm:text-2xl font-black text-amber-700 dark:text-amber-300 mt-0.5">{{ number_format($stats['pending'] ?? 0) }}</div>
                    </div>
                    <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg bg-amber-100 dark:bg-amber-900/50 flex items-center justify-center text-amber-600 dark:text-amber-400 shrink-0">
                        <span class="material-symbols-outlined notranslate text-[18px] sm:text-[22px]" translate="no">pending</span>
                    </div>
                </div>
            </div>

            {{-- Printing / In Progress --}}
            <div wire:click="setTab('in_progress')" class="relative overflow-hidden min-w-0 rounded-xl border border-indigo-200 dark:border-indigo-800/60 shadow-sm bg-gradient-to-br from-indigo-50/50 to-white dark:from-indigo-950/30 dark:to-slate-800 p-2.5 sm:p-3.5 cursor-pointer hover:shadow transition-all {{ $activeTab === 'in_progress' ? 'ring-2 ring-indigo-500' : '' }}">
                <div class="flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <span class="text-[10px] sm:text-[11px] font-bold text-indigo-600 dark:text-indigo-400 uppercase tracking-wider block truncate">Dicetak</span>
                        <div class="text-lg sm:text-2xl font-black text-indigo-700 dark:text-indigo-300 mt-0.5">{{ number_format($stats['printing'] ?? 0) }}</div>
                    </div>
                    <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg bg-indigo-100 dark:bg-indigo-900/50 flex items-center justify-center text-indigo-600 dark:text-indigo-400 shrink-0">
                        <span class="material-symbols-outlined notranslate text-[18px] sm:text-[22px]" translate="no">print</span>
                    </div>
                </div>
            </div>

            {{-- Ready --}}
            <div class="relative overflow-hidden min-w-0 rounded-xl border border-cyan-200 dark:border-cyan-800/60 shadow-sm bg-gradient-to-br from-cyan-50/50 to-white dark:from-cyan-950/30 dark:to-slate-800 p-2.5 sm:p-3.5">
                <div class="flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <span class="text-[10px] sm:text-[11px] font-bold text-cyan-600 dark:text-cyan-400 uppercase tracking-wider block truncate">Siap Ambil</span>
                        <div class="text-lg sm:text-2xl font-black text-cyan-700 dark:text-cyan-300 mt-0.5">{{ number_format($stats['ready'] ?? 0) }}</div>
                    </div>
                    <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg bg-cyan-100 dark:bg-cyan-900/50 flex items-center justify-center text-cyan-600 dark:text-cyan-400 shrink-0">
                        <span class="material-symbols-outlined notranslate text-[18px] sm:text-[22px]" translate="no">inventory</span>
                    </div>
                </div>
            </div>

            {{-- Completed --}}
            <div wire:click="setTab('completed')" class="col-span-2 lg:col-span-1 relative overflow-hidden min-w-0 rounded-xl border border-emerald-200 dark:border-emerald-800/60 shadow-sm bg-gradient-to-br from-emerald-50/50 to-white dark:from-emerald-950/30 dark:to-slate-800 p-2.5 sm:p-3.5 cursor-pointer hover:shadow transition-all {{ $activeTab === 'completed' ? 'ring-2 ring-emerald-500' : '' }}">
                <div class="flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <span class="text-[10px] sm:text-[11px] font-bold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider block truncate">Selesai / Diterima</span>
                        <div class="text-lg sm:text-2xl font-black text-emerald-700 dark:text-emerald-300 mt-0.5">{{ number_format($stats['completed'] ?? 0) }}</div>
                    </div>
                    <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg bg-emerald-100 dark:bg-emerald-900/50 flex items-center justify-center text-emerald-600 dark:text-emerald-400 shrink-0">
                        <span class="material-symbols-outlined notranslate text-[18px] sm:text-[22px]" translate="no">verified</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- TOOLBAR --}}
        <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2.5 bg-white dark:bg-slate-800 p-2.5 sm:p-4 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700">
            <div class="flex flex-wrap items-center gap-1.5 sm:gap-2 w-full sm:w-auto">
                <button wire:click="openCreateModal" class="inline-flex items-center justify-center gap-1 px-2.5 py-1.5 sm:px-3.5 sm:py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-[11px] sm:text-xs font-semibold shadow-sm transition-colors whitespace-nowrap">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">add_circle</span>
                    <span>Minta Cetak Voucher Baru</span>
                </button>
                <a href="{{ route('reseller-portal.sales.voucher') }}" class="inline-flex items-center justify-center gap-1 px-2.5 py-1.5 sm:px-3.5 sm:py-2 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 hover:bg-slate-100 rounded-lg text-[11px] sm:text-xs font-medium transition-colors whitespace-nowrap">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">confirmation_number</span>
                    <span>Voucher Saya</span>
                </a>
            </div>

            <div class="flex items-center gap-2 w-full sm:w-auto">
                <div class="relative flex-1 sm:w-60">
                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size: 16px">search</span>
                    </span>
                    <input type="search" name="reseller_voucher_request_search" autocomplete="off" autocapitalize="off" spellcheck="false" data-lpignore="true" data-1p-ignore wire:model.live.debounce.300ms="search" placeholder="Cari No. Request..." class="w-full pl-9 pr-3 py-1.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <select wire:model.live="perPage" aria-label="Jumlah data per halaman" class="shrink-0 py-1.5 pl-2.5 pr-8 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs text-slate-700 dark:text-slate-300 cursor-pointer">
                    <option value="20">20 / hal</option>
                    <option value="50">50 / hal</option>
                    <option value="100">100 / hal</option>
                    <option value="999999">Semua</option>
                </select>
            </div>
        </div>

        {{-- TABLE CARD --}}
        <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 font-semibold uppercase tracking-wider">
                        <tr>
                            <th class="w-[95px] py-3 px-2 text-center whitespace-nowrap">Aksi</th>
                            <th class="py-3 px-4">No. Permintaan</th>
                            <th class="py-3 px-4">Paket Voucher</th>
                            <th class="py-3 px-4 text-center">Jumlah</th>
                            <th class="py-3 px-4">Harga & Margin</th>
                            <th class="py-3 px-4">Total Modal</th>
                            <th class="py-3 px-4">Tipe Pengiriman</th>
                            <th class="py-3 px-4 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60 text-slate-700 dark:text-slate-300">
                        @forelse($requests as $req)
                            @php
                                $color = $req->status_color;
                                $label = $req->status_label;
                                $reqStatusBadge = match($color) {
                                    'amber' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
                                    'blue' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300',
                                    'indigo' => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-300',
                                    'cyan' => 'bg-cyan-100 text-cyan-800 dark:bg-cyan-900/40 dark:text-cyan-300',
                                    'emerald' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
                                    'rose' => 'bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-300',
                                    default => 'bg-slate-100 text-slate-800 dark:bg-slate-700 dark:text-slate-300',
                                };
                                $reqStatusDot = match($color) {
                                    'amber' => 'bg-amber-500',
                                    'blue' => 'bg-blue-500',
                                    'indigo' => 'bg-indigo-500',
                                    'cyan' => 'bg-cyan-500',
                                    'emerald' => 'bg-emerald-500',
                                    'rose' => 'bg-rose-500',
                                    default => 'bg-slate-400',
                                };
                                $quickPayload = [
                                    'id' => $req->id,
                                    'code' => $req->request_no,
                                    'title' => $req->serviceProfile?->name ?? 'Paket Voucher',
                                    'subtitle' => number_format($req->quantity) . ' Pcs • Total Rp ' . number_format($req->total_amount),
                                    'status_badge_class' => $reqStatusBadge,
                                    'status_dot_class' => $reqStatusDot,
                                    'status_label' => $label,
                                    'quantity' => number_format($req->quantity) . ' Pcs',
                                    'unit_price' => 'Rp ' . number_format($req->unit_price),
                                    'cost_price' => 'Rp ' . number_format($req->cost_price),
                                    'total_amount' => 'Rp ' . number_format($req->total_amount),
                                    'estimated_profit' => 'Rp ' . number_format($req->estimated_profit),
                                    'delivery_type' => $req->delivery_type === 'physical_print' ? 'Cetak Fisik' : 'Softcopy Digital',
                                    'payment_info' => strtoupper((string) $req->payment_method) . ' (' . $req->payment_status . ')',
                                    'notes' => $req->notes ?? null,
                                    'rejection_reason' => ($req->status === 'rejected' && $req->rejection_reason) ? $req->rejection_reason : null,
                                    'is_pending' => $req->status === 'pending',
                                    'has_vouchers' => $req->status !== 'pending' && !empty($req->generated_voucher_ids),
                                ];
                            @endphp
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-slate-700/40 transition-colors">
                                <td class="w-[95px] py-3 px-2 text-center whitespace-nowrap">
                                    <button type="button"
                                            @click="activeItem = {{ \Illuminate\Support\Js::from($quickPayload) }}; quickModalOpen = true;"
                                            class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                        ⚡ Kelola
                                    </button>
                                </td>
                                <td class="py-3 px-4 font-mono font-bold text-indigo-600 dark:text-indigo-400">
                                    {{ $req->request_no }}
                                    <div class="text-[10px] text-slate-400 font-normal">{{ $req->created_at?->format('d/m/Y H:i') }}</div>
                                </td>
                                <td class="py-3 px-4">
                                    <div class="font-bold text-slate-900 dark:text-slate-100">{{ $req->serviceProfile?->name ?? 'Paket' }}</div>
                                    @if($req->notes)
                                        <div class="text-[10px] text-slate-400 italic">"{{ Str::limit($req->notes, 30) }}"</div>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-center font-bold text-slate-900 dark:text-slate-100">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-bold bg-slate-100 dark:bg-slate-700 text-slate-800 dark:text-slate-200">
                                        {{ number_format($req->quantity) }} Pcs
                                    </span>
                                </td>
                                <td class="py-3 px-4">
                                    <div class="text-slate-800 dark:text-slate-200">Jual: Rp {{ number_format($req->unit_price) }}</div>
                                    <div class="text-[10px] text-slate-400">Modal: Rp {{ number_format($req->cost_price) }}</div>
                                </td>
                                <td class="py-3 px-4 font-bold text-emerald-600 dark:text-emerald-400">
                                    Rp {{ number_format($req->total_amount) }}
                                    <div class="text-[10px] text-slate-400 font-normal">Est. Margin: Rp {{ number_format($req->estimated_profit) }}</div>
                                </td>
                                <td class="py-3 px-4">
                                    <div class="flex items-center gap-1 font-medium">
                                        @if($req->delivery_type === 'physical_print')
                                            <span class="material-symbols-outlined text-xs text-indigo-500 notranslate" translate="no">print</span>
                                            <span>Cetak Fisik</span>
                                        @else
                                            <span class="material-symbols-outlined text-xs text-cyan-500 notranslate" translate="no">key</span>
                                            <span>Softcopy Digital</span>
                                        @endif
                                    </div>
                                    <div class="text-[10px] text-slate-400 uppercase tracking-wider mt-0.5">{{ $req->payment_method }} ({{ $req->payment_status }})</div>
                                </td>
                                <td class="py-3 px-4 text-center">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $reqStatusBadge }}">
                                        {{ $label }}
                                    </span>
                                    @if($req->status === 'rejected' && $req->rejection_reason)
                                        <div class="text-[10px] text-rose-500 mt-1 italic">{{ $req->rejection_reason }}</div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-12 text-center text-slate-400">
                                    <span class="material-symbols-outlined notranslate text-4xl block mb-2" translate="no">receipt_long</span>
                                    Belum ada permintaan voucher yang diajukan.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($requests->hasPages())
                <div class="p-3 border-t border-slate-200 dark:border-slate-700">
                    {{ $requests->links() }}
                </div>
            @endif
        </div>
    </div>

    {{-- MODAL BUAT PERMINTAAN VOUCHER --}}
    @if($showCreateModal)
        <div class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-sm flex items-start sm:items-center justify-center p-2 sm:p-4">
            <div class="relative my-auto w-full max-w-lg max-h-[calc(100dvh-1rem)] sm:max-h-[90vh] min-h-0 flex flex-col bg-white dark:bg-slate-800 rounded-2xl shadow-2xl border border-slate-200 dark:border-slate-700 overflow-hidden">
                <div class="flex items-center justify-between gap-3 px-4 sm:px-6 py-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 shrink-0">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="material-symbols-outlined notranslate text-indigo-600" translate="no">add_circle</span>
                        <h3 class="font-bold text-slate-900 dark:text-slate-100 text-sm sm:text-base">Buat Permintaan Voucher ke Admin</h3>
                    </div>
                    <button wire:click="closeCreateModal" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>

                <div class="p-4 sm:p-6 space-y-4 min-h-0 flex-1 overflow-y-auto">
                    {{-- Paket Selection --}}
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Pilih Paket Hotspot / Voucher *</label>
                        <select wire:model.live="service_profile_id" class="w-full text-xs rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-100">
                            <option value="">-- Pilih Paket Layanan --</option>
                            @foreach($packages as $pkg)
                                @php
                                    $pkgRetail = $pkg->promo_price ?: ($pkg->base_price ?: ($pkg->price ?: 0));
                                    $pkgCost = $pkg->reseller_price ?: ($pkg->cost_price ?: $pkgRetail);
                                @endphp
                                <option value="{{ $pkg->id }}">
                                    {{ $pkg->name }} (Jual: Rp {{ number_format($pkgRetail) }} | Modal: Rp {{ number_format($pkgCost) }})
                                </option>
                            @endforeach
                        </select>
                        @error('service_profile_id') <span class="text-rose-500 text-[11px]">{{ $message }}</span> @enderror
                    </div>

                    {{-- Quantity & Presets --}}
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Jumlah Voucher (Pcs / Lembar) *</label>
                        <div class="grid grid-cols-2 sm:grid-cols-4 items-center gap-1.5 mb-2">
                            @foreach([50, 100, 200, 500] as $preset)
                                <button type="button" wire:click="setQuantityPreset({{ $preset }})" class="flex-1 py-1 px-2 rounded-lg text-xs font-semibold border transition-all {{ $quantity === $preset ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-slate-50 dark:bg-slate-700 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-600 hover:bg-slate-100' }}">
                                    {{ $preset }} Pcs
                                </button>
                            @endforeach
                        </div>
                        <input type="number" wire:model.live.debounce.300ms="quantity" min="1" max="5000" placeholder="Ketik jumlah kustom..." class="w-full text-xs rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-100">
                        @error('quantity') <span class="text-rose-500 text-[11px]">{{ $message }}</span> @enderror
                    </div>

                    {{-- Live Calculation Box --}}
                    <div class="p-3.5 rounded-xl bg-gradient-to-br from-indigo-50/70 to-slate-50 dark:from-indigo-950/40 dark:to-slate-800 border border-indigo-100 dark:border-indigo-900/50 space-y-1.5 text-xs">
                        <div class="flex items-center justify-between gap-2 text-slate-600 dark:text-slate-400">
                            <span class="min-w-0">Harga Jual Satuan:</span>
                            <span class="font-bold text-slate-800 dark:text-slate-200 shrink-0">Rp {{ number_format($calc_unit_price) }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2 text-slate-600 dark:text-slate-400">
                            <span class="min-w-0">Harga Modal Reseller:</span>
                            <span class="font-bold text-slate-800 dark:text-slate-200 shrink-0">Rp {{ number_format($calc_cost_price) }}</span>
                        </div>
                        <div class="h-px bg-slate-200 dark:bg-slate-700 my-1"></div>
                        <div class="flex items-center justify-between gap-2 text-xs sm:text-sm font-bold">
                            <span class="text-indigo-900 dark:text-indigo-200 min-w-0">Total Modal:</span>
                            <span class="text-indigo-700 dark:text-indigo-300 shrink-0">Rp {{ number_format($calc_total_amount) }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2 text-xs text-emerald-600 dark:text-emerald-400 font-semibold">
                            <span class="min-w-0">Estimasi Keuntungan:</span>
                            <span class="shrink-0">+ Rp {{ number_format($calc_estimated_profit) }}</span>
                        </div>
                    </div>

                    {{-- Delivery Type & Payment Method --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis Penyerahan</label>
                            <select wire:model="delivery_type" class="w-full text-xs rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-100">
                                <option value="physical_print">Cetak Fisik (Kertas/Karton)</option>
                                <option value="digital">Digital (Kode Softcopy)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Metode Pembayaran</label>
                            <select wire:model="payment_method" class="w-full text-xs rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-100">
                                <option value="deposit">Potong Saldo Deposit</option>
                                <option value="cash">Tunai saat Ambil Voucher</option>
                                <option value="tempo">Tempo / Konsinyasi</option>
                            </select>
                        </div>
                    </div>

                    {{-- Voucher Template Selection (for physical print) --}}
                    @if($delivery_type === 'physical_print')
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Pilihan Desain Template (Opsional)</label>
                            <select wire:model="voucher_template_id" class="w-full text-xs rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-100">
                                <option value="">Template Standar Kantor / Default</option>
                                @foreach($templates as $tpl)
                                    <option value="{{ $tpl->id }}">{{ $tpl->name }} {{ $tpl->is_default ? '(Default)' : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    {{-- Notes --}}
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan Tambahan (Opsional)</label>
                        <textarea wire:model="notes" rows="2" placeholder="Misal: Mohon dipotong rapi / perlu dikirim ke pos reseller / minta prefix MSTORE" class="w-full text-xs rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-100"></textarea>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:flex sm:items-center sm:justify-end gap-2 px-4 sm:px-6 py-3.5 sm:py-4 border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 shrink-0">
                    <button wire:click="closeCreateModal" class="min-h-11 px-3 sm:px-4 py-2 text-xs font-medium text-slate-600 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700 rounded-lg text-center">
                        Batal
                    </button>
                    <button wire:click="submitRequest" wire:loading.attr="disabled" class="min-h-11 inline-flex items-center justify-center px-3 sm:px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-sm leading-tight text-center">
                        <span wire:loading.remove wire:target="submitRequest" class="material-symbols-outlined notranslate mr-1.5 shrink-0" translate="no" style="font-size:16px">send</span>
                        <span wire:loading wire:target="submitRequest" class="material-symbols-outlined notranslate mr-1.5 animate-spin shrink-0" translate="no" style="font-size:16px">sync</span>
                        <span>Kirim Permintaan</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- Hidden form for printing vouchers --}}
    <form id="resellerPrintVoucherForm" method="POST" action="{{ route('reseller-portal.sales.voucher.print') }}" target="_blank" class="hidden">
        @csrf
        <input type="hidden" name="ids_string" id="resellerPrintIdsString">
        <input type="hidden" name="template_id" id="resellerPrintTemplateId">
    </form>

    {{-- Quick Action Modal --}}
    <x-quick-action-modal model="quickModalOpen" on-close="closeQuickModal()">
        <div class="space-y-3">
            <template x-if="activeItem.has_vouchers">
                <button type="button"
                        @click="$wire.printVouchers(activeItem.id); closeQuickModal();"
                        class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-sm transition cursor-pointer">
                    <span>🖨️</span>
                    <span>Cetak Voucher Mandiri</span>
                </button>
            </template>

            <div class="grid grid-cols-2 gap-2.5 text-xs bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700/80 rounded-xl p-3">
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Jumlah</div>
                    <div class="font-semibold text-slate-800 dark:text-slate-100 mt-0.5" x-text="activeItem.quantity || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Tipe Pengiriman</div>
                    <div class="font-semibold text-slate-800 dark:text-slate-100 mt-0.5" x-text="activeItem.delivery_type || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Harga Jual / Modal</div>
                    <div class="text-slate-700 dark:text-slate-200 mt-0.5" x-text="(activeItem.unit_price || '-') + ' / ' + (activeItem.cost_price || '-')"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Total Modal</div>
                    <div class="font-bold text-emerald-600 dark:text-emerald-400 mt-0.5" x-text="activeItem.total_amount || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Estimasi Margin</div>
                    <div class="font-semibold text-slate-800 dark:text-slate-100 mt-0.5" x-text="activeItem.estimated_profit || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Pembayaran</div>
                    <div class="text-slate-700 dark:text-slate-200 mt-0.5" x-text="activeItem.payment_info || '-'"></div>
                </div>
                <template x-if="activeItem.notes">
                    <div class="col-span-2 pt-1 border-t border-slate-200/70 dark:border-slate-700/70">
                        <div class="text-[10px] uppercase tracking-wider text-slate-400">Catatan</div>
                        <div class="text-slate-700 dark:text-slate-200 italic mt-0.5" x-text="activeItem.notes"></div>
                    </div>
                </template>
                <template x-if="activeItem.rejection_reason">
                    <div class="col-span-2 pt-1 border-t border-slate-200/70 dark:border-slate-700/70">
                        <div class="text-[10px] uppercase tracking-wider text-rose-500">Alasan Penolakan</div>
                        <div class="text-rose-600 dark:text-rose-400 mt-0.5" x-text="activeItem.rejection_reason"></div>
                    </div>
                </template>
            </div>
        </div>

        <x-slot:destructive>
            <template x-if="activeItem.is_pending">
                <button type="button"
                        @click="if (confirm('Yakin ingin membatalkan permintaan ini?')) { $wire.cancelRequest(activeItem.id); closeQuickModal(); }"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium text-rose-700 bg-rose-50 border border-rose-200 rounded-xl hover:bg-rose-100 transition dark:text-rose-300 dark:bg-rose-900/30 dark:border-rose-800/60 cursor-pointer">
                    <span>❌</span>
                    <span>Batalkan Permintaan</span>
                </button>
            </template>
        </x-slot:destructive>
    </x-quick-action-modal>
</div>

@push('scripts')
<script>
    document.addEventListener('livewire:init', () => {
        Livewire.on('open-print-dialog', (data) => {
            const ids = data.ids || (data[0] ? data[0].ids : '');
            const templateId = data.template_id || (data[0] ? data[0].template_id : '');

            document.getElementById('resellerPrintIdsString').value = ids;
            document.getElementById('resellerPrintTemplateId').value = templateId || '';
            document.getElementById('resellerPrintVoucherForm').submit();
        });
    });
</script>
@endpush
