<div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-2 lg:gap-4 mb-5 border-b {{ $isNocLayout ? 'noc-border noc-bg' : 'border-slate-200 dark:border-slate-700' }}">
  <div class="flex items-center gap-1 sm:gap-4 py-2 overflow-x-auto whitespace-nowrap flex-1 min-w-0">
    @section('page_title', 'GenieACS (TR-069)')
    
    <a href="{{ route($isNocLayout ? 'noc.acs.dashboard' : 'acs.dashboard') }}" class="px-3 py-2 text-sm font-medium border-b-2 shrink-0 {{ request()->routeIs('*.acs.dashboard', 'acs.dashboard') ? ($isNocLayout ? 'noc-border noc-bg noc-text' : 'border-indigo-500 text-indigo-600 dark:text-indigo-400') : ($isNocLayout ? 'border-transparent text-gray-500 hover:text-gray-300 hover:border-gray-600' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 dark:border-transparent dark:text-slate-400 dark:hover:text-slate-300 dark:hover:border-slate-600') }}">
        <div class="flex items-center gap-1.5">
            <span class="material-symbols-outlined notranslate" style="font-size:18px">dashboard</span>
            Dashboard
        </div>
    </a>
    
    <a href="{{ route($isNocLayout ? 'noc.acs.devices.index' : 'acs.devices.index') }}" class="px-3 py-2 text-sm font-medium border-b-2 shrink-0 {{ request()->routeIs('*.acs.devices.*', 'acs.devices.*') ? ($isNocLayout ? 'noc-border noc-bg noc-text' : 'border-indigo-500 text-indigo-600 dark:text-indigo-400') : ($isNocLayout ? 'border-transparent text-gray-500 hover:text-gray-300 hover:border-gray-600' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 dark:border-transparent dark:text-slate-400 dark:hover:text-slate-300 dark:hover:border-slate-600') }}">
        <div class="flex items-center gap-1.5">
            <span class="material-symbols-outlined notranslate" style="font-size:18px">router</span>
            Devices
        </div>
    </a>

    <a href="{{ route($isNocLayout ? 'noc.acs.tasks.index' : 'acs.tasks.index') }}" class="px-3 py-2 text-sm font-medium border-b-2 shrink-0 {{ request()->routeIs('*.acs.tasks.*', 'acs.tasks.*') ? ($isNocLayout ? 'noc-border noc-bg noc-text' : 'border-indigo-500 text-indigo-600 dark:text-indigo-400') : ($isNocLayout ? 'border-transparent text-gray-500 hover:text-gray-300 hover:border-gray-600' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 dark:border-transparent dark:text-slate-400 dark:hover:text-slate-300 dark:hover:border-slate-600') }}">
        <div class="flex items-center gap-1.5">
            <span class="material-symbols-outlined notranslate" style="font-size:18px">pending_actions</span>
            Tasks
        </div>
    </a>
    
    <a href="{{ route($isNocLayout ? 'noc.acs.alarms.index' : 'acs.alarms.index') }}" class="px-3 py-2 text-sm font-medium border-b-2 shrink-0 {{ request()->routeIs('*.acs.alarms.*', 'acs.alarms.*') ? ($isNocLayout ? 'noc-border noc-bg noc-text' : 'border-indigo-500 text-indigo-600 dark:text-indigo-400') : ($isNocLayout ? 'border-transparent text-gray-500 hover:text-gray-300 hover:border-gray-600' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 dark:border-transparent dark:text-slate-400 dark:hover:text-slate-300 dark:hover:border-slate-600') }}">
        <div class="flex items-center gap-1.5">
            <span class="material-symbols-outlined notranslate" style="font-size:18px">warning</span>
            Alarms
        </div>
    </a>

    @php
      $acsUser = auth()->user();
      $canAdminAcs = $acsUser && ($acsUser->isSuperAdmin() || $acsUser->roles->whereIn('name', ['administrator', 'manager', 'superadmin'])->isNotEmpty());
      $canParamConfig = $canAdminAcs || ($acsUser && ($acsUser->hasPermission('acs.parameter_config.view') || $acsUser->hasPermission('acs.parameter_config.manage')));
    @endphp

    @if($canAdminAcs)
    <a href="{{ route($isNocLayout ? 'noc.acs.firmware.index' : 'acs.firmware.index') }}" class="px-3 py-2 text-sm font-medium border-b-2 shrink-0 {{ request()->routeIs('*.acs.firmware.*', 'acs.firmware.*') ? ($isNocLayout ? 'noc-border noc-bg noc-text' : 'border-indigo-500 text-indigo-600 dark:text-indigo-400') : ($isNocLayout ? 'border-transparent text-gray-500 hover:text-gray-300 hover:border-gray-600' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 dark:border-transparent dark:text-slate-400 dark:hover:text-slate-300 dark:hover:border-slate-600') }}">
        <div class="flex items-center gap-1.5">
            <span class="material-symbols-outlined notranslate" style="font-size:18px">system_update</span>
            Firmware
        </div>
    </a>
    @endif

    @if($canParamConfig)
    <a href="{{ route($isNocLayout ? 'noc.acs.parameter-config.index' : 'acs.parameter-config.index') }}" class="px-3 py-2 text-sm font-medium border-b-2 shrink-0 {{ request()->routeIs('*.acs.parameter-config.*', 'acs.parameter-config.*') ? ($isNocLayout ? 'noc-border noc-bg noc-text' : 'border-indigo-500 text-indigo-600 dark:text-indigo-400') : ($isNocLayout ? 'border-transparent text-gray-500 hover:text-gray-300 hover:border-gray-600' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 dark:border-transparent dark:text-slate-400 dark:hover:text-slate-300 dark:hover:border-slate-600') }}">
        <div class="flex items-center gap-1.5">
            <span class="material-symbols-outlined notranslate" style="font-size:18px">tune</span>
            Parameter Config
        </div>
    </a>
    @endif

    @if($canAdminAcs)
    <a href="{{ route($isNocLayout ? 'noc.acs.settings' : 'acs.settings') }}" class="px-3 py-2 text-sm font-medium border-b-2 shrink-0 {{ request()->routeIs('*.acs.settings', 'acs.settings') ? ($isNocLayout ? 'noc-border noc-bg noc-text' : 'border-indigo-500 text-indigo-600 dark:text-indigo-400') : ($isNocLayout ? 'border-transparent text-gray-500 hover:text-gray-300 hover:border-gray-600' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 dark:border-transparent dark:text-slate-400 dark:hover:text-slate-300 dark:hover:border-slate-600') }}">
        <div class="flex items-center gap-1.5">
            <span class="material-symbols-outlined notranslate" style="font-size:18px">settings</span>
            Pengaturan
        </div>
    </a>
    @endif

    @php $guideRoute = $isNocLayout ? 'noc.acs.guide.index' : 'acs.guide.index'; @endphp
    @if(Route::has($guideRoute))
    <a href="{{ route($guideRoute) }}" class="px-3 py-2 text-sm font-medium border-b-2 shrink-0 {{ request()->routeIs('*.acs.guide.*', 'acs.guide.*') ? ($isNocLayout ? 'noc-border noc-bg noc-text' : 'border-indigo-500 text-indigo-600 dark:text-indigo-400') : ($isNocLayout ? 'border-transparent text-gray-500 hover:text-gray-300 hover:border-gray-600' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 dark:border-transparent dark:text-slate-400 dark:hover:text-slate-300 dark:hover:border-slate-600') }}">
        <div class="flex items-center gap-1.5">
            <span class="material-symbols-outlined notranslate" style="font-size:18px">help</span>
            Panduan
        </div>
    </a>
    @endif
  </div>
  
  @if(isset($actions) && trim($actions) !== '')
  <div class="pb-2 lg:py-2 shrink-0 flex flex-wrap items-center gap-2 lg:justify-end">
    {!! $actions !!}
  </div>
  @endif
</div>
