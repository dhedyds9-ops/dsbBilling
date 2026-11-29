@props([
    'model',                     // wire:model path, e.g. 'newMaint.estimated_hours'
    'allowAuto' => false,        // for tickets ('Otomatis Sesuai Prioritas')
    'autoLabel' => 'Otomatis Sesuai Prioritas',
    'default' => null,           // default preset if model is empty (e.g. '2' or '4')
    'label' => 'Estimasi Waktu Pengerjaan (SLA)',
    'labelClass' => 'block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5',
    'selectClass' => 'w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500',
    'hint' => null,
])

<div x-data="{
    presets: ['1', '2', '3', '4', '5', '6', '8', '12', '24', '48', '72'],
    val: @entangle($model),
    isCustom: false,
    selectedOption: '',
    customHours: '',
    customUnit: 'hours',
    customNumber: '',
    
    init() {
        this.syncFromVal();
        this.$watch('val', () => {
            this.syncFromVal();
        });
    },

    syncFromVal() {
        if (this.val === null || this.val === undefined || this.val === '') {
            @if($allowAuto)
                this.selectedOption = '';
                this.isCustom = false;
                this.customNumber = '';
            @else
                let def = '{{ $default ?? "2" }}';
                this.selectedOption = def;
                this.isCustom = !this.presets.includes(def);
                this.customNumber = this.isCustom ? def : '';
                this.val = def;
            @endif
        } else {
            let numVal = parseFloat(this.val);
            if (isNaN(numVal) || numVal <= 0) {
                this.selectedOption = @if($allowAuto) '' @else '{{ $default ?? "2" }}' @endif;
                this.isCustom = false;
                return;
            }

            let strVal = String(numVal % 1 === 0 ? parseInt(numVal) : numVal);
            if (this.presets.includes(strVal)) {
                this.selectedOption = strVal;
                this.isCustom = false;
            } else {
                this.selectedOption = 'custom';
                this.isCustom = true;
                if (numVal >= 24 && numVal % 24 === 0) {
                    this.customUnit = 'days';
                    this.customNumber = numVal / 24;
                } else {
                    this.customUnit = 'hours';
                    this.customNumber = strVal;
                }
            }
        }
    },

    onSelectChange(e) {
        let opt = e.target.value;
        this.selectedOption = opt;
        if (opt === 'custom') {
            this.isCustom = true;
            if (!this.customNumber) {
                this.customNumber = '5';
                this.customUnit = 'hours';
            }
            this.recalculateCustom();
        } else if (opt === '') {
            this.isCustom = false;
            this.val = null;
        } else {
            this.isCustom = false;
            this.val = opt;
        }
    },

    setQuick(hours) {
        if (hours >= 24 && hours % 24 === 0) {
            this.customUnit = 'days';
            this.customNumber = hours / 24;
        } else {
            this.customUnit = 'hours';
            this.customNumber = hours;
        }
        this.recalculateCustom();
    },

    setUnit(unit) {
        this.customUnit = unit;
        this.recalculateCustom();
    },

    recalculateCustom() {
        let n = parseFloat(this.customNumber);
        if (isNaN(n) || n <= 0) {
            this.val = null;
            return;
        }
        let totalHours = this.customUnit === 'days' ? (n * 24) : n;
        totalHours = Math.round(totalHours * 100) / 100;
        this.val = totalHours;
    },

    get previewLabel() {
        let n = parseFloat(this.customNumber);
        if (isNaN(n) || n <= 0) return 'Silakan masukkan angka';
        if (this.customUnit === 'days') {
            let h = n * 24;
            return n + ' Hari (' + h + ' Jam / SLA ' + (h * 60) + ' Menit)';
        }
        let m = Math.round(n * 60);
        return n + ' Jam (SLA ' + m + ' Menit)';
    }
}" class="space-y-1.5">
    @if($label)
        <label class="{{ $labelClass }}">
            {{ $label }}
        </label>
    @endif

    <div class="relative">
        <select 
            x-model="selectedOption"
            @change="onSelectChange($event)"
            class="{{ $selectClass }}"
        >
            @if($allowAuto)
                <option value="">{{ $autoLabel }}</option>
            @elseif(!$default)
                <option value="">-- Pilih Estimasi Durasi --</option>
            @endif
            <option value="1">1 Jam (Sangat Singkat / Cepat)</option>
            <option value="2">2 Jam (Standar Pekerjaan Ringan)</option>
            <option value="3">3 Jam (Standar Penanganan Standar)</option>
            <option value="4">4 Jam (Setengah Hari Kerja / Splicing FO)</option>
            <option value="5">5 Jam (Pekerjaan Menengah)</option>
            <option value="6">6 Jam (Jalur Panjang / Relokasi)</option>
            <option value="8">8 Jam (1 Hari Penuh Teknisi / Shift)</option>
            <option value="12">12 Jam (Setengah Hari)</option>
            <option value="24">1 Hari (24 Jam)</option>
            <option value="48">2 Hari (48 Jam)</option>
            <option value="72">3 Hari (72 Jam)</option>
            <option value="custom">⚙️ Manual / Kustom (Ketik Jam Sendiri)...</option>
        </select>
    </div>

    {{-- Panel Input Kustom / Manual --}}
    <div x-show="isCustom" x-transition class="p-2.5 bg-indigo-50/70 dark:bg-slate-800/90 border border-indigo-100 dark:border-slate-700 rounded-xl space-y-2 mt-1.5">
        <div class="flex items-center justify-between gap-2">
            <span class="text-[11px] font-semibold text-indigo-900 dark:text-indigo-300 flex items-center gap-1">
                <svg class="w-3.5 h-3.5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Input Durasi Manual
            </span>
            <div class="inline-flex rounded-lg p-0.5 bg-slate-200/80 dark:bg-slate-700 text-[11px] font-semibold">
                <button type="button" 
                        @click="setUnit('hours')"
                        :class="customUnit === 'hours' ? 'bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900'"
                        class="px-2 py-0.5 rounded-md transition-all cursor-pointer">
                    Jam
                </button>
                <button type="button" 
                        @click="setUnit('days')"
                        :class="customUnit === 'days' ? 'bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 shadow-xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900'"
                        class="px-2 py-0.5 rounded-md transition-all cursor-pointer">
                    Hari
                </button>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <div class="relative flex-1">
                <input 
                    type="number" 
                    step="0.5" 
                    min="0.5" 
                    max="720"
                    x-model="customNumber"
                    @input="recalculateCustom()"
                    :placeholder="customUnit === 'days' ? 'Contoh: 4 (Hari)' : 'Contoh: 5 atau 1.5 (Jam)'"
                    class="w-full px-3 py-1.5 bg-white dark:bg-slate-900 border border-indigo-200 dark:border-slate-700 rounded-lg text-xs font-semibold text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                />
                <span class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[11px] font-bold text-slate-400 uppercase" x-text="customUnit === 'days' ? 'Hari' : 'Jam'"></span>
            </div>
        </div>

        {{-- Shortcut Chips --}}
        <div class="flex flex-wrap items-center gap-1 pt-0.5">
            <span class="text-[10px] text-slate-500 dark:text-slate-400 mr-1">Pilihan Cepat:</span>
            <button type="button" @click="setQuick(5)" class="px-2 py-0.5 text-[10px] font-semibold bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 rounded hover:bg-indigo-50 dark:hover:bg-slate-800 cursor-pointer transition-all">5 Jam</button>
            <button type="button" @click="setQuick(10)" class="px-2 py-0.5 text-[10px] font-semibold bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 rounded hover:bg-indigo-50 dark:hover:bg-slate-800 cursor-pointer transition-all">10 Jam</button>
            <button type="button" @click="setQuick(36)" class="px-2 py-0.5 text-[10px] font-semibold bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 rounded hover:bg-indigo-50 dark:hover:bg-slate-800 cursor-pointer transition-all">1.5 Hari (36 Jam)</button>
            <button type="button" @click="setQuick(96)" class="px-2 py-0.5 text-[10px] font-semibold bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 rounded hover:bg-indigo-50 dark:hover:bg-slate-800 cursor-pointer transition-all">4 Hari</button>
            <button type="button" @click="setQuick(168)" class="px-2 py-0.5 text-[10px] font-semibold bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 rounded hover:bg-indigo-50 dark:hover:bg-slate-800 cursor-pointer transition-all">1 Minggu (7 Hari)</button>
        </div>

        {{-- Preview --}}
        <div class="text-[11px] text-slate-600 dark:text-slate-400 flex items-center justify-between border-t border-indigo-100/60 dark:border-slate-700/60 pt-1.5">
            <span>Hasil Registrasi:</span>
            <span class="font-bold text-indigo-600 dark:text-indigo-400" x-text="previewLabel"></span>
        </div>
    </div>

    @if($hint)
        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">{{ $hint }}</p>
    @endif
</div>
