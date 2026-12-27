{{-- Shared PPPoE / Hotspot quick credential editor inside Quick Action Modal --}}
<template x-if="activeItem && activeItem.service_username !== undefined">
    <div class="p-3.5 bg-indigo-50/70 dark:bg-indigo-950/30 rounded-xl border border-indigo-200/80 dark:border-indigo-800/60 text-xs space-y-2.5"
         x-data="{ showServicePw: false }">
        <div class="flex items-center justify-between gap-2">
            <span class="font-bold text-indigo-800 dark:text-indigo-300 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:15px" x-text="(activeItem.service_type || 'pppoe') === 'hotspot' ? 'wifi' : 'router'"></span>
                <span x-text="'Akun ' + ((activeItem.service_type || 'pppoe') === 'hotspot' ? 'Hotspot' : 'PPPoE')"></span>
            </span>
            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase"
                  :class="(activeItem.service_type || 'pppoe') === 'hotspot' ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' : 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300'"
                  x-text="(activeItem.service_type || 'pppoe') === 'hotspot' ? 'HOTSPOT' : 'PPPoE'"></span>
        </div>

        <div class="space-y-1">
            <label class="block text-[11px] font-medium text-slate-600 dark:text-slate-300">Username:</label>
            <div class="relative">
                <input type="text"
                       autocomplete="off"
                       data-lpignore="true"
                       data-1p-ignore
                       x-model="activeItem.service_username"
                       placeholder="Username layanan"
                       class="w-full pl-2.5 pr-8 py-1.5 bg-white dark:bg-slate-900 border border-indigo-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                <button type="button"
                        @click="window.copyToClipboard(activeItem.service_username || '', 'Username disalin!')"
                        class="absolute inset-y-0 right-0 pr-2 flex items-center text-slate-400 hover:text-indigo-600 cursor-pointer"
                        title="Salin Username">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">content_copy</span>
                </button>
            </div>
        </div>

        <div class="space-y-1">
            <label class="block text-[11px] font-medium text-slate-600 dark:text-slate-300">Password:</label>
            <div class="flex items-center gap-1.5">
                <div class="relative flex-1">
                    <input type="text"
                           name="service_pw_no_autofill"
                           autocomplete="off"
                           data-lpignore="true"
                           data-1p-ignore
                           data-form-type="other"
                           x-model="activeItem.service_password"
                           :style="!showServicePw ? '-webkit-text-security: disc;' : ''"
                           placeholder="Kosongkan jika tidak diubah"
                           class="w-full pl-2.5 pr-14 py-1.5 bg-white dark:bg-slate-900 border border-indigo-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <div class="absolute inset-y-0 right-0 pr-2 flex items-center gap-1">
                        <button type="button" @click="showServicePw = !showServicePw" class="text-slate-400 hover:text-slate-600 cursor-pointer" title="Lihat/Sembunyikan">
                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:15px" x-text="showServicePw ? 'visibility_off' : 'visibility'"></span>
                        </button>
                        <button type="button" @click="window.copyToClipboard(activeItem.service_password || '', 'Password disalin!')" class="text-slate-400 hover:text-indigo-600 cursor-pointer" title="Salin Password">
                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">content_copy</span>
                        </button>
                    </div>
                </div>
                <button type="button"
                        wire:loading.attr="disabled"
                        wire:target="saveQuickServiceCredentials"
                        @click="$wire.saveQuickServiceCredentials(activeItem.id, activeItem.service_username, activeItem.service_password)"
                        class="px-2.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white text-[11px] font-semibold rounded-lg transition cursor-pointer whitespace-nowrap">
                    Simpan
                </button>
            </div>
        </div>
    </div>
</template>
