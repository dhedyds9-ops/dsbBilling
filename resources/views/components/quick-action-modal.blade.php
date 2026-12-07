@props([
    'id' => 'quickActionModal',
    'maxWidth' => 'max-w-md',
    'model' => 'quickModalOpen',
    'onClose' => null,
])

@php
    $closeExpr = $onClose ? $onClose : "if (typeof closeQuickModal === 'function') { closeQuickModal(); } else { {$model} = false; }";
@endphp

{{-- Global Reusable Quick Action Modal Component (dsBilling SSOT) --}}
<div x-cloak
     x-show="{{ $model }}"
     x-transition:enter="ease-out duration-200"
     x-transition:enter-start="opacity-0"
     x-transition:enter-end="opacity-100"
     x-transition:leave="ease-in duration-150"
     x-transition:leave-start="opacity-100"
     x-transition:leave-end="opacity-0"
     @keydown.escape.window="{{ $closeExpr }}"
     class="fixed inset-0 z-50 flex items-start sm:items-center justify-center overflow-y-auto bg-slate-900/50 backdrop-blur-xs p-2 sm:p-4"
     role="dialog"
     aria-modal="true">

    <div x-show="{{ $model }}"
         x-transition:enter="ease-out duration-200"
         x-transition:enter-start="opacity-0 scale-95"
         x-transition:enter-end="opacity-100 scale-100"
         x-transition:leave="ease-in duration-150"
         x-transition:leave-start="opacity-100 scale-100"
         x-transition:leave-end="opacity-0 scale-95"
         @click.outside="{{ $closeExpr }}"
         class="my-auto bg-white dark:bg-slate-800 w-full {{ $maxWidth }} rounded-xl shadow-2xl border border-slate-200 dark:border-slate-700 overflow-hidden flex flex-col min-h-0 max-h-[calc(100dvh-1rem)] sm:max-h-[90vh]">
        
        <!-- 1. Header Dinamis -->
        <div class="flex items-start justify-between gap-3 px-4 sm:px-5 py-3 sm:py-4 bg-slate-50 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-700">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                    <span x-text="activeItem.code || '-'" class="text-xs font-mono font-semibold text-blue-600 dark:text-blue-400 break-all"></span>
                    <span :class="activeItem.status_badge_class || activeItem.status_class || 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200'" class="inline-flex items-center gap-1.5 px-2.5 py-0.5 text-[11px] font-semibold rounded-full uppercase tracking-wider">
                        <span x-show="activeItem.status_dot_class" :class="activeItem.status_dot_class" class="w-1.5 h-1.5 rounded-full inline-block"></span>
                        <span x-text="activeItem.status_label || activeItem.status || '-'"></span>
                    </span>
                </div>
                <h3 x-text="activeItem.title || 'Kelola Data'" class="text-sm sm:text-base font-semibold text-slate-800 dark:text-slate-100 mt-1 break-words"></h3>
                <template x-if="activeItem.subtitle">
                    <p x-text="activeItem.subtitle" class="text-xs text-slate-500 dark:text-slate-400 mt-0.5"></p>
                </template>
            </div>
            <button type="button" @click="{{ $closeExpr }}" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-1 rounded-lg transition-colors cursor-pointer" title="Tutup">
                <span class="material-symbols-outlined notranslate text-lg" translate="no">close</span>
            </button>
        </div>

        <!-- 2. Body Dinamis -->
        <div class="p-4 sm:p-5 space-y-4 min-h-0 flex-1 overflow-y-auto">
            {{ $slot }}

            <!-- 3. Utility & Destructive Row -->
            @if(isset($utility) || isset($destructive))
                <div class="pt-3 border-t border-slate-100 dark:border-slate-700 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
                    <div class="flex flex-wrap items-center gap-2">
                        {{ $utility ?? '' }}
                    </div>
                    <div>
                        {{ $destructive ?? '' }}
                    </div>
                </div>
            @endif
        </div>

        <!-- 4. Footer Standar -->
        <div class="flex items-center justify-end gap-2 px-4 sm:px-5 py-3 bg-slate-50 dark:bg-slate-900/60 border-t border-slate-200 dark:border-slate-700 shrink-0">
            {{ $footer ?? '' }}
            <button type="button" @click="{{ $closeExpr }}" class="min-h-10 sm:min-h-9 px-4 py-2 text-xs font-medium text-slate-600 dark:text-slate-300 hover:bg-slate-200/70 dark:hover:bg-slate-700/60 rounded-lg transition-colors cursor-pointer">
                Tutup
            </button>
        </div>

    </div>
</div>
