{{--
    Admin Footer Component - dsBilling
--}}

<footer class="py-6 px-6 border-t border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900">
    <div class="max-w-screen-2xl mx-auto">
        <div class="flex flex-col md:flex-row items-center justify-between gap-4 text-sm text-slate-500 dark:text-slate-400">
            
            <!-- Left Side -->
            <div class="flex items-center gap-3">
                <span>&copy; {{ date('Y') }} dsBilling</span>
                <span class="hidden md:inline text-slate-300 dark:text-slate-700">•</span>
                <span class="font-mono text-xs">v{{ config('app.version', '1.0.0') }}</span>
                
                @if(app()->environment('local'))
                    <span class="px-2 py-0.5 text-[10px] font-medium rounded bg-amber-100 text-amber-700 dark:bg-amber-900 dark:text-amber-300">
                        LOCAL
                    </span>
                @endif
            </div>

            <!-- Right Side -->
            <div class="flex items-center gap-6">
                <a href="{{ url('/docs') }}" 
                   class="hover:text-slate-700 dark:hover:text-slate-300 transition-colors">
                    Dokumentasi
                </a>
                <a href="{{ url('/support') }}" 
                   class="hover:text-slate-700 dark:hover:text-slate-300 transition-colors">
                    Support
                </a>
                <a href="{{ url('/terms') }}" 
                   class="hover:text-slate-700 dark:hover:text-slate-300 transition-colors">
                    Terms
                </a>
                <a href="{{ url('/privacy') }}" 
                   class="hover:text-slate-700 dark:hover:text-slate-300 transition-colors">
                    Privacy
                </a>
            </div>

            <!-- Extra Info -->
            <div class="text-xs text-slate-400 dark:text-slate-500 md:text-right">
                @auth
                    <span>{{ auth()->user()->name }}</span>
                @endauth
            </div>
        </div>
    </div>
</footer>
