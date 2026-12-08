@section('header_title', 'Detail Tagihan')

<div class="min-h-[calc(100vh-4rem)] flex flex-col pb-24 overflow-x-hidden print-reset-height print-reset-padding print-reset-layout bg-slate-100 dark:bg-slate-950/50">
    
    <!-- Action Buttons (Print Only) -->
    <div class="bg-white dark:bg-slate-900 border-b border-slate-100 dark:border-slate-800 p-4 sticky top-0 z-10 print-hide shadow-sm flex gap-2">
        <button type="button" onclick="window.print()" class="flex-1 flex items-center justify-center gap-1.5 px-3 py-3 border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-sm font-bold rounded-xl hover:bg-slate-50 dark:hover:bg-slate-700 transition-all active:scale-95">
            <span class="material-symbols-outlined text-[18px]">print</span>
            Cetak (A4)
        </button>
        <a href="{{ route('customer-portal.billing.invoice-print-80mm', $invoice->id) }}" target="_blank" class="flex-1 flex items-center justify-center gap-1.5 px-3 py-3 border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-sm font-bold rounded-xl hover:bg-slate-50 dark:hover:bg-slate-700 transition-all active:scale-95">
            <span class="material-symbols-outlined text-[18px]">receipt_long</span>
            Struk (80mm)
        </a>
    </div>

    <div class="flex-1 p-4 print-reset-padding print-reset-layout space-y-6">
        
        <!-- INLINE PAYMENT METHODS SECTION -->
        @if($invoice->status !== 'paid')
        <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-800 overflow-hidden print-hide">
            <div class="bg-teal-600 p-4 flex items-center gap-3">
                <span class="material-symbols-outlined text-white text-2xl">payments</span>
                <h3 class="text-lg font-bold text-white">Pembayaran</h3>
            </div>
            <div class="p-4 sm:p-4 space-y-4">
                <p class="text-sm text-slate-500 dark:text-slate-400">Pilih metode pembayaran di bawah ini untuk melunasi tagihan sebesar <strong class="text-slate-800 dark:text-white">Rp {{ number_format(max(0, $invoice->total_amount - $invoice->paid_amount), 0, ',', '.') }}</strong></p>

                @forelse($activeGateways ?? [] as $key => $gateway)
                @empty
                    <div class="p-4 bg-red-50 dark:bg-red-900/30 text-red-600 dark:text-red-400 text-sm rounded-xl border border-red-100 dark:border-red-800 text-center">
                        Tidak ada metode pembayaran yang dikonfigurasi.
                    </div>
                @endforelse

                @if(!empty($activeGateways))
                    <div class="space-y-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1.5">Pilih Payment Gateway</label>
                            <div class="relative">
                                <select wire:model.live="selectedGateway"
                                        class="w-full px-4 py-3 rounded-xl border-2 border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-200 text-sm focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20 outline-none transition-all">
                                    @foreach($gatewayOptions as $k => $label)
                                        <option value="{{ $k }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        @if(count($this->groupedPaymentMethodOptions()) > 0)
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1.5 mt-3">Pilih Saluran Pembayaran (Channel)</label>
                            <div class="relative">
                                <select wire:model.live="selectedPaymentMethod"
                                        class="w-full px-4 py-3 rounded-xl border-2 border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-200 text-sm focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20 outline-none transition-all">
                                    @foreach($this->groupedPaymentMethodOptions() as $category => $methods)
                                        <optgroup label="{{ $category }}">
                                            @foreach($methods as $m)
                                                <option value="{{ $m['code'] }}">{{ $m['label'] }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        @endif

                        @if($selectedGateway === 'manual_transfer')
                            <div class="border-2 border-slate-200 dark:border-slate-700 rounded-xl overflow-hidden">
                                <div class="bg-slate-50 dark:bg-slate-800 p-3 border-b border-slate-200 dark:border-slate-700 flex items-center gap-2">
                                    <span class="material-symbols-outlined text-teal-600">account_balance</span>
                                    <h4 class="font-bold text-slate-800 dark:text-white text-sm">Transfer Bank Manual</h4>
                                </div>
                                <div class="p-3 space-y-3">
                                    @foreach($activeGateways['manual_transfer']['bank_accounts'] ?? [] as $bank)
                                        @if(!empty($bank['active']))
                                        <div class="bg-white dark:bg-slate-900 border border-slate-100 dark:border-slate-700 rounded-lg p-3 flex justify-between items-center shadow-sm">
                                            <div class="flex-1">
                                                <p class="font-bold text-teal-600 text-sm">{{ $bank['bank'] ?? 'Bank' }}</p>
                                                <p class="text-base font-mono font-bold text-slate-800 dark:text-white my-0.5 select-all">{{ $bank['account_number'] ?? '-' }}</p>
                                                <p class="text-xs text-slate-500 dark:text-slate-400">a.n {{ $bank['account_name'] ?? '-' }}</p>
                                            </div>
                                            <button type="button"
                                                    onclick="navigator.clipboard && navigator.clipboard.writeText('{{ $bank['account_number'] ?? '' }}')"
                                                    class="ml-2 inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-teal-100 dark:bg-slate-800 dark:hover:bg-teal-900/30 text-slate-600 hover:text-teal-700 dark:text-slate-300 dark:hover:text-teal-300 text-xs font-semibold transition-colors">
                                                <span class="material-symbols-outlined text-[16px]">content_copy</span>
                                                Salin
                                            </button>
                                        </div>
                                        @endif
                                    @endforeach
                                    <div class="flex gap-2 p-2 bg-orange-50 dark:bg-orange-900/20 text-orange-700 dark:text-orange-400 rounded-lg text-xs items-start">
                                        <span class="material-symbols-outlined text-[16px] shrink-0">info</span>
                                        <p>Setelah melakukan transfer, harap kirimkan bukti pembayaran ke WhatsApp Admin/CS.</p>
                                    </div>
                                </div>
                            </div>
                        @elseif($selectedGateway === 'manual_ewallet')
                            <div class="border-2 border-slate-200 dark:border-slate-700 rounded-xl overflow-hidden">
                                <div class="bg-slate-50 dark:bg-slate-800 p-3 border-b border-slate-200 dark:border-slate-700 flex items-center gap-2">
                                    <span class="material-symbols-outlined text-amber-600">wallet</span>
                                    <h4 class="font-bold text-slate-800 dark:text-white text-sm">Transfer e-Wallet Manual (GoPay / OVO / DANA / ShopeePay)</h4>
                                </div>
                                <div class="p-3 space-y-3">
                                    @foreach($activeGateways['manual_ewallet']['providers'] ?? [] as $ew)
                                        @if(!empty($ew['active']))
                                        <div class="bg-white dark:bg-slate-900 border border-slate-100 dark:border-slate-700 rounded-lg p-3 flex justify-between items-center shadow-sm">
                                            <div class="flex-1">
                                                <p class="font-bold text-amber-600 text-sm">{{ $ew['name'] ?? 'e-Wallet' }}</p>
                                                <p class="text-base font-mono font-bold text-slate-800 dark:text-white my-0.5 select-all">{{ $ew['number'] ?? '-' }}</p>
                                                <p class="text-xs text-slate-500 dark:text-slate-400">a.n {{ $ew['holder'] ?? '-' }}</p>
                                            </div>
                                            <button type="button"
                                                    onclick="navigator.clipboard && navigator.clipboard.writeText('{{ $ew['number'] ?? '' }}')"
                                                    class="ml-2 inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-amber-100 dark:bg-slate-800 dark:hover:bg-amber-900/30 text-slate-600 hover:text-amber-700 dark:text-slate-300 dark:hover:text-amber-300 text-xs font-semibold transition-colors">
                                                <span class="material-symbols-outlined text-[16px]">content_copy</span>
                                                Salin
                                            </button>
                                        </div>
                                        @endif
                                    @endforeach
                                    <div class="flex gap-2 p-2 bg-orange-50 dark:bg-orange-900/20 text-orange-700 dark:text-orange-400 rounded-lg text-xs items-start">
                                        <span class="material-symbols-outlined text-[16px] shrink-0">info</span>
                                        <p>Setelah melakukan transfer ke nomor e-wallet di atas, harap kirimkan bukti pembayaran ke WhatsApp Admin/CS.</p>
                                    </div>
                                </div>
                            </div>
                        @endif

                        @if(request()->query('paid') == '1')
                            <div class="flex gap-3 p-3 bg-emerald-50 dark:bg-emerald-900/30 border border-emerald-200 dark:border-emerald-800 rounded-xl items-start">
                                <span class="material-symbols-outlined text-emerald-600 dark:text-emerald-400 text-[22px] shrink-0 mt-0.5">check_circle</span>
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-bold text-emerald-800 dark:text-emerald-300 mb-1">Pembayaran Diproses</p>
                                    <p class="text-xs text-emerald-700 dark:text-emerald-400 break-words whitespace-pre-line">Pembayaran Anda sedang dalam proses verifikasi sistem. Status akan otomatis berubah menjadi Lunas setelah terkonfirmasi.</p>
                                </div>
                            </div>
                        @endif

                        @if($paymentErrorMessage)
                            <div class="flex gap-3 p-3 bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800 rounded-xl items-start animate-pulse">
                                <span class="material-symbols-outlined text-red-600 dark:text-red-400 text-[22px] shrink-0 mt-0.5">error</span>
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-bold text-red-800 dark:text-red-300 mb-1">Gagal Memproses Pembayaran</p>
                                    <p class="text-xs text-red-700 dark:text-red-400 break-words whitespace-pre-line">{{ $paymentErrorMessage }}</p>
                                </div>
                            </div>
                        @endif

                        @if($pendingPaymentInfo)
                            <div class="border-2 border-teal-500/60 bg-teal-50/70 dark:bg-teal-950/30 rounded-xl p-4 space-y-3">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <span class="material-symbols-outlined text-teal-600 dark:text-teal-400">qr_code_2</span>
                                        <h4 class="font-bold text-sm text-teal-900 dark:text-teal-200">Instruksi Pembayaran ({{ $pendingPaymentInfo['gateway'] }})</h4>
                                    </div>
                                    @if(!empty($pendingPaymentInfo['expiry_at']))
                                        <span class="text-[11px] font-medium text-teal-700 dark:text-teal-300">Batas: {{ $pendingPaymentInfo['expiry_at'] }}</span>
                                    @endif
                                </div>

                                @if(!empty($pendingPaymentInfo['va_number']))
                                    <div class="bg-white dark:bg-slate-900 border border-teal-200 dark:border-teal-800 rounded-lg p-3 flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">{{ $pendingPaymentInfo['bank_code'] ?: 'Virtual Account' }}</p>
                                            <p class="text-lg font-mono font-bold text-slate-900 dark:text-white select-all break-all">{{ $pendingPaymentInfo['va_number'] }}</p>
                                        </div>
                                        <button type="button"
                                                onclick="navigator.clipboard && navigator.clipboard.writeText('{{ $pendingPaymentInfo['va_number'] }}')"
                                                class="shrink-0 inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold">
                                            <span class="material-symbols-outlined text-[15px]">content_copy</span>
                                            Salin VA
                                        </button>
                                    </div>
                                @endif

                                @if(!empty($pendingPaymentInfo['retail_code']))
                                    <div class="bg-white dark:bg-slate-900 border border-teal-200 dark:border-teal-800 rounded-lg p-3 flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">Kode Pembayaran {{ $pendingPaymentInfo['retail_outlet'] ?: 'Retail' }}</p>
                                            <p class="text-lg font-mono font-bold text-slate-900 dark:text-white select-all break-all">{{ $pendingPaymentInfo['retail_code'] }}</p>
                                        </div>
                                        <button type="button"
                                                onclick="navigator.clipboard && navigator.clipboard.writeText('{{ $pendingPaymentInfo['retail_code'] }}')"
                                                class="shrink-0 inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold">
                                            <span class="material-symbols-outlined text-[15px]">content_copy</span>
                                            Salin Kode
                                        </button>
                                    </div>
                                @endif

                                @if(!empty($pendingPaymentInfo['qr_content']))
                                    <div class="bg-white dark:bg-slate-900 border border-teal-200 dark:border-teal-800 rounded-lg p-3 text-center space-y-2">
                                        <p class="text-xs font-semibold text-slate-600 dark:text-slate-300">Scan QRIS untuk membayar</p>
                                        @if(str_starts_with($pendingPaymentInfo['qr_content'], 'http'))
                                            <img src="{{ $pendingPaymentInfo['qr_content'] }}" alt="QRIS" class="mx-auto w-48 h-48 rounded-lg border border-slate-200 bg-white p-1 object-contain">
                                        @else
                                            <img src="https://api.qrserver.com/v1/create-qr-code/?size=220x220&data={{ urlencode($pendingPaymentInfo['qr_content']) }}" alt="QRIS" class="mx-auto w-48 h-48 rounded-lg border border-slate-200 bg-white p-1 object-contain">
                                        @endif
                                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Status tagihan otomatis menjadi <b>Lunas</b> setelah pembayaran terkonfirmasi.</p>
                                    </div>
                                @endif

                                @if(!empty($pendingPaymentInfo['ewallet_deeplink']))
                                    <a href="{{ $pendingPaymentInfo['ewallet_deeplink'] }}" target="_blank" rel="noopener"
                                       class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold">
                                        <span class="material-symbols-outlined text-[18px]">open_in_new</span>
                                        Buka Aplikasi e-Wallet
                                    </a>
                                @endif
                            </div>
                        @endif

                                                <button type="button"
                                wire:click="proceedPay"
                                wire:loading.attr="disabled"
                                wire:target="proceedPay"
                                class="w-full relative inline-flex items-center justify-center gap-2 px-4 py-3.5 rounded-xl bg-teal-600 hover:bg-teal-700 active:scale-[0.98] text-white text-sm font-bold shadow-lg shadow-teal-600/20 transition-all disabled:opacity-60 disabled:cursor-not-allowed">
                            <div wire:loading.remove wire:target="proceedPay" class="flex items-center gap-2">
                                <span class="material-symbols-outlined text-[20px]">
                                    {{ in_array($selectedGateway, ['manual_transfer','manual_ewallet'], true) ? 'check_circle' : 'arrow_forward' }}
                                </span>
                                <span>
                                    {{ in_array($selectedGateway, ['manual_transfer','manual_ewallet'], true) ? 'Saya Sudah Transfer' : 'Bayar Sekarang' }}
                                </span>
                            </div>

                            <div wire:loading.flex wire:target="proceedPay" class="hidden items-center gap-2">
                                <span class="material-symbols-outlined animate-spin">autorenew</span>
                                <span>Memproses...</span>
                            </div>
                        </button>
                    </div>
                @endif
            </div>
        </div>
        @endif

        <!-- Invoice Viewer Container -->
        <div class="w-full bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 sm:p-5 shadow-sm print-reset-padding print-hide-bg">
            <x-billing.invoice-document :invoice="$invoice" :company="$company" :is-portal="true" />
        </div>
        
    </div>
</div>







