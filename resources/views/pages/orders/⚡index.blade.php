<?php

use App\Models\Order;
use App\Models\Warehouse;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Orders')] class extends Component {
    use WithPagination;

    public string $search = '';

    public string $status = '';

    public string $channel = '';

    public string $warehouseFilter = '';

    public function updating(string $field): void
    {
        if (in_array($field, ['search', 'status', 'channel', 'warehouseFilter'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function orders()
    {
        return \App\Models\Order::query()
            ->visibleTo(auth()->user())
            ->with(['client', 'user', 'warehouse', 'invoice'])
            ->withCount('items')
            ->when($this->search !== '', function ($query) {
                $term = '%'.$this->search.'%';
                $query->where(fn ($q) => $q
                    ->where('reference', 'like', $term)
                    ->orWhereHas('client', fn ($c) => $c->where('name', 'like', $term)->orWhere('code', 'like', $term)));
            })
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->channel !== '', fn ($q) => $q->where('channel', $this->channel))
            ->when($this->warehouseFilter !== '', fn ($q) => $q->where('warehouse_id', $this->warehouseFilter))
            ->latest('placed_at')
            ->paginate(12);
    }

    #[Computed]
    public function warehouses()
    {
        return Warehouse::active()->orderBy('name')->get();
    }

    #[Computed]
    public function summary(): array
    {
        $base = \App\Models\Order::query()->visibleTo(auth()->user());

        return [
            'open' => (clone $base)->open()->count(),
            'pending' => (clone $base)->where('status', \App\Models\Order::PENDING_APPROVAL)->count(),
            'dispatch' => (clone $base)->whereIn('status', [\App\Models\Order::PACKED, \App\Models\Order::DISPATCHED])->count(),
            'value' => (float) (clone $base)->whereIn('status', [\App\Models\Order::APPROVED, \App\Models\Order::INVOICED, \App\Models\Order::PICKING, \App\Models\Order::PACKED, \App\Models\Order::DISPATCHED])->sum('total'),
        ];
    }
}; ?>

<div class="space-y-4">
    <x-page-header title="Orders" description="One central order workflow for internal and distribution sales.">
        <x-slot name="actions">
            @can('create-orders')
                <flux:button variant="primary" icon="plus" :href="route('orders.create')" wire:navigate>New order</flux:button>
            @endcan
        </x-slot>
    </x-page-header>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat-card label="Open orders" :value="number_format($this->summary['open'])" icon="clipboard-document-list" tone="blue" />
        <x-stat-card label="Awaiting approval" :value="number_format($this->summary['pending'])" icon="check-badge" :tone="$this->summary['pending'] > 0 ? 'amber' : 'zinc'" />
        <x-stat-card label="Ready / in transit" :value="number_format($this->summary['dispatch'])" icon="truck" :tone="$this->summary['dispatch'] > 0 ? 'amber' : 'zinc'" />
        <x-stat-card label="Open order value" :value="'R '.number_format($this->summary['value'], 0)" icon="banknotes" tone="green" />
    </div>

    <x-card :padding="false">
        <div class="grid gap-3 border-b border-zinc-200 p-4 sm:grid-cols-2 lg:grid-cols-4 dark:border-zinc-700">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Search reference or client" />
            <flux:select wire:model.live="status" placeholder="All statuses">
                <flux:select.option value="">All statuses</flux:select.option>
                @foreach (\App\Models\Order::STATUSES as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="channel" placeholder="All channels">
                <flux:select.option value="">All channels</flux:select.option>
                <flux:select.option value="internal">Internal sales</flux:select.option>
                <flux:select.option value="distribution">Distribution</flux:select.option>
            </flux:select>
            <flux:select wire:model.live="warehouseFilter" placeholder="All warehouses">
                <flux:select.option value="">All warehouses</flux:select.option>
                @foreach ($this->warehouses as $warehouse)
                    <flux:select.option :value="$warehouse->id">{{ $warehouse->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @forelse ($this->orders as $order)
                <a href="{{ route('orders.show', $order) }}" wire:navigate class="block px-4 py-3 transition hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $order->reference }}</span>
                                <x-status-badge :status="$order->status" />
                                <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-[10px] font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ $order->channelLabel() }}</span>
                                @if ($order->invoice)
                                    <x-status-badge :status="$order->invoice->status" />
                                @endif
                            </div>
                            <p class="mt-1 truncate text-sm text-zinc-600 dark:text-zinc-300">
                                {{ $order->client->name }}
                                <span class="text-zinc-400">·</span> {{ $order->user->name }}
                                <span class="text-zinc-400">·</span> {{ $order->warehouse->name }}
                            </p>
                            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">{{ $order->placed_at?->format('d M Y H:i') }}</p>
                        </div>
                        <div class="shrink-0 text-left sm:text-right">
                            <p class="text-sm font-semibold text-zinc-900 dark:text-white">R {{ number_format($order->total, 2) }}</p>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $order->items_count }} line{{ $order->items_count === 1 ? '' : 's' }}</p>
                        </div>
                    </div>
                </a>
            @empty
                <div class="p-6">
                    <x-empty-state icon="clipboard-document-list" title="No orders match" description="Adjust your filters or create a new order." />
                </div>
            @endforelse
        </div>

        @if ($this->orders->hasPages())
            <div class="border-t border-zinc-200 px-4 py-3 dark:border-zinc-700">{{ $this->orders->links() }}</div>
        @endif
    </x-card>
</div>
