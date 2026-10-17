{{--
/**
 * Progress Bar Component - Enterprise Design System
 *
 * Variants:
 * - Sizes: sm, md, lg
 * - With/without label
 * - Striped, animated
 */
--}}

@props([
    'value' => 0,
    'max' => 100,
    'size' => 'md',
    'label' => null,
    'showValue' => false,
    'variant' => 'primary',
    'striped' => false,
    'animated' => false,
])

@php
$percentage = min(100, max(0, ($value / $max) * 100));

$sizes = [
    'sm' => 'h-1',
    'md' => 'h-2',
    'lg' => 'h-3',
];

$variants = [
    'primary' => 'bg-primary-600',
    'success' => 'bg-success-600',
    'warning' => 'bg-warning-500',
    'danger' => 'bg-danger-600',
    'info' => 'bg-info-600',
];

$barClasses = $variants[$variant];

if ($striped) {
    $barClasses .= ' bg-gradient-to-r from-white/20 via-transparent to-white/20';
}

if ($animated) {
    $barClasses .= ' animate-pulse';
}
@endphp

<div class="w-full" {{ $attributes }}>
    @if ($label || $showValue)
        <div class="flex items-center justify-between mb-1.5">
            @if ($label)
                <span class="text-sm font-medium text-slate-700">{{ $label }}</span>
            @endif

            @if ($showValue)
                <span class="text-sm text-slate-500">{{ round($percentage) }}%</span>
            @endif
        </div>
    @endif

    <div class="w-full bg-slate-200 rounded-full overflow-hidden {{ $sizes[$size] }}">
        <div
            class="{{ $barClasses }} {{ $sizes[$size] }} rounded-full transition-all duration-500 ease-out"
            style="width: {{ $percentage }}%"
            role="progressbar"
            :aria-valuenow="{{ $value }}"
            aria-valuemin="0"
            aria-valuemax="{{ $max }}"
        ></div>
    </div>
</div>
