{{-- Shared Portal Customer & WhatsApp section inside Quick Action Modal --}}
<div class="p-3.5 bg-blue-50/70 dark:bg-blue-950/30 rounded-xl border border-blue-200/80 dark:border-blue-800/60 text-xs space-y-2.5"
     x-data="{ showPortalPw: false }">
    <div class="flex items-center justify-between">
        <span class="font-bold text-blue-800 dark:text-blue-300 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:15px">smartphone</span>
            Akun Portal Pelanggan
        </span>
        <span class="text-[11px] text-slate-500 dark:text-slate-400 font-mono" x-text="activeItem.phone || 'No. HP kosong'"></span>
    </div>

    <div class="flex items-center justify-between gap-2 bg-white dark:bg-slate-900/80 px-2.5 py-2 rounded-lg border border-blue-100 dark:border-slate-700">
        <span class="text-slate-500 dark:text-slate-400">ID Login:</span>
        <div class="flex items-center gap-1.5">
            <span class="font-mono font-semibold text-slate-800 dark:text-slate-100" x-text="activeItem.portal_username || '-'"></span>
            <button type="button" @click="window.copyToClipboard(activeItem.portal_username || '', 'ID Login disalin!')" class="text-slate-400 hover:text-blue-600 cursor-pointer" title="Salin ID Login">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">content_copy</span>
            </button>
        </div>
    </div>

    <div class="space-y-1.5">
        <div class="flex items-center justify-between">
            <span class="text-slate-600 dark:text-slate-300 font-medium">Password Portal:</span>
            <button type="button"
                    @click="$wire.generateAndSaveQuickPortalPassword(activeItem.id)"
                    class="text-[11px] font-semibold text-blue-600 dark:text-blue-400 hover:underline inline-flex items-center gap-0.5 cursor-pointer">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:13px">autorenew</span>
                Generate & Simpan
            </button>
        </div>
        <div class="flex items-center gap-1.5">
            <div class="relative flex-1">
                <input type="text"
                       name="portal_pw_no_autofill"
                       autocomplete="off"
                       data-lpignore="true"
                       data-1p-ignore
                       data-form-type="other"
                       x-model="activeItem.portal_password"
                       :style="!showPortalPw ? '-webkit-text-security: disc;' : ''"
                       placeholder="Belum disimpan — ketik / generate"
                       class="w-full pl-2.5 pr-14 py-1.5 bg-white dark:bg-slate-900 border border-blue-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500">
                <div class="absolute inset-y-0 right-0 pr-2 flex items-center gap-1">
                    <button type="button" @click="showPortalPw = !showPortalPw" class="text-slate-400 hover:text-slate-600 cursor-pointer" title="Lihat/Sembunyikan">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:15px" x-text="showPortalPw ? 'visibility_off' : 'visibility'"></span>
                    </button>
                    <button type="button" @click="window.copyToClipboard(activeItem.portal_password || '', 'Password portal disalin!')" class="text-slate-400 hover:text-blue-600 cursor-pointer" title="Salin Password">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">content_copy</span>
                    </button>
                </div>
            </div>
            <button type="button"
                    @click="$wire.saveQuickPortalPassword(activeItem.id, activeItem.portal_password)"
                    class="px-2.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-[11px] font-semibold rounded-lg transition cursor-pointer whitespace-nowrap">
                Simpan
            </button>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-2 pt-1">
        <button type="button"
                @click="$wire.sendQuickPortalWhatsApp(activeItem.id, activeItem.portal_password)"
                class="py-2 px-2.5 bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-semibold rounded-lg transition flex items-center justify-center gap-1 cursor-pointer">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">send</span>
            <span>Kirim WA</span>
        </button>
        <button type="button"
                @click="$wire.openQuickManualWhatsapp(activeItem.id, activeItem.portal_password)"
                class="py-2 px-2.5 bg-white dark:bg-slate-800 border border-emerald-300 dark:border-emerald-700 hover:bg-emerald-50 dark:hover:bg-slate-700 text-emerald-700 dark:text-emerald-400 text-[11px] font-semibold rounded-lg transition flex items-center justify-center gap-1 cursor-pointer">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">open_in_new</span>
            <span>WA Manual</span>
        </button>
    </div>
</div>
