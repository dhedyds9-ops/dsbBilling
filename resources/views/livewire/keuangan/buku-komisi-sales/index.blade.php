<div class="min-w-0 max-w-full overflow-x-hidden">
    <div class="mb-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-slate-800 dark:text-slate-100">Buku Komisi Sales</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Akumulasi komisi per sales dari invoice yang lunas, beserta pencairannya.</p>
        </div>
        <button type="button" wire:click="sync" wire:loading.attr="disabled"
            class="inline-flex items-center justify-center gap-2 px-4 py-2 bg-indigo-500 hover:bg-indigo-600 disabled:opacity-60 text-white rounded-lg text-sm font-medium transition-colors whitespace-nowrap">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">sync</span>
            <span wire:loading.remove wire:target="sync">Sinkron Komisi</span>
            <span wire:loading wire:target="sync">Menyinkronkan...</span>
        </button>
    </div>

    <div class="space-y-4">
        @if (session()->has('success'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-300">
                {{ session('success') }}
            </div>
        @endif
        @if (session()->has('error'))
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-800/60 dark:bg-rose-950/40 dark:text-rose-300">
                {{ session('error') }}
            </div>
        @endif

        {{-- KPI CARDS --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
            <div class="relative overflow-hidden min-w-0 rounded-xl border border-indigo-200 dark:border-indigo-800/60 shadow-sm bg-gradient-to-br from-indigo-50 to-white dark:from-indigo-950/50 dark:to-slate-800">
                <div class="p-3.5 sm:p-4">
                    <h3 class="text-[11px] sm:text-xs font-bold text-indigo-600 dark:text-indigo-500 uppercase tracking-wider mb-1">TOTAL KOMISI</h3>
                    <span class="block text-lg sm:text-xl lg:text-2xl font-black text-slate-800 dark:text-slate-100 tracking-tight truncate">Rp {{ number_format(($totals['paid_total'] ?? 0) + ($totals['unpaid_total'] ?? 0), 0, ',', '.') }}</span>
                    <p class="text-[10px] text-slate-400 mt-0.5 truncate">{{ number_format($totals['entry_count'] ?? 0, 0, ',', '.') }} transaksi komisi</p>
                </div>
            </div>
            <div class="relative overflow-hidden min-w-0 rounded-xl border border-emerald-200 dark:border-emerald-800/60 shadow-sm bg-gradient-to-br from-emerald-50 to-white dark:from-emerald-950/50 dark:to-slate-800">
                <div class="p-3.5 sm:p-4">
                    <h3 class="text-[11px] sm:text-xs font-bold text-emerald-600 dark:text-emerald-500 uppercase tracking-wider mb-1">SUDAH DIBAYAR</h3>
                    <span class="block text-lg sm:text-xl lg:text-2xl font-black text-slate-800 dark:text-slate-100 tracking-tight truncate">Rp {{ number_format($totals['paid_total'] ?? 0, 0, ',', '.') }}</span>
                    <p class="text-[10px] text-slate-400 mt-0.5 truncate">Komisi yang sudah dicairkan</p>
                </div>
            </div>
            <div class="relative overflow-hidden min-w-0 rounded-xl border border-amber-200 dark:border-amber-800/60 shadow-sm bg-gradient-to-br from-amber-50 to-white dark:from-amber-950/50 dark:to-slate-800">
                <div class="p-3.5 sm:p-4">
                    <h3 class="text-[11px] sm:text-xs font-bold text-amber-600 dark:text-amber-500 uppercase tracking-wider mb-1">BELUM DIBAYAR</h3>
                    <span class="block text-lg sm:text-xl lg:text-2xl font-black text-slate-800 dark:text-slate-100 tracking-tight truncate">Rp {{ number_format($totals['unpaid_total'] ?? 0, 0, ',', '.') }}</span>
                    <p class="text-[10px] text-slate-400 mt-0.5 truncate">Outstanding siap dicairkan</p>
                </div>
            </div>
            <div class="relative overflow-hidden min-w-0 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm bg-gradient-to-br from-slate-50 to-white dark:from-slate-800 dark:to-slate-900">
                <div class="p-3.5 sm:p-4">
                    <h3 class="text-[11px] sm:text-xs font-bold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1">JUMLAH SALES</h3>
                    <span class="block text-lg sm:text-xl lg:text-2xl font-black text-slate-800 dark:text-slate-100 tracking-tight truncate">{{ number_format($totals['sales_count'] ?? 0, 0, ',', '.') }}</span>
                    <p class="text-[10px] text-slate-400 mt-0.5 truncate">Sales dengan komisi tercatat</p>
                </div>
            </div>
        </div>

        {{-- TABLE --}}
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm">
            <div class="p-3 sm:p-4 border-b border-slate-200 dark:border-slate-700 flex flex-col sm:flex-row sm:items-center gap-2.5">
                <div class="relative w-full sm:flex-1 sm:max-w-xs">
                    <span class="material-symbols-outlined notranslate absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" translate="no" style="font-size:18px">search</span>
                    <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari nama sales..."
                        class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 text-sm rounded-lg block w-full pl-9 pr-3 py-2">
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 dark:bg-slate-900/40 text-slate-500 dark:text-slate-400 text-xs uppercase">
                        <tr>
                            <th class="px-3 py-2.5 text-left">Sales</th>
                            <th class="px-3 py-2.5 text-center">Transaksi</th>
                            <th class="px-3 py-2.5 text-right">Total Komisi</th>
                            <th class="px-3 py-2.5 text-right">Sudah Dibayar</th>
                            <th class="px-3 py-2.5 text-right">Belum Dibayar</th>
                            <th class="px-3 py-2.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                        @forelse ($this->salesSummary as $row)
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30">
                                <td class="px-3 py-2.5">
                                    <div class="flex items-center gap-2">
                                        <span class="material-symbols-outlined notranslate text-slate-400" translate="no" style="font-size:18px">person</span>
                                        <span class="font-medium text-slate-800 dark:text-slate-100">{{ $row['sales_name'] }}</span>
                                    </div>
                                </td>
                                <td class="px-3 py-2.5 text-center text-slate-600 dark:text-slate-300">{{ number_format($row['entry_count'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2.5 text-right font-semibold text-slate-800 dark:text-slate-100">Rp {{ number_format($row['paid_total'] + $row['unpaid_total'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2.5 text-right text-emerald-600 dark:text-emerald-400">Rp {{ number_format($row['paid_total'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2.5 text-right font-bold {{ $row['unpaid_total'] > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-400' }}">Rp {{ number_format($row['unpaid_total'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2.5 text-right whitespace-nowrap">
                                    <button type="button" wire:click="openDetail({{ $row['sales_id'] }})" class="px-2.5 py-1 rounded-md text-xs font-medium bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-700 dark:hover:bg-slate-600 dark:text-slate-200 mr-1">Detail</button>
                                    <button type="button" wire:click="openPayout({{ $row['sales_id'] }})" @disabled($row['unpaid_total'] <= 0)
                                        class="px-2.5 py-1 rounded-md text-xs font-medium bg-emerald-500 hover:bg-emerald-600 text-white disabled:opacity-40 disabled:cursor-not-allowed">Cairkan</button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-3 py-10 text-center text-slate-400">
                                    Belum ada komisi sales tercatat. Pastikan setting persen komisi & sales pelanggan sudah diatur, lalu klik "Sinkron Komisi".
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- DETAIL ENTRIES --}}
        @if ($this->detailSalesId)
            <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm">
                <div class="p-3 sm:p-4 border-b border-slate-200 dark:border-slate-700 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
                    <h2 class="text-sm font-bold text-slate-800 dark:text-slate-100">Rincian Komisi: {{ $this->selectedSales?->name ?? '-' }}</h2>
                    <div class="flex items-center gap-2">
                        <select wire:model.live="detailStatus" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 text-sm rounded-lg px-3 py-1.5">
                            <option value="all">Semua Status</option>
                            <option value="unpaid">Belum Dibayar</option>
                            <option value="paid">Sudah Dibayar</option>
                        </select>
                        <button type="button" wire:click="closeDetail" class="px-3 py-1.5 rounded-lg text-sm bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-700 dark:hover:bg-slate-600 dark:text-slate-200">Tutup</button>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 dark:bg-slate-900/40 text-slate-500 dark:text-slate-400 text-xs uppercase">
                            <tr>
                                <th class="px-3 py-2.5 text-left">Tanggal</th>
                                <th class="px-3 py-2.5 text-left">Keterangan</th>
                                <th class="px-3 py-2.5 text-right">Dasar</th>
                                <th class="px-3 py-2.5 text-right">%</th>
                                <th class="px-3 py-2.5 text-right">Komisi</th>
                                <th class="px-3 py-2.5 text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                            @forelse ($this->selectedEntries as $entry)
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30">
                                    <td class="px-3 py-2.5 whitespace-nowrap text-slate-600 dark:text-slate-300">{{ $entry->entry_date?->format('d/m/Y') }}</td>
                                    <td class="px-3 py-2.5 text-slate-700 dark:text-slate-200">{{ $entry->description }}</td>
                                    <td class="px-3 py-2.5 text-right text-slate-600 dark:text-slate-300">Rp {{ number_format((float) $entry->base_amount, 0, ',', '.') }}</td>
                                    <td class="px-3 py-2.5 text-right text-slate-600 dark:text-slate-300">{{ rtrim(rtrim(number_format((float) $entry->percent, 2, ',', '.'), '0'), ',') }}%</td>
                                    <td class="px-3 py-2.5 text-right font-semibold text-slate-800 dark:text-slate-100">Rp {{ number_format((float) $entry->amount, 0, ',', '.') }}</td>
                                    <td class="px-3 py-2.5 text-center">
                                        @if ($entry->status === 'paid')
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400">DIBAYAR</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400">BELUM</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-3 py-8 text-center text-slate-400">Tidak ada entri untuk filter ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        {{-- PAYOUT HISTORY --}}
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm">
            <div class="p-3 sm:p-4 border-b border-slate-200 dark:border-slate-700">
                <h2 class="text-sm font-bold text-slate-800 dark:text-slate-100">Riwayat Pencairan</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 dark:bg-slate-900/40 text-slate-500 dark:text-slate-400 text-xs uppercase">
                        <tr>
                            <th class="px-3 py-2.5 text-left">Kode</th>
                            <th class="px-3 py-2.5 text-left">Sales</th>
                            <th class="px-3 py-2.5 text-left">Tanggal</th>
                            <th class="px-3 py-2.5 text-center">Trx</th>
                            <th class="px-3 py-2.5 text-right">Jumlah</th>
                            <th class="px-3 py-2.5 text-left">Metode</th>
                            <th class="px-3 py-2.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                        @forelse ($this->payouts as $payout)
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30">
                                <td class="px-3 py-2.5 font-medium text-slate-800 dark:text-slate-100">{{ $payout->code }}</td>
                                <td class="px-3 py-2.5 text-slate-600 dark:text-slate-300">{{ $payout->sales?->name ?? '-' }}</td>
                                <td class="px-3 py-2.5 whitespace-nowrap text-slate-600 dark:text-slate-300">{{ $payout->payout_date?->format('d/m/Y') }}</td>
                                <td class="px-3 py-2.5 text-center text-slate-600 dark:text-slate-300">{{ number_format((int) $payout->entry_count, 0, ',', '.') }}</td>
                                <td class="px-3 py-2.5 text-right font-semibold text-slate-800 dark:text-slate-100">Rp {{ number_format((float) $payout->total_amount, 0, ',', '.') }}</td>
                                <td class="px-3 py-2.5 text-slate-600 dark:text-slate-300">{{ strtoupper($payout->method) }}</td>
                                <td class="px-3 py-2.5 text-right">
                                    <button type="button" wire:click="voidPayout({{ $payout->id }})"
                                        wire:confirm="Batalkan pencairan {{ $payout->code }}? Entri komisi akan kembali menjadi belum dibayar."
                                        class="px-2.5 py-1 rounded-md text-xs font-medium bg-rose-50 hover:bg-rose-100 text-rose-600 dark:bg-rose-900/30 dark:hover:bg-rose-900/50 dark:text-rose-300">Batalkan</button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-3 py-8 text-center text-slate-400">Belum ada pencairan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- PAYOUT MODAL --}}
    @if ($showPayoutModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4" wire:key="payout-modal">
            <div class="w-full max-w-md bg-white dark:bg-slate-800 rounded-xl shadow-xl border border-slate-200 dark:border-slate-700">
                <div class="p-4 border-b border-slate-200 dark:border-slate-700">
                    <h3 class="text-base font-bold text-slate-800 dark:text-slate-100">Cairkan Komisi Sales</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Seluruh komisi berstatus belum dibayar milik sales ini akan dicairkan.</p>
                </div>
                <div class="p-4 space-y-3">
                    @if ($errors->has('payout'))
                        <div class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700 dark:border-rose-800/60 dark:bg-rose-950/40 dark:text-rose-300">{{ $errors->first('payout') }}</div>
                    @endif

                    <div class="rounded-lg bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/60 px-3 py-2">
                        <p class="text-[11px] font-bold text-amber-600 dark:text-amber-500 uppercase">Jumlah Pencairan</p>
                        <p class="text-xl font-black text-slate-800 dark:text-slate-100">Rp {{ number_format($payoutAmount, 0, ',', '.') }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wide mb-1">Tanggal Cair</label>
                        <input type="date" wire:model="payoutDate" class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-900 dark:text-slate-100">
                        @error('payoutDate') <p class="text-rose-500 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wide mb-1">Metode</label>
                        <select wire:model="payoutMethod" class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-900 dark:text-slate-100">
                            <option value="cash">Tunai</option>
                            <option value="transfer">Transfer Bank</option>
                            <option value="ewallet">E-Wallet</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wide mb-1">Catatan (opsional)</label>
                        <input type="text" wire:model="payoutNotes" placeholder="Misal: dicairkan tunai di kantor" class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-900 dark:text-slate-100">
                    </div>
                </div>
                <div class="p-4 border-t border-slate-200 dark:border-slate-700 flex items-center justify-end gap-2">
                    <button type="button" wire:click="closePayout" class="px-4 py-2 rounded-lg text-sm bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-700 dark:hover:bg-slate-600 dark:text-slate-200">Batal</button>
                    <button type="button" wire:click="confirmPayout" wire:loading.attr="disabled" class="px-4 py-2 rounded-lg text-sm font-medium bg-emerald-500 hover:bg-emerald-600 disabled:opacity-60 text-white">Konfirmasi Pencairan</button>
                </div>
            </div>
        </div>
    @endif
</div>
