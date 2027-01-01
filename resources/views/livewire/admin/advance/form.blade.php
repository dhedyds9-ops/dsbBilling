<div class="max-w-3xl space-y-6 pb-12">
    <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                <span class="material-symbols-outlined text-indigo-600 dark:text-indigo-400" style="font-size: 28px;">request_quote</span>
                {{ $advance ? 'Edit Pengajuan Kasbon' : 'Ajukan Kasbon Baru' }}
            </h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Pengajuan kasbon akan berstatus <strong>Menunggu Persetujuan</strong> sebelum dapat dicairkan.</p>
        </div>
        <a href="{{ route('admin.advances.index') }}"
           class="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">
            <span class="material-symbols-outlined notranslate" style="font-size: 18px;" translate="no">arrow_back</span>
            Kembali
        </a>
    </div>

    @if(session('error'))
        <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-900/30 border border-rose-200 dark:border-rose-800 text-sm text-rose-700 dark:text-rose-300">
            {{ session('error') }}
        </div>
    @endif

    @if($advance && $advance->code)
        <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-sm flex items-center justify-between">
            <span class="text-slate-500 dark:text-slate-400">Kode Kasbon</span>
            <span class="font-mono font-semibold text-blue-600 dark:text-blue-400">{{ $advance->code }}</span>
        </div>
    @endif

    <form wire:submit.prevent="save" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-xs space-y-5">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Pegawai <span class="text-rose-500">*</span></label>
                <select wire:model="employee_id"
                        @disabled($advance !== null)
                        class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 disabled:opacity-70">
                    <option value="">— Pilih Pegawai —</option>
                    @foreach($employees as $emp)
                        <option value="{{ $emp->id }}">{{ $emp->name }} ({{ $emp->nik ?: '-' }}) — {{ $emp->position ?: 'Staf' }}</option>
                    @endforeach
                </select>
                @error('employee_id') <span class="text-rose-500 text-xs">{{ $message }}</span> @enderror
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Pokok Pinjaman (Rp) <span class="text-rose-500">*</span></label>
                <input type="number" step="0.01" min="1" wire:model.live.debounce.300ms="principal_amount"
                       class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                       placeholder="0">
                @error('principal_amount') <span class="text-rose-500 text-xs">{{ $message }}</span> @enderror
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Cicilan per Bulan (Rp)</label>
                <input type="number" step="0.01" min="0" wire:model.live.debounce.300ms="installment_amount"
                       class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                       placeholder="Kosongkan bila pelunasan sekaligus">
                @error('installment_amount') <span class="text-rose-500 text-xs">{{ $message }}</span> @enderror
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Tanggal Pengajuan <span class="text-rose-500">*</span></label>
                <input type="date" wire:model="request_date"
                       class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                @error('request_date') <span class="text-rose-500 text-xs">{{ $message }}</span> @enderror
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Perkiraan Jumlah Cicilan</label>
                @php
                    $principal = (float) $principal_amount;
                    $installment = (float) $installment_amount;
                    $estimasi = ($installment > 0 && $principal > 0) ? (int) ceil($principal / $installment) : 1;
                @endphp
                <div class="block w-full px-3 py-2 bg-slate-100 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-700 dark:text-slate-300 font-mono">
                    {{ $estimasi }} cicilan
                </div>
            </div>

            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Alasan Pengajuan</label>
                <textarea wire:model="reason" rows="2"
                          class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                          placeholder="Contoh: Kebutuhan mendesak biaya pendidikan anak"></textarea>
                @error('reason') <span class="text-rose-500 text-xs">{{ $message }}</span> @enderror
            </div>

            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Catatan Tambahan</label>
                <textarea wire:model="notes" rows="2"
                          class="block w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                          placeholder="Opsional"></textarea>
                @error('notes') <span class="text-rose-500 text-xs">{{ $message }}</span> @enderror
            </div>
        </div>

        <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
            <a href="{{ route('admin.advances.index') }}"
               class="px-4 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl text-sm font-semibold transition-colors cursor-pointer">
                Batal
            </a>
            <button type="submit" wire:loading.attr="disabled" wire:target="save"
                    class="inline-flex items-center gap-2 px-5 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white rounded-xl text-sm font-semibold shadow-xs transition-colors cursor-pointer">
                <span class="material-symbols-outlined notranslate" style="font-size: 18px;" translate="no">save</span>
                Simpan Pengajuan
            </button>
        </div>
    </form>
</div>
