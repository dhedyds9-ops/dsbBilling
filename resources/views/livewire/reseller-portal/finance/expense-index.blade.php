<div class="p-0 sm:p-4 bg-slate-50 dark:bg-slate-900/30 min-w-0 max-w-full overflow-x-hidden" x-data="{ quickModalOpen: false, activeItem: {}, closeQuickModal() { this.quickModalOpen = false; this.activeItem = {}; } }">

    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:gap-4 mb-4 sm:mb-6">
        <div class="min-w-0">
            <h1 class="text-lg sm:text-xl font-bold text-slate-900 dark:text-white flex items-center gap-2">
                <span class="material-symbols-outlined notranslate text-primary-600 shrink-0" translate="no">receipt_long</span>
                <span class="truncate">Pengeluaran Reseller</span>
            </h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Kelola dan catat semua biaya operasional, perlengkapan jaringan, dan pengeluaran harian Anda.</p>
        </div>
        <button wire:click="openCreateModal" type="button" class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-primary-600 hover:bg-primary-700 text-white text-sm font-semibold shadow-sm hover:shadow-md transition-all whitespace-nowrap shrink-0">
            <span class="material-symbols-outlined notranslate text-lg" translate="no">add_circle</span>
            Tambah Pengeluaran
        </button>
    </div>

    <!-- Flash Alert -->
    @if (session()->has('success'))
        <div class="mb-6 p-4 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 flex items-center justify-between text-emerald-800 dark:text-emerald-300 text-sm">
            <div class="flex items-center gap-2.5">
                <span class="material-symbols-outlined notranslate text-xl" translate="no">check_circle</span>
                <span>{{ session('success') }}</span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-700 dark:hover:text-emerald-200">
                <span class="material-symbols-outlined notranslate text-base" translate="no">close</span>
            </button>
        </div>
    @endif

    <!-- Stat Summary Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4 mb-4 sm:mb-6">
        <!-- Bulan Ini -->
        <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-100 dark:border-slate-700 p-3 sm:p-5 min-w-0">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[10px] sm:text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider truncate">Bulan Ini</p>
                    <p class="text-base sm:text-2xl font-extrabold text-rose-600 dark:text-rose-400 mt-1 sm:mt-2 truncate">
                        Rp {{ number_format($monthTotal, 0, ',', '.') }}
                    </p>
                    <p class="text-[10px] sm:text-xs text-slate-400 dark:text-slate-500 mt-0.5 sm:mt-1 truncate">{{ now()->translatedFormat('F Y') }}</p>
                </div>
                <div class="p-2 sm:p-3 rounded-xl bg-rose-100 dark:bg-rose-900/30 text-rose-600 dark:text-rose-400 shrink-0">
                    <span class="material-symbols-outlined notranslate text-lg sm:text-2xl" translate="no">trending_down</span>
                </div>
            </div>
        </div>

        <!-- Hari Ini -->
        <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-100 dark:border-slate-700 p-3 sm:p-5 min-w-0">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[10px] sm:text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider truncate">Hari Ini</p>
                    <p class="text-base sm:text-2xl font-extrabold text-amber-600 dark:text-amber-400 mt-1 sm:mt-2 truncate">
                        Rp {{ number_format($todayTotal, 0, ',', '.') }}
                    </p>
                    <p class="text-[10px] sm:text-xs text-slate-400 dark:text-slate-500 mt-0.5 sm:mt-1 truncate">{{ today()->format('d M Y') }}</p>
                </div>
                <div class="p-2 sm:p-3 rounded-xl bg-amber-100 dark:bg-amber-900/30 text-amber-600 dark:text-amber-400 shrink-0">
                    <span class="material-symbols-outlined notranslate text-lg sm:text-2xl" translate="no">calendar_today</span>
                </div>
            </div>
        </div>

        <!-- Total Transaksi -->
        <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-100 dark:border-slate-700 p-3 sm:p-5 min-w-0">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[10px] sm:text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider truncate">Total Catatan</p>
                    <p class="text-base sm:text-2xl font-extrabold text-slate-900 dark:text-white mt-1 sm:mt-2 truncate">
                        {{ number_format($totalTransactions, 0, ',', '.') }}
                        <span class="text-xs sm:text-sm font-medium text-slate-400">item</span>
                    </p>
                    <p class="text-[10px] sm:text-xs text-slate-400 dark:text-slate-500 mt-0.5 sm:mt-1 truncate">Sepanjang waktu</p>
                </div>
                <div class="p-2 sm:p-3 rounded-xl bg-sky-100 dark:bg-sky-900/30 text-sky-600 dark:text-sky-400 shrink-0">
                    <span class="material-symbols-outlined notranslate text-lg sm:text-2xl" translate="no">receipt_long</span>
                </div>
            </div>
        </div>

        <!-- Pending Approval -->
        <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-100 dark:border-slate-700 p-3 sm:p-5 min-w-0">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[10px] sm:text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider truncate">Menunggu Approval</p>
                    <p class="text-base sm:text-2xl font-extrabold text-indigo-600 dark:text-indigo-400 mt-1 sm:mt-2 truncate">
                        {{ number_format($pendingApproval, 0, ',', '.') }}
                        <span class="text-xs sm:text-sm font-medium text-slate-400">item</span>
                    </p>
                    <p class="text-[10px] sm:text-xs text-slate-400 dark:text-slate-500 mt-0.5 sm:mt-1 truncate">Perlu konfirmasi</p>
                </div>
                <div class="p-2 sm:p-3 rounded-xl bg-indigo-100 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400 shrink-0">
                    <span class="material-symbols-outlined notranslate text-lg sm:text-2xl" translate="no">pending</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Toolbar & Filter -->
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-3 sm:p-4 mb-6">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <!-- Search -->
            <div class="w-full lg:w-72 relative">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                    <span class="material-symbols-outlined notranslate text-lg" translate="no">search</span>
                </span>
                <input wire:model.live.debounce.300ms="search" type="text" placeholder="Cari keterangan, kode..." 
                       class="w-full pl-9 pr-3 py-2 text-xs rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-primary-500 focus:outline-none">
            </div>

            <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 w-full lg:w-auto">
                <!-- Category -->
                <select wire:model.live="filterCategory" class="w-full sm:w-auto pl-3.5 pr-10 py-2 text-xs rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-primary-500 focus:outline-none cursor-pointer">
                    <option value="">Semua Kategori</option>
                    @foreach($categories as $key => $name)
                        <option value="{{ $key }}">{{ $name }}</option>
                    @endforeach
                </select>

                <!-- Status -->
                <select wire:model.live="filterStatus" class="w-full sm:w-auto pl-3.5 pr-10 py-2 text-xs rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-primary-500 focus:outline-none cursor-pointer">
                    <option value="">Semua Status</option>
                    <option value="approved">Disetujui</option>
                    <option value="pending_approval">Menunggu</option>
                    <option value="draft">Draft</option>
                </select>

                <!-- Date Range -->
                <div class="col-span-2 sm:col-auto flex items-center gap-1.5 w-full sm:w-auto">
                    <input wire:model.live="startDate" type="date" class="w-1/2 sm:w-auto px-2 py-2 text-xs rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-primary-500 focus:outline-none" title="Dari Tanggal">
                    <span class="text-slate-400 text-xs">-</span>
                    <input wire:model.live="endDate" type="date" class="w-1/2 sm:w-auto px-2 py-2 text-xs rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-primary-500 focus:outline-none" title="Sampai Tanggal">
                </div>

                <!-- Per Page -->
                <select wire:model.live="perPage" aria-label="Jumlah data per halaman" class="col-span-2 sm:col-auto w-full sm:w-auto pl-3 pr-8 py-2 text-xs rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-primary-500 focus:outline-none cursor-pointer">
                    <option value="20">20 / hal</option>
                    <option value="50">50 / hal</option>
                    <option value="100">100 / hal</option>
                    <option value="999999">Semua</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Data Table -->
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 dark:bg-slate-700/50 border-b border-slate-200 dark:border-slate-700 text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                    <tr>
                        <th class="w-[95px] px-2 py-3.5 text-center whitespace-nowrap">Aksi</th>
                        <th class="px-4 py-3.5">Tanggal & Kode</th>
                        <th class="px-4 py-3.5">Kategori</th>
                        <th class="px-4 py-3.5">Keterangan</th>
                        <th class="px-4 py-3.5">Bukti / Nota</th>
                        <th class="px-4 py-3.5 text-right">Nominal</th>
                        <th class="px-4 py-3.5 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                    @forelse($expenses as $item)
                        @php
                            $catBadge = match($item->category) {
                                'operasional' => 'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-300',
                                'perawatan' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
                                'pegawai' => 'bg-purple-100 text-purple-800 dark:bg-purple-900/40 dark:text-purple-300',
                                'isp_tools' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
                                'sewa' => 'bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-300',
                                default => 'bg-slate-100 text-slate-800 dark:bg-slate-700 dark:text-slate-300'
                            };

                            $statusBadge = match($item->status) {
                                'approved' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
                                'pending_approval' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
                                'rejected' => 'bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-300',
                                default => 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300'
                            };

                            $statusDot = match($item->status) {
                                'approved' => 'bg-emerald-500',
                                'pending_approval' => 'bg-amber-500',
                                'rejected' => 'bg-rose-500',
                                default => 'bg-slate-400'
                            };

                            $statusLabel = match($item->status) {
                                'approved' => 'Disetujui',
                                'pending_approval' => 'Menunggu',
                                'rejected' => 'Ditolak',
                                default => 'Draft'
                            };

                            $quickPayload = [
                                'id' => $item->id,
                                'code' => $item->code ?? ('EXP-' . $item->id),
                                'title' => $categories[$item->category] ?? ucfirst($item->category ?? 'Pengeluaran'),
                                'subtitle' => ($item->expense_date ? $item->expense_date->format('d M Y') : '-') . ' • Rp ' . number_format($item->amount, 0, ',', '.'),
                                'status_badge_class' => $statusBadge,
                                'status_dot_class' => $statusDot,
                                'status_label' => $statusLabel,
                                'expense_date' => $item->expense_date ? $item->expense_date->format('d M Y') : '-',
                                'category' => $categories[$item->category] ?? ucfirst($item->category ?? 'Lain'),
                                'description' => $item->description ?? '-',
                                'reject_reason' => $item->reject_reason ?? null,
                                'amount' => 'Rp ' . number_format($item->amount, 0, ',', '.'),
                                'attachment_url' => $item->attachment_file ? Storage::disk('public')->url($item->attachment_file) : null,
                            ];
                        @endphp
                        <tr class="hover:bg-slate-50/80 dark:hover:bg-slate-700/30 transition-colors">
                            <td class="w-[95px] px-2 py-3.5 text-center whitespace-nowrap">
                                <button type="button"
                                        @click="activeItem = {{ \Illuminate\Support\Js::from($quickPayload) }}; quickModalOpen = true;"
                                        class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                    ⚡ Kelola
                                </button>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <p class="text-xs font-semibold text-slate-900 dark:text-white">
                                    {{ $item->expense_date ? $item->expense_date->format('d M Y') : '-' }}
                                </p>
                                <p class="text-[11px] font-mono text-slate-400 dark:text-slate-500 mt-0.5">
                                    {{ $item->code ?? '-' }}
                                </p>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium {{ $catBadge }}">
                                    {{ $categories[$item->category] ?? ucfirst($item->category ?? 'Lain') }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5 max-w-xs">
                                <p class="text-xs text-slate-800 dark:text-slate-200 line-clamp-2">
                                    {{ $item->description }}
                                </p>
                                @if($item->reject_reason)
                                    <p class="text-[10px] text-rose-500 mt-0.5">Alasan tolak: {{ $item->reject_reason }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                @if($item->attachment_file)
                                    <a href="{{ Storage::disk('public')->url($item->attachment_file) }}" target="_blank" class="inline-flex items-center gap-1 text-xs font-medium text-primary-600 hover:text-primary-700 dark:text-primary-400 hover:underline">
                                        <span class="material-symbols-outlined notranslate text-sm" translate="no">attach_file</span>
                                        Lihat Nota
                                    </a>
                                @else
                                    <span class="text-xs text-slate-400 dark:text-slate-500">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap text-right font-mono font-bold text-sm text-slate-900 dark:text-white">
                                Rp {{ number_format($item->amount, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap text-center">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $statusBadge }}">
                                    {{ $statusLabel }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-12 text-center">
                                <div class="flex flex-col items-center justify-center">
                                    <div class="w-12 h-12 rounded-full bg-slate-100 dark:bg-slate-700/60 flex items-center justify-center text-slate-400 mb-3">
                                        <span class="material-symbols-outlined notranslate text-2xl" translate="no">receipt_long</span>
                                    </div>
                                    <p class="text-sm font-semibold text-slate-700 dark:text-slate-300">Belum ada catatan pengeluaran</p>
                                    <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">Gunakan tombol "Tambah Pengeluaran" di atas untuk mencatat biaya operasional pertama Anda.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($expenses->hasPages())
            <div class="p-3 sm:p-4 border-t border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/50 flex justify-center sm:justify-start overflow-x-auto">
                {{ $expenses->links() }}
            </div>
        @endif
    </div>

    <!-- Create / Edit Modal -->
    @if($showModal)
    <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <div class="flex min-h-[100dvh] items-center justify-center p-2 sm:min-h-screen sm:p-4">
            <div wire:click="closeModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity"></div>

            <div class="relative z-10 flex w-full max-w-lg max-h-[calc(100dvh-1rem)] sm:max-h-[90vh] min-h-0 flex-col overflow-hidden bg-white dark:bg-slate-800 rounded-2xl text-left shadow-xl transform transition-all border border-slate-200 dark:border-slate-700">
                <form wire:submit.prevent="save" class="min-h-0 flex flex-col">
                    <!-- Modal Header -->
                    <div class="px-4 sm:px-6 py-4 border-b border-slate-100 dark:border-slate-700 flex items-center justify-between gap-3 shrink-0">
                        <h3 class="min-w-0 text-sm sm:text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <span class="material-symbols-outlined notranslate text-primary-600" translate="no">
                                {{ $isEditing ? 'edit_note' : 'add_circle' }}
                            </span>
                            {{ $isEditing ? 'Edit Pengeluaran' : 'Catat Pengeluaran Baru' }}
                        </h3>
                        <button type="button" wire:click="closeModal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-300">
                            <span class="material-symbols-outlined notranslate text-xl" translate="no">close</span>
                        </button>
                    </div>

                    <!-- Modal Body -->
                    <div class="p-4 space-y-4 min-h-0 flex-1 overflow-y-auto">
                        <!-- Tanggal & Kategori -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                    Tanggal <span class="text-rose-500">*</span>
                                </label>
                                <input wire:model="expense_date" type="date" class="w-full px-3 py-2 text-xs rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-primary-500 focus:outline-none @error('expense_date') border-rose-500 @enderror">
                                @error('expense_date') <span class="text-rose-500 text-[11px] mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                    Kategori <span class="text-rose-500">*</span>
                                </label>
                                <select wire:model="category" class="w-full pl-3.5 pr-10 py-2 text-xs rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-primary-500 focus:outline-none cursor-pointer @error('category') border-rose-500 @enderror">
                                    @foreach($categories as $key => $name)
                                        <option value="{{ $key }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                                @error('category') <span class="text-rose-500 text-[11px] mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <!-- Nominal -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Nominal Pengeluaran (Rp) <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <span class="absolute left-3 top-1/2 -translate-y-1/2 font-bold text-xs text-slate-400">Rp</span>
                                <input wire:model="amount" type="number" step="any" min="0" placeholder="Contoh: 150000"
                                       class="w-full pl-9 pr-3 py-2 text-sm font-semibold rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-primary-500 focus:outline-none @error('amount') border-rose-500 @enderror">
                            </div>
                            @error('amount') <span class="text-rose-500 text-[11px] mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Keterangan -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Keterangan / Uraian Biaya <span class="text-rose-500">*</span>
                            </label>
                            <textarea wire:model="description" rows="3" placeholder="Contoh: Pembelian kabel dropcore 1 roll 1000m untuk pelanggan RT 04"
                                      class="w-full px-3 py-2 text-xs rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-primary-500 focus:outline-none @error('description') border-rose-500 @enderror"></textarea>
                            @error('description') <span class="text-rose-500 text-[11px] mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Status -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Status Pencatatan <span class="text-rose-500">*</span>
                            </label>
                            <select wire:model="status" class="w-full pl-3.5 pr-10 py-2 text-xs rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-primary-500 focus:outline-none cursor-pointer @error('status') border-rose-500 @enderror">
                                <option value="approved">Selesai / Sudah Terbayar (Approved)</option>
                                <option value="pending_approval">Menunggu Persetujuan Admin (Pending)</option>
                                <option value="draft">Draft (Belum Final)</option>
                            </select>
                            @error('status') <span class="text-rose-500 text-[11px] mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <!-- Upload Struk / Bukti Nota -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Bukti / Struk / Nota (Opsional)
                            </label>
                            <div class="mt-1 flex justify-center px-4 pt-4 pb-4 border-2 border-slate-200 dark:border-slate-700 border-dashed rounded-xl bg-slate-50/50 dark:bg-slate-900/30">
                                <div class="space-y-1 text-center">
                                    <span class="material-symbols-outlined notranslate text-3xl text-slate-400" translate="no">upload_file</span>
                                    <div class="flex text-xs text-slate-600 dark:text-slate-400 justify-center">
                                        <label for="attachment-upload" class="relative cursor-pointer font-semibold text-primary-600 hover:text-primary-500 focus-within:outline-none">
                                            <span>Pilih file nota</span>
                                            <input id="attachment-upload" wire:model="attachment" type="file" class="sr-only" accept="image/*,application/pdf">
                                        </label>
                                    </div>
                                    <p class="text-[10px] text-slate-400">PNG, JPG, PDF max 3MB</p>
                                </div>
                            </div>

                            <div wire:loading wire:target="attachment" class="text-xs text-primary-600 mt-1.5 flex items-center gap-1">
                                <span class="material-symbols-outlined notranslate text-sm animate-spin" translate="no">progress_activity</span>
                                Mengupload file...
                            </div>

                            @if ($attachment)
                                <div class="mt-2 p-2 rounded-lg bg-emerald-50 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-400 text-xs flex items-center justify-between">
                                    <span class="truncate">File dipilih: {{ $attachment->getClientOriginalName() }}</span>
                                    <button type="button" wire:click="$set('attachment', null)" class="text-rose-500 hover:text-rose-700">
                                        <span class="material-symbols-outlined notranslate text-sm" translate="no">close</span>
                                    </button>
                                </div>
                            @elseif ($existingAttachment)
                                <div class="mt-2 p-2 rounded-lg bg-slate-100 dark:bg-slate-700/60 text-slate-700 dark:text-slate-300 text-xs flex items-center justify-between">
                                    <span class="truncate">Lampiran tersimpan</span>
                                    <a href="{{ Storage::disk('public')->url($existingAttachment) }}" target="_blank" class="text-primary-600 hover:underline">Lihat</a>
                                </div>
                            @endif
                            @error('attachment') <span class="text-rose-500 text-[11px] mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <!-- Modal Footer -->
                    <div class="px-4 sm:px-6 py-4 bg-slate-50 dark:bg-slate-700/40 border-t border-slate-100 dark:border-slate-700 grid grid-cols-2 gap-2 shrink-0">
                        <button type="button" wire:click="closeModal" class="min-h-11 px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors">
                            Batal
                        </button>
                        <button type="submit" wire:loading.attr="disabled" class="min-h-11 px-3 py-2 rounded-lg bg-primary-600 hover:bg-primary-700 text-xs font-semibold text-white shadow-sm transition-colors flex items-center justify-center gap-1.5">
                            <span wire:loading.remove wire:target="save" class="material-symbols-outlined notranslate text-base" translate="no">save</span>
                            <span wire:loading wire:target="save" class="material-symbols-outlined notranslate text-base animate-spin" translate="no">progress_activity</span>
                            {{ $isEditing ? 'Perbarui Pengeluaran' : 'Simpan Pengeluaran' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif

    <!-- Delete Confirmation Modal -->
    @if($showDeleteModal)
    <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <div class="flex min-h-[100dvh] items-center justify-center p-2 sm:min-h-screen sm:p-4">
            <div wire:click="cancelDelete" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity"></div>

            <div class="relative z-10 w-full max-w-md bg-white dark:bg-slate-800 rounded-2xl text-left overflow-hidden shadow-xl transform transition-all border border-slate-200 dark:border-slate-700 p-4">
                <div class="flex items-start gap-4">
                    <div class="w-10 h-10 rounded-full bg-rose-100 dark:bg-rose-900/40 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined notranslate text-xl" translate="no">warning</span>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Hapus Data Pengeluaran?</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 leading-relaxed">
                            Apakah Anda yakin ingin menghapus catatan pengeluaran ini? Tindakan ini tidak dapat dibatalkan.
                        </p>
                    </div>
                </div>

                <div class="mt-6 grid grid-cols-2 gap-2">
                    <button type="button" wire:click="cancelDelete" class="min-h-11 px-3 py-2 rounded-lg border border-slate-200 dark:border-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors">
                        Batal
                    </button>
                    <button type="button" wire:click="deleteExpense" class="min-h-11 px-3 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-xs font-semibold text-white shadow-sm transition-colors">
                        Hapus Sekarang
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- Quick Action Modal --}}
    <x-quick-action-modal model="quickModalOpen" on-close="closeQuickModal()">
        <div class="space-y-3">
            <div class="grid grid-cols-2 gap-2.5 text-xs bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700/80 rounded-xl p-3">
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Tanggal</div>
                    <div class="font-semibold text-slate-800 dark:text-slate-100 mt-0.5" x-text="activeItem.expense_date || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Nominal</div>
                    <div class="font-bold text-slate-900 dark:text-white mt-0.5" x-text="activeItem.amount || '-'"></div>
                </div>
                <div class="col-span-2 pt-1 border-t border-slate-200/70 dark:border-slate-700/70">
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Keterangan</div>
                    <div class="text-slate-700 dark:text-slate-200 mt-0.5 break-words" x-text="activeItem.description || '-'"></div>
                </div>
                <template x-if="activeItem.reject_reason">
                    <div class="col-span-2 pt-1 border-t border-slate-200/70 dark:border-slate-700/70">
                        <div class="text-[10px] uppercase tracking-wider text-rose-500">Alasan Ditolak</div>
                        <div class="text-rose-600 dark:text-rose-400 mt-0.5" x-text="activeItem.reject_reason"></div>
                    </div>
                </template>
            </div>

            <template x-if="activeItem.attachment_url">
                <a :href="activeItem.attachment_url" target="_blank" rel="noopener noreferrer"
                   class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium text-indigo-700 bg-indigo-50 border border-indigo-200 rounded-xl hover:bg-indigo-100 transition dark:text-indigo-300 dark:bg-indigo-900/30 dark:border-indigo-800/60">
                    <span>📎</span>
                    <span>Lihat Bukti / Nota</span>
                </a>
            </template>
        </div>

        <x-slot:utility>
            <button type="button"
                    @click="$wire.openEditModal(activeItem.id); closeQuickModal();"
                    class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium text-amber-700 bg-amber-50 border border-amber-200 rounded-xl hover:bg-amber-100 transition dark:text-amber-300 dark:bg-amber-900/30 dark:border-amber-800/60 cursor-pointer">
                <span>✏️</span>
                <span>Edit</span>
            </button>
        </x-slot:utility>

        <x-slot:destructive>
            <button type="button"
                    @click="$wire.confirmDelete(activeItem.id); closeQuickModal();"
                    class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium text-rose-700 bg-rose-50 border border-rose-200 rounded-xl hover:bg-rose-100 transition dark:text-rose-300 dark:bg-rose-900/30 dark:border-rose-800/60 cursor-pointer">
                <span>🗑️</span>
                <span>Hapus</span>
            </button>
        </x-slot:destructive>
    </x-quick-action-modal>
</div>
