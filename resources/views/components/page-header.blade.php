<div {{ $attributes->merge(['class' => 'mb-5 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between']) }}>
    <div>
        <flux:heading size="xl">{{ $title }}</flux:heading>
        @if (filled($description ?? null))
            <flux:text class="mt-1">{{ $description }}</flux:text>
        @endif
    </div>

    @if (isset($actions))
        <div class="flex flex-wrap items-center gap-2">
            {{ $actions }}
        </div>
    @endif
</div>
