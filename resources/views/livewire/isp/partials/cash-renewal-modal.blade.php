{{-- Modal Perpanjang & Pembayaran Cash (SSOT Admin & Portal Reseller) --}}
@if($showCashRenewModal)
    <div class="fixed inset-0 z-50 flex items-start sm:items-center justify-center overflow-y-auto p-2 sm:p-4 bg-slate-900/60 backdrop-blur-sm animate-fade-in"
         wire:keydown.escape="closeCashRenewModal">
        <div class="my-auto bg-white dark:bg-slate-800 rounded-2xl shadow-2xl border border-slate-200 dark:border-slate-700 w-full max-w-md max-h-[calc(100dvh-1rem)] sm:max-h-[90vh] flex flex-col overflow-hidden">
            {{-- Header --}}
            <div class="flex items-start justify-between gap-3 px-4 sm:px-6 py-4 border-b border-slate-100 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-900/50 shrink-0">
                <div class="min-w-0">
                    <h3 class="text-sm sm:text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                        <span class="w-8 h-8 rounded-lg bg-emerald-100 dark:bg-emerald-900/40 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">payments</span>
                        </span>
                        <span class="truncate">Perpanjang &amp; Bayar Cash</span>
                    </h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 truncate">
                        <strong class="text-slate-700 dark:text-slate-200">{{ $cashRenewTitle }}</strong>
                        @if($cashRenewSubtitle !== '')
                            &bull; {{ $cashRenewSubtitle }}
                        @endif
                    </p>
                </div>
                <button type="button" wire:click="closeCashRenewModal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-1 cursor-pointer">
                    <span class="material-symbols-outlined notranslate" translate="no">close</span>
                </button>
            </div>

            {{-- Body --}}
            <div class="p-4 sm:p-6 space-y-4 overflow-y-auto min-h-0">
                @if($cashRenewIsSuspended)
                    <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/60 text-xs text-amber-800 dark:text-amber-300">
                        Layanan saat ini berstatus <strong>Suspend / Terisolir</strong>. Setelah pembayaran penuh dicatat, isolir akan otomatis dibuka di sistem &amp; Router/RADIUS.
                    </div>
                @endif

                @if($cashRenewMode === 'pay_existing' && count($cashRenewOpenInvoices) > 0)
                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs space-y-2">
                        <div class="font-semibold text-slate-700 dark:text-slate-200">
                            Tagihan Terbuka yang Akan Dilunasi ({{ count($cashRenewOpenInvoices) }}):
                        </div>
                        <div class="max-h-28 overflow-y-auto divide-y divide-slate-200 dark:divide-slate-700">
                            @foreach($cashRenewOpenInvoices as $inv)
                                <div class="py-1.5 flex items-center justify-between gap-2">
                                    <div>
                                        <span class="font-mono font-semibold text-slate-800 dark:text-slate-100">{{ $inv['invoice_number'] }}</span>
                                        <span class="text-[11px] text-slate-500 dark:text-slate-400 block">Jatuh tempo: {{ $inv['due_date'] }} ({{ strtoupper($inv['status']) }})</span>
                                    </div>
                                    <span class="font-bold text-rose-600 dark:text-rose-400 whitespace-nowrap">
                                        Rp {{ number_format($inv['remaining'], 0, ',', '.') }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @else
                    <div class="p-3 rounded-xl bg-indigo-50 dark:bg-indigo-950/30 border border-indigo-200 dark:border-indigo-800/60 text-xs text-indigo-800 dark:text-indigo-300">
                        Belum ada tagihan terbuka untuk layanan ini. Sistem akan langsung menerbitkan invoice perpanjangan periode baru dan mencatatnya sebagai <strong>LUNAS</strong>.
                    </div>
                @endif

                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                        Nominal Bayar (Rp)
                    </label>
                    <input type="number" step="any" min="0" wire:model="cashRenewAmount"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-sm font-semibold text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
                    @error('cashRenewAmount') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                            Metode Bayar
                        </label>
                        <select wire:model="cashRenewMethod"
                                class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-sm text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-emerald-500">
                            <option value="cash">Tunai / Cash</option>
                            <option value="bank_transfer">Transfer Bank</option>
                            <option value="qris">QRIS</option>
                        </select>
                        @error('cashRenewMethod') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                            Jatuh Tempo Berikutnya
                        </label>
                        <input type="date" wire:model="cashRenewNextDueDate"
                               class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-sm text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-emerald-500">
                        @error('cashRenewNextDueDate') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                        Catatan (Opsional)
                    </label>
                    <input type="text" wire:model="cashRenewNotes" placeholder="Contoh: Bayar tunai di loket / teknisi"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-sm text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-emerald-500">
                    @error('cashRenewNotes') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
            </div>

            {{-- Footer --}}
            <div class="px-4 sm:px-6 py-3.5 bg-slate-50 dark:bg-slate-900/50 border-t border-slate-100 dark:border-slate-700 flex items-center justify-end gap-2 shrink-0">
                <button type="button" wire:click="closeCashRenewModal"
                        class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs sm:text-sm font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 cursor-pointer">
                    Batal
                </button>
                <button type="button" wire:click="submitCashRenew" wire:loading.attr="disabled" wire:target="submitCashRenew"
                        class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs sm:text-sm font-semibold shadow-sm inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-50">
                    <span wire:loading.remove wire:target="submitCashRenew">💵 Konfirmasi Bayar &amp; Perpanjang</span>
                    <span wire:loading wire:target="submitCashRenew">Memproses...</span>
                </button>
            </div>
        </div>
    </div>
@endif
