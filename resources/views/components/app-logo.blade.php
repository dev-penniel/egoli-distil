@props([
    'sidebar' => false,
])

@if($sidebar)
    <flux:sidebar.brand :name="config('app.name', 'Egoli Distil')" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-md bg-blue-700 text-white shadow-sm">
            <span class="text-xs font-bold tracking-tight">ED</span>
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="config('app.name', 'Egoli Distil')" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-md bg-blue-700 text-white shadow-sm">
            <span class="text-xs font-bold tracking-tight">ED</span>
        </x-slot>
    </flux:brand>
@endif
