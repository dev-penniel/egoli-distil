@props(['title' => null, 'description' => null, 'padding' => true])

<div {{ $attributes->merge(['class' => 'rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900']) }}>
    @if (filled($title) || isset($actions))
        <div class="flex flex-col gap-2 border-b border-zinc-200 px-4 py-3 sm:flex-row sm:items-center sm:justify-between dark:border-zinc-700">
            <div>
                @if (filled($title))
                    <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $title }}</h2>
                @endif
                @if (filled($description))
                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">{{ $description }}</p>
                @endif
            </div>
            @if (isset($actions))
                <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
            @endif
        </div>
    @endif

    <div @class(['p-4' => $padding])>
        {{ $slot }}
    </div>
</div>
