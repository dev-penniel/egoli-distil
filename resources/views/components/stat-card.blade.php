@props([
    'label',
    'value',
    'hint' => null,
    'icon' => null,
    'tone' => 'zinc',
])

@php
    $tones = [
        'blue' => 'bg-blue-50 text-blue-700 ring-blue-600/20 dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-400/20',
        'green' => 'bg-green-50 text-green-700 ring-green-600/20 dark:bg-green-500/10 dark:text-green-300 dark:ring-green-400/20',
        'amber' => 'bg-amber-50 text-amber-700 ring-amber-600/20 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-400/20',
        'red' => 'bg-red-50 text-red-700 ring-red-600/20 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-400/20',
        'zinc' => 'bg-zinc-100 text-zinc-600 ring-zinc-500/20 dark:bg-zinc-500/10 dark:text-zinc-300 dark:ring-zinc-400/20',
    ];
@endphp

<div class="flex items-start justify-between gap-4 rounded-xl border border-zinc-200 bg-white p-4 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
    <div class="min-w-0">
        <flux:text class="truncate text-sm">{{ $label }}</flux:text>
        <div class="mt-1 text-xl font-semibold tracking-tight break-words text-zinc-900 sm:text-2xl dark:text-white">{{ $value }}</div>
        @if (filled($hint))
            <flux:text class="mt-1 text-xs">{{ $hint }}</flux:text>
        @endif
    </div>

    @if ($icon)
        <span class="flex size-9 shrink-0 items-center justify-center rounded-lg ring-1 ring-inset {{ $tones[$tone] ?? $tones['zinc'] }}">
            <flux:icon :icon="$icon" variant="micro" />
        </span>
    @endif
</div>
