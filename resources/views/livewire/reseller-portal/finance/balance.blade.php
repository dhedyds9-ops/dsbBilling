<div class="min-w-0 max-w-full overflow-x-hidden">
    <div class="mb-4 sm:mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 sm:gap-4">
        <div>
            <h1 class="text-lg sm:text-2xl font-bold text-slate-900 dark:text-slate-100 tracking-tight">Saldo Deposit</h1>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-0.5">Kelola dan pantau modal saldo internet Anda.</p>
        </div>
        <div class="flex items-center gap-2 w-full sm:w-auto">
            <a href="{{ route('reseller-portal.finance.topup') }}" class="w-full sm:w-auto justify-center inline-flex items-center gap-1.5 px-3 py-1.5 sm:px-4 sm:py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs sm:text-sm font-medium rounded-lg shadow-sm transition-colors">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size: 16px">add_circle</span>
                Isi Saldo (Top Up)
            </a>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 sm:gap-4 mb-5">
        {{-- Saldo Saat Ini --}}
        <div class="relative overflow-hidden min-w-0 rounded-xl border border-indigo-200 dark:border-indigo-800/60 shadow-sm bg-gradient-to-br from-indigo-50 to-white dark:from-indigo-950/50 dark:to-slate-800 group hover:shadow-md transition-all">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-indigo-500 to-blue-400 rounded-t-xl"></div>
            <div class="absolute top-2.5 right-2.5 opacity-10 text-indigo-400 pointer-events-none">
                <span class="material-symbols-outlined notranslate text-[32px] sm:text-[48px]" translate="no">account_balance_wallet</span>
            </div>
            <div class="p-3 sm:p-4">
                <h3 class="text-[10px] sm:text-xs font-bold text-indigo-500 uppercase tracking-wider mb-1 truncate">Saldo Aktif Saat Ini</h3>
                <div class="text-lg sm:text-2xl font-black text-indigo-700 dark:text-indigo-300 mb-1.5 truncate">Rp {{ number_format($user->balance, 0, ',', '.') }}</div>
                <div class="flex items-center text-[10px] sm:text-xs">
                    @if($user->is_balance_active)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-400">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 mr-1.5"></span>
                            Siap Digunakan
                        </span>
                    @else
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-400">
                            <span class="w-1.5 h-1.5 rounded-full bg-red-500 mr-1.5"></span>
                            Dibekukan / Tidak Aktif
                        </span>
                    @endif
                </div>
            </div>
        </div>

        {{-- Top Up Bulan Ini --}}
        <div class="relative overflow-hidden min-w-0 rounded-xl border border-emerald-200 dark:border-emerald-800/60 shadow-sm bg-gradient-to-br from-emerald-50 to-white dark:from-emerald-950/50 dark:to-slate-800 group hover:shadow-md transition-all">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-emerald-500 to-teal-400 rounded-t-xl"></div>
            <div class="absolute top-2.5 right-2.5 opacity-10 text-emerald-400 pointer-events-none">
                <span class="material-symbols-outlined notranslate text-[32px] sm:text-[48px]" translate="no">payments</span>
            </div>
            <div class="p-3 sm:p-4">
                <h3 class="text-[10px] sm:text-xs font-bold text-emerald-500 uppercase tracking-wider mb-1 truncate">Pengisian Bulan Ini</h3>
                <div class="text-lg sm:text-2xl font-black text-emerald-700 dark:text-emerald-300 mb-1.5 truncate">Rp {{ number_format($totalTopup, 0, ',', '.') }}</div>
                <div class="text-[10px] sm:text-xs text-slate-500 dark:text-slate-400 truncate">
                    Akumulasi top up yang telah disetujui
                </div>
            </div>
        </div>

        {{-- Menunggu Persetujuan --}}
        <div class="relative overflow-hidden min-w-0 rounded-xl border border-amber-200 dark:border-amber-800/60 shadow-sm bg-gradient-to-br from-amber-50 to-white dark:from-amber-950/50 dark:to-slate-800 group hover:shadow-md transition-all">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-amber-500 to-orange-400 rounded-t-xl"></div>
            <div class="absolute top-2.5 right-2.5 opacity-10 text-amber-400 pointer-events-none">
                <span class="material-symbols-outlined notranslate text-[32px] sm:text-[48px]" translate="no">hourglass_top</span>
            </div>
            <div class="p-3 sm:p-4">
                <h3 class="text-[10px] sm:text-xs font-bold text-amber-500 uppercase tracking-wider mb-1 truncate">Menunggu Persetujuan</h3>
                <div class="text-lg sm:text-2xl font-black text-amber-700 dark:text-amber-300 mb-1.5 truncate">Rp {{ number_format($totalPending, 0, ',', '.') }}</div>
                <div class="text-[10px] sm:text-xs text-slate-500 dark:text-slate-400 truncate">
                    Sedang diperiksa oleh Admin
                </div>
            </div>
        </div>
    </div>

    <!-- Info Section -->
    <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm p-4">
        <h3 class="text-lg font-bold text-slate-900 dark:text-slate-100 mb-4 flex items-center">
            <span class="material-symbols-outlined notranslate mr-2 text-indigo-500" translate="no">info</span>
            Informasi Penggunaan Saldo
        </h3>
        
        <div class="space-y-4 text-sm text-slate-600 dark:text-slate-300">
            <p>Saldo Deposit Anda adalah modal utama untuk menjalankan bisnis di jaringan kami. Saldo ini akan terpotong secara otomatis ketika Anda melakukan tindakan berikut:</p>
            <ul class="list-disc pl-5 space-y-2">
                <li><strong class="text-slate-800 dark:text-slate-200">Mendaftarkan Pelanggan Baru:</strong> Saldo terpotong sesuai harga dasar (modal) profil paket PPPoE/Hotspot yang dipilih.</li>
                <li><strong class="text-slate-800 dark:text-slate-200">Mencetak Voucher:</strong> Saldo terpotong sejumlah kuantitas voucher dikali harga dasar profil voucher.</li>
                <li><strong class="text-slate-800 dark:text-slate-200">Perpanjangan Otomatis (Auto-Renewal):</strong> Saldo akan ditarik ketika sistem memperpanjang layanan pelanggan aktif Anda di bulan berikutnya.</li>
            </ul>
            <div class="mt-4 p-4 bg-slate-50 dark:bg-slate-900/50 rounded-lg border border-slate-200 dark:border-slate-700">
                <p class="font-medium">?? Tips:</p>
                <p class="mt-1">Pastikan saldo Anda selalu cukup sebelum awal bulan untuk menghindari isolir otomatis massal pada pelanggan Anda karena gagal perpanjang layanan.</p>
            </div>
        </div>
    </div>
</div>
