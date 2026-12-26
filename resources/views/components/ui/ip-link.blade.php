@props([
    'ip' => null,
    'url' => null,
    'fallback' => '-',
    'icon' => false,
    'prefix' => null,
])

@php
    $raw = is_string($ip) || is_numeric($ip) ? trim((string) $ip) : '';
    $display = $raw !== '' ? $raw : $fallback;

    $customUrl = null;
    if (is_string($url) && trim($url) !== '') {
        $candidateUrl = trim($url);
        $scheme = strtolower((string) parse_url($candidateUrl, PHP_URL_SCHEME));
        if (in_array($scheme, ['http', 'https'], true) && filter_var($candidateUrl, FILTER_VALIDATE_URL) !== false) {
            $customUrl = $candidateUrl;
        }
    }

    $hostCandidate = $raw;
    $urlTarget = $raw;
    if (str_contains($hostCandidate, '/')) {
        $hostCandidate = explode('/', $hostCandidate)[0];
        $urlTarget = $hostCandidate;
    }
    if (str_contains($hostCandidate, ':') && substr_count($hostCandidate, ':') === 1) {
        $parts = explode(':', $hostCandidate);
        $hostCandidate = $parts[0];
    }

    $isValidIp = $hostCandidate !== ''
        && $hostCandidate !== '0.0.0.0'
        && filter_var($hostCandidate, FILTER_VALIDATE_IP) !== false;

    $localHref = $isValidIp ? 'http://' . $urlTarget : null;
    $showWebIcon = $customUrl !== null;
    $showLocalIcon = !$showWebIcon && $icon && $localHref !== null;
@endphp

@if($localHref && $customUrl)
    <span class="inline-flex items-center gap-1.5" onclick="event.stopPropagation();">
        <a href="{{ $localHref }}"
           target="_blank"
           rel="noopener noreferrer"
           style="text-decoration: none !important;"
           title="Akses IP Lokal: {{ $localHref }}"
           {{ $attributes->merge(['class' => 'ip-direct-link no-underline hover:no-underline hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors inline-flex items-center']) }}>
            @if($prefix)<span>{{ $prefix }}</span>@endif<span>{{ $display }}</span>
        </a>
        <a href="{{ $customUrl }}"
           target="_blank"
           rel="noopener noreferrer"
           style="text-decoration: none !important;"
           title="Akses Web Remote: {{ $customUrl }}"
           class="inline-flex items-center justify-center w-5 h-5 rounded-md bg-indigo-50 dark:bg-indigo-900/40 border border-indigo-200/80 dark:border-indigo-700/60 text-indigo-600 dark:text-indigo-400 hover:bg-indigo-100 dark:hover:bg-indigo-800/60 transition-colors shrink-0">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:13px;line-height:1;text-decoration:none !important;">language</span>
        </a>
    </span>
@elseif($customUrl)
    <a href="{{ $customUrl }}"
       target="_blank"
       rel="noopener noreferrer"
       onclick="event.stopPropagation();"
       style="text-decoration: none !important;"
       title="Akses Web Remote: {{ $customUrl }}"
       {{ $attributes->merge(['class' => 'ip-direct-link group no-underline hover:no-underline text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-300 transition-colors inline-flex items-center gap-1.5']) }}>
        @if($prefix)<span>{{ $prefix }}</span>@endif<span>{{ $display }}</span><span class="inline-flex items-center justify-center w-5 h-5 rounded-md bg-indigo-50 dark:bg-indigo-900/40 border border-indigo-200/80 dark:border-indigo-700/60 text-indigo-600 dark:text-indigo-400 group-hover:bg-indigo-100 dark:group-hover:bg-indigo-800/60 transition-colors shrink-0"><span class="material-symbols-outlined notranslate" translate="no" style="font-size:13px;line-height:1;text-decoration:none !important;">language</span></span>
    </a>
@elseif($localHref)
    <a href="{{ $localHref }}"
       target="_blank"
       rel="noopener noreferrer"
       onclick="event.stopPropagation();"
       style="text-decoration: none !important;"
       title="Akses IP Lokal: {{ $localHref }}"
       {{ $attributes->merge(['class' => 'ip-direct-link group no-underline hover:no-underline hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors inline-flex items-center gap-1.5']) }}>
        @if($prefix)<span>{{ $prefix }}</span>@endif<span>{{ $display }}</span>@if($showLocalIcon)<span class="inline-flex items-center justify-center w-5 h-5 rounded-md bg-indigo-50 dark:bg-indigo-900/40 border border-indigo-200/80 dark:border-indigo-700/60 text-indigo-600 dark:text-indigo-400 group-hover:bg-indigo-100 dark:group-hover:bg-indigo-800/60 transition-colors shrink-0"><span class="material-symbols-outlined notranslate" translate="no" style="font-size:13px;line-height:1;text-decoration:none !important;">language</span></span>@endif
    </a>
@else
    <span style="text-decoration: none !important;" {{ $attributes->merge(['class' => 'ip-direct-link no-underline']) }}>@if($prefix){{ $prefix }}@endif{{ $display }}</span>
@endif
