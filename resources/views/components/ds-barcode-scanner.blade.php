{{--
/**
 * DsBarcodeScanner Component — dsBilling SSOT Barcode / Serial Number Scanner
 *
 * Satu-satunya implementasi pemindaian barcode/QR/SN untuk Portal Teknisi (PWA).
 *
 * Usage:
 *   <x-ds-barcode-scanner wire:model="onu_sn" label="Serial Number" />
 *   <x-ds-barcode-scanner wire:model="serialNumber" action="scanBarcode" />
 *
 * - Menggunakan Html5Qrcode (bukan Html5QrcodeScanner) agar kamera langsung aktif tanpa UI bawaan.
 * - Mendukung fallback "Ambil Foto Barcode" (scanFile) bila izin live kamera ditolak.
 * - Nilai hasil scan diset ke properti Livewire via $wire.set(), lalu opsional trigger Livewire action.
 * - Guard idempoten: komponen boleh dipakai berulang di satu halaman.
 */
--}}

@props([
    'model' => null,                 // Nama properti Livewire (alternatif: wire:model)
    'action' => null,                // Method Livewire opsional yang dipanggil setelah nilai diset
    'label' => null,
    'placeholder' => 'Ketik / scan Serial Number...',
    'hint' => null,
    'error' => null,
    'uppercase' => true,
    'inputClass' => null,
])

@php
    // Pertahankan direktif wire:model asli (termasuk modifier .live/.debounce) agar
    // perilaku pengikatan properti Livewire tidak berubah.
    $wireAttributes = [];
    foreach ($attributes->getAttributes() as $key => $value) {
        if (str_starts_with($key, 'wire:model')) {
            $wireAttributes[$key] = $value;
        }
    }
    $modelDirective = $wireAttributes ? array_key_first($wireAttributes) : 'wire:model';
    $wireModel = $model ?: ($attributes->wire('model')->value() ?: ($wireAttributes ? reset($wireAttributes) : null));
    $readerId = 'ds-scan-' . substr(md5((string) $wireModel . '|' . ($label ?? '')), 0, 10) . '-reader';
@endphp

<div
    class="w-full space-y-1.5"
    x-data="dsBarcodeScanner({
        elementId: '{{ $readerId }}',
        wireModel: '{{ $wireModel }}',
        action: '{{ $action ?? '' }}'
    })"
>
    @if ($label)
        <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">{{ $label }}</label>
    @endif

    {{-- Trigger: input manual + tombol kamera --}}
    <div class="relative flex gap-2" x-show="!open">
        <div class="relative flex-1 min-w-0">
            <span class="material-symbols-outlined notranslate absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" style="font-size:20px" translate="no">barcode</span>
            <input
                type="text"
                {{ $modelDirective }}="{{ $wireModel }}"
                placeholder="{{ $placeholder }}"
                autocomplete="off"
                class="w-full pl-11 pr-3 py-3 border border-slate-200 dark:border-slate-700 rounded-xl text-sm bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition-colors {{ $uppercase ? 'uppercase' : '' }} font-mono font-bold tracking-wider {{ $inputClass }}"
            >
        </div>
        <button
            type="button"
            @click="openScanner()"
            title="Scan Barcode / Serial Number"
            class="shrink-0 px-4 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl flex flex-col items-center justify-center shadow-sm active:scale-95 transition-all"
        >
            <span class="material-symbols-outlined notranslate" style="font-size:22px" translate="no">photo_camera</span>
            <span class="text-[10px] font-bold mt-0.5">SCAN</span>
        </button>
    </div>

    {{-- Overlay kamera (SSOT) --}}
    <div
        x-show="open"
        style="display: none;"
        class="fixed inset-0 z-[80] flex items-center justify-center p-3 bg-slate-900/70 backdrop-blur-sm"
    >
        <div class="w-full max-w-sm bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-5 space-y-4 shadow-2xl">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-lg bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-base notranslate" translate="no">photo_camera</span>
                    </div>
                    <h3 class="text-sm font-black text-slate-900 dark:text-slate-100">Scan Barcode / Serial Number</h3>
                </div>
                <button type="button" @click="closeScanner()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-1">
                    <span class="material-symbols-outlined text-base notranslate" translate="no">close</span>
                </button>
            </div>

            <div class="rounded-2xl overflow-hidden border-2 border-indigo-500 relative bg-black aspect-video flex items-center justify-center">
                <div id="{{ $readerId }}" class="w-full"></div>
            </div>

            <template x-if="cameraError">
                <div class="p-3 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 rounded-xl text-xs text-amber-800 dark:text-amber-200 space-y-1">
                    <p class="font-bold flex items-center gap-1">
                        <span class="material-symbols-outlined text-sm notranslate" translate="no">warning</span>
                        <span>Akses Live Kamera Terkendala</span>
                    </p>
                    <p class="text-[11px]" x-text="cameraErrorMsg"></p>
                </div>
            </template>

            <p class="text-[11px] text-slate-500 dark:text-slate-400 text-center">
                Arahkan kamera ke barcode / QR Code atau Serial Number pada label perangkat.
            </p>

            <label class="w-full py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold flex items-center justify-center gap-2 cursor-pointer shadow-sm active:scale-95 transition-all">
                <span class="material-symbols-outlined text-sm notranslate" translate="no">photo_camera</span>
                <span>Ambil Foto Barcode</span>
                <input type="file" accept="image/*" capture="environment" class="hidden" @change="scanFromFile($event)">
            </label>

            <button
                type="button"
                @click="closeScanner()"
                class="w-full py-2.5 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 rounded-xl text-xs font-bold hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors"
            >
                Tutup Kamera
            </button>
        </div>
    </div>

    @if ($error)
        <p class="text-xs text-red-500 mt-1">{{ $error }}</p>
    @elseif ($hint)
        <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">{{ $hint }}</p>
    @endif
