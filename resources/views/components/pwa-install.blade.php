{{--
    dsBilling Enterprise — PWA UI
    - Tombol "Install App" (tampil hanya bila browser mendukung instalasi / iOS)
    - Notifikasi pembaruan versi (tidak memaksa reload saat form/transaksi aktif)
    Dipakai oleh layout base (portal) & enterprise (admin).
--}}
<style>[x-cloak] { display: none !important; }</style>

{{-- Tombol Install App (kanan bawah) --}}
<div
    x-data="dsbPwaInstall()"
    x-cloak
    class="fixed bottom-4 right-4 z-[60] flex flex-col items-end gap-2 print:hidden sm:bottom-6 sm:right-6"
>
    {{-- Panduan instalasi manual Android (tampil bila instalasi otomatis gagal) --}}
    <div
        x-show="showManualPanel"
        x-transition.opacity
        class="w-72 rounded-2xl border border-slate-200 bg-white p-4 text-left shadow-xl dark:border-slate-700 dark:bg-slate-800"
    >
        <p class="mb-2 text-sm font-semibold text-slate-900 dark:text-slate-100">Instalasi belum berhasil</p>
        <ol class="space-y-1 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
            <li>1. Pastikan halaman ini dibuka langsung di <span class="font-semibold">Chrome</span>, bukan dari browser dalam aplikasi (WhatsApp/Instagram).</li>
            <li>2. Ketuk menu <span class="font-semibold">&#8942;</span> kanan atas &rarr; pilih <span class="font-semibold">Instal aplikasi</span> atau <span class="font-semibold">Tambahkan ke Layar utama</span>.</li>
            <li>3. Bila opsi itu tidak ada, perangkat mungkin tidak mengaktifkan layanan Google yang dibutuhkan Chrome untuk instalasi penuh.</li>
        </ol>
        <button
            type="button"
            x-on:click="closeManual()"
            class="mt-3 text-xs font-semibold text-[#0F4C81] hover:underline dark:text-[#67b6e0]"
        >Tutup</button>
    </div>

    {{-- Panduan instalasi manual iOS --}}
    <div
        x-show="showIosPanel"
        x-transition.opacity
        class="w-64 rounded-2xl border border-slate-200 bg-white p-4 text-left shadow-xl dark:border-slate-700 dark:bg-slate-800"
    >
        <p class="mb-2 text-sm font-semibold text-slate-900 dark:text-slate-100">Install di iPhone / iPad</p>
        <ol class="space-y-1 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
            <li>1. Buka halaman ini di <span class="font-semibold">Safari</span>.</li>
            <li>2. Ketuk tombol <span class="font-semibold">Bagikan</span> (ikon persegi dengan panah ke atas).</li>
            <li>3. Pilih <span class="font-semibold">Tambahkan ke Layar Utama</span>.</li>
            <li>4. Ketuk <span class="font-semibold">Tambah</span>.</li>
        </ol>
        <button
            type="button"
            x-on:click="showIosPanel = false"
            class="mt-3 text-xs font-semibold text-[#0F4C81] hover:underline dark:text-[#67b6e0]"
        >Tutup</button>
    </div>

    <button
        type="button"
        x-show="visible && !installed"
        x-transition
        x-on:click="onClick()"
        x-bind:disabled="working"
        class="inline-flex items-center gap-2 rounded-full bg-[#0F4C81] px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-[#0F4C81]/30 ring-1 ring-white/10 transition-colors hover:bg-[#0875BA] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284C7] focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-70"
        title="Install dsBilling Enterprise"
    >
        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
            <path d="M7 10l5 5 5-5"></path>
            <path d="M12 15V3"></path>
        </svg>
        <span x-text="iosManual ? 'Install di iOS' : 'Install App'">Install App</span>
    </button>
</div>

{{-- Notifikasi versi baru (atas, agar tidak menutupi tombol install) --}}
<div
    x-data="dsbPwaUpdate()"
    x-cloak
    class="fixed left-1/2 top-4 z-[70] w-[calc(100%-2rem)] max-w-md -translate-x-1/2 print:hidden sm:top-6"
>
    <div
        x-show="visible"
        x-transition
        class="flex items-start gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-2xl dark:border-slate-700 dark:bg-slate-800"
    >
        <span class="mt-0.5 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-[#0F4C81]/10 text-[#0F4C81] dark:bg-[#0F4C81]/25 dark:text-[#8cc6e8]">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M23 4v6h-6"></path>
                <path d="M1 20v-6h6"></path>
                <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10"></path>
                <path d="M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
            </svg>
        </span>

        <div class="min-w-0 flex-1">
            <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">Versi baru tersedia</p>
            <p class="mt-0.5 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                Muat ulang untuk mendapatkan pembaruan terbaru dsBilling.
            </p>
            <div class="mt-3 flex items-center gap-2">
                <button
                    type="button"
                    x-on:click="apply()"
                    x-bind:disabled="applying"
                    class="inline-flex items-center rounded-lg bg-[#0F4C81] px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-[#0875BA] disabled:opacity-70"
                >
                    <span x-show="!applying">Perbarui Sekarang</span>
                    <span x-show="applying" x-cloak>Memuat…</span>
                </button>
                <button
                    type="button"
                    x-on:click="dismiss()"
                    class="inline-flex items-center rounded-lg px-3 py-1.5 text-xs font-semibold text-slate-600 transition-colors hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700/60"
                >Nanti</button>
            </div>
        </div>
    </div>
</div>
