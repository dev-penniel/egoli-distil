@props(['icon' => 'inbox', 'title' => 'Nothing here yet', 'description' => null])

<div class="flex flex-col items-center justify-center rounded-xl border border-dashed border-zinc-300 px-6 py-10 text-center dark:border-zinc-700">
    <span class="flex size-11 items-center justify-center rounded-full bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
        <flux:icon :icon="$icon" />
    </span>
    <p class="mt-3 text-sm font-medium text-zinc-900 dark:text-white">{{ $title }}</p>
    @if (filled($description))
        <p class="mt-1 max-w-sm text-sm text-zinc-500 dark:text-zinc-400">{{ $description }}</p>
    @endif
    @if (isset($slot) && trim((string) $slot) !== '')
        <div class="mt-4">{{ $slot }}</div>
    @endif
</div>