</div>

@once
<script>
(function () {
    if (window.dsBarcodeScanner) return;

    window.dsBarcodeScanner = function (config) {
        return {
            open: false,
            scanner: null,
            cameraError: false,
            cameraErrorMsg: '',
            elementId: config.elementId,
            wireModel: config.wireModel || '',
            action: config.action || '',

            openScanner() {
                this.cameraError = false;
                this.cameraErrorMsg = '';

                if (typeof Html5Qrcode === 'undefined') {
                    alert('Scanner kamera belum siap, silakan muat ulang halaman.');
                    return;
                }

                this.open = true;
                this.$nextTick(() => {
                    try {
                        if (!this.scanner) {
                            this.scanner = new Html5Qrcode(this.elementId);
                        }

                        this.scanner.start(
                            { facingMode: 'environment' },
                            { fps: 10, qrbox: { width: 250, height: 120 } },
                            (decodedText) => this.handleDecoded(decodedText),
                            () => {}
                        ).catch((err) => {
                            this.cameraError = true;
                            this.cameraErrorMsg = 'Izin live kamera ditolak atau tidak didukung di browser ini. Gunakan tombol "Ambil Foto Barcode".';
                            console.warn('[dsBarcodeScanner] start error:', err);
                        });
                    } catch (e) {
                        this.cameraError = true;
                        this.cameraErrorMsg = 'Kamera tidak dapat dimulai: ' + (e && e.message ? e.message : e);
                    }
                });
            },

            scanFromFile(event) {
                const file = event.target.files && event.target.files[0];
                event.target.value = '';
                if (!file) return;

                if (typeof Html5Qrcode === 'undefined') {
                    alert('Scanner kamera belum siap, silakan muat ulang halaman.');
                    return;
                }

                const run = () => {
                    if (!this.scanner) {
                        this.scanner = new Html5Qrcode(this.elementId);
                    }
                    this.scanner.scanFile(file, true)
                        .then((text) => this.handleDecoded(text))
                        .catch(() => alert('Barcode / SN tidak terdeteksi pada foto. Pastikan gambar jelas dan fokus.'));
                };

                // Kamera harus berhenti dulu sebelum scanFile dipanggil.
                if (this.scanner) {
                    try {
                        this.scanner.stop().catch(() => {}).finally(run);
                    } catch (e) {
                        run();
                    }
                } else {
                    run();
                }
            },

            handleDecoded(text) {
                const value = (text || '').trim();
                this.closeScanner();
                if (this.$wire) {
                    if (this.wireModel) this.$wire.set(this.wireModel, value);
                    if (this.action) this.$wire.call(this.action);
                }
            },

            closeScanner() {
                if (this.scanner) {
                    try {
                        this.scanner.stop().catch(() => {}).finally(() => { this.open = false; });
                    } catch (e) {
                        this.open = false;
                    }
                } else {
                    this.open = false;
                }
            }
        };
    };
})();
</script>
@endonce
