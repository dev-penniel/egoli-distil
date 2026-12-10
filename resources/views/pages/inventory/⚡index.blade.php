<?php

use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\StockService;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Inventory')] class extends Component {
    public ?int $warehouseId = null;

    public string $movementType = 'receipt';

    public ?int $productId = null;

    public ?int $toWarehouseId = null;

    public int|string $quantity = 1;

    public int|string $newQuantity = 0;

    public string $movementNotes = '';

    public bool $showWarehouseForm = false;

    /** @var array<string, mixed> */
    public array $warehouseForm = ['name' => '', 'code' => '', 'city' => '', 'address' => '', 'phone' => '', 'is_active' => true];

    public function mount(): void
    {
        $this->warehouseId = Warehouse::active()->orderBy('name')->value('id');
    }

    #[Computed]
    public function warehouses()
    {
        return Warehouse::active()->orderBy('name')->get();
    }

    #[Computed]
    public function warehouse(): ?Warehouse
    {
        return $this->warehouseId ? Warehouse::find($this->warehouseId) : null;
    }

    #[Computed]
    public function stockLevels()
    {
        if (! $this->warehouseId) {
            return collect();
        }

        return StockLevel::query()
            ->where('warehouse_id', $this->warehouseId)
            ->with('product')
            ->whereHas('product', fn ($q) => $q->where('is_active', true))
            ->get()
            ->sortBy(fn (StockLevel $level) => $level->product->name)
            ->values();
    }

    #[Computed]
    public function products()
    {
        return Product::active()->orderBy('name')->get();
    }

    #[Computed]
    public function lowStock()
    {
        return StockLevel::query()
            ->with(['product', 'warehouse'])
            ->whereHas('warehouse', fn ($q) => $q->where('is_active', true))
            ->whereHas('product', fn ($q) => $q->where('is_active', true))
            ->get()
            ->filter(fn (StockLevel $level) => $level->isLow())
            ->sortBy(fn (StockLevel $level) => $level->available())
            ->values();
    }

    #[Computed]
    public function totals(): array
    {
        return [
            'on_hand' => (int) $this->stockLevels->sum('quantity'),
            'reserved' => (int) $this->stockLevels->sum('reserved_quantity'),
            'available' => (int) $this->stockLevels->sum(fn (StockLevel $level) => $level->available()),
        ];
    }

    #[Computed]
    public function movements()
    {
        if (! $this->warehouseId) {
            return collect();
        }

        return StockMovement::query()
            ->where('warehouse_id', $this->warehouseId)
            ->with(['product', 'user'])
            ->latest()
            ->limit(20)
            ->get();
    }

    public function openMovement(string $type): void
    {
        Gate::authorize('manage-inventory');

        abort_unless(in_array($type, ['receipt', 'transfer', 'adjustment', 'damage', 'return'], true), 404);

        $this->resetValidation();
        $this->movementType = $type;
        $this->productId = null;
        $this->toWarehouseId = null;
        $this->quantity = 1;
        $this->newQuantity = 0;
        $this->movementNotes = '';
        Flux::modal('stock-movement')->show();
    }

    public function saveMovement(StockService $stock): void
    {
        Gate::authorize('manage-inventory');

        $warehouse = Warehouse::findOrFail($this->warehouseId);

        $rules = [
            'productId' => ['required', 'integer', 'exists:products,id'],
            'movementNotes' => ['nullable', 'string', 'max:500'],
        ];

        if ($this->movementType === 'adjustment') {
            $rules['newQuantity'] = ['required', 'integer', 'min:0', 'max:1000000'];
        } else {
            $rules['quantity'] = ['required', 'integer', 'min:1', 'max:1000000'];
        }

        if ($this->movementType === 'transfer') {
            $rules['toWarehouseId'] = ['required', 'integer', 'exists:warehouses,id', 'different:warehouseId'];
        }

        $validated = $this->validate($rules);
        $product = Product::findOrFail($validated['productId']);
        $user = auth()->user();
        $notes = $validated['movementNotes'] ?: null;

        match ($this->movementType) {
            'receipt' => $stock->receipt($warehouse, $product, (int) $validated['quantity'], $user, $notes),
            'transfer' => $stock->transfer($warehouse, Warehouse::findOrFail($validated['toWarehouseId']), $product, (int) $validated['quantity'], $user, $notes),
            'adjustment' => $stock->adjust($warehouse, $product, (int) $validated['newQuantity'], $user, $notes),
            'damage' => $stock->damage($warehouse, $product, (int) $validated['quantity'], $user, $notes),
            'return' => $stock->returnStock($warehouse, $product, (int) $validated['quantity'], $user, $notes),
        };

        Flux::modal('stock-movement')->close();
        Flux::toast(variant: 'success', text: 'Stock movement recorded.');
    }

    public function openWarehouseForm(): void
    {
        Gate::authorize('manage-catalog');

        $this->resetValidation();
        $this->warehouseForm = ['name' => '', 'code' => '', 'city' => '', 'address' => '', 'phone' => '', 'is_active' => true];
        $this->showWarehouseForm = true;
        Flux::modal('warehouse-form')->show();
    }

    public function saveWarehouse(): void
    {
        Gate::authorize('manage-catalog');

        $validated = $this->validate([
            'warehouseForm.name' => ['required', 'string', 'max:255'],
            'warehouseForm.code' => ['required', 'string', 'max:20', 'unique:warehouses,code'],
            'warehouseForm.city' => ['required', 'string', 'max:120'],
            'warehouseForm.address' => ['nullable', 'string', 'max:255'],
            'warehouseForm.phone' => ['nullable', 'string', 'max:50'],
            'warehouseForm.is_active' => ['boolean'],
        ])['warehouseForm'];

        $validated['code'] = strtoupper($validated['code']);
        $warehouse = Warehouse::create($validated);
        $this->warehouseId = $warehouse->id;

        Flux::modal('warehouse-form')->close();
        Flux::toast(variant: 'success', text: 'Warehouse added.');
    }
}; ?>

<div class="space-y-4">
    <x-page-header title="Inventory" description="Warehouse stock is tracked and reserved independently per location.">
        <x-slot name="actions">
            @can('manage-inventory')
                <flux:button icon="arrow-down-tray" wire:click="openMovement('receipt')">Receive stock</flux:button>
                <flux:button icon="arrows-right-left" wire:click="openMovement('transfer')">Transfer</flux:button>
                <flux:button icon="adjustments-horizontal" wire:click="openMovement('adjustment')">Adjust</flux:button>
                <flux:button icon="trash" wire:click="openMovement('damage')">Write off</flux:button>
            @endcan
            @can('manage-catalog')
                <flux:button variant="primary" icon="plus" wire:click="openWarehouseForm">Add warehouse</flux:button>
            @endcan
        </x-slot>
    </x-page-header>

    <div class="flex gap-2 overflow-x-auto pb-1">
        @foreach ($this->warehouses as $warehouse)
            <button
                type="button"
                wire:click="$set('warehouseId', {{ $warehouse->id }})"
                @class([
                    'shrink-0 rounded-lg border px-3 py-2 text-left text-sm transition',
                    'border-blue-700 bg-blue-50 text-blue-900 dark:border-blue-400 dark:bg-blue-500/10 dark:text-blue-200' => $warehouseId === $warehouse->id,
                    'border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' => $warehouseId !== $warehouse->id,
                ])
            >
                <span class="block font-medium">{{ $warehouse->name }}</span>
                <span class="block text-xs opacity-70">{{ $warehouse->city }}</span>
            </button>
        @endforeach
    </div>

    @if ($this->warehouse)
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <x-stat-card label="Units on hand" :value="number_format($this->totals['on_hand'])" icon="archive-box" tone="blue" />
            <x-stat-card label="Reserved" :value="number_format($this->totals['reserved'])" icon="lock-closed" tone="amber" />
            <x-stat-card label="Available" :value="number_format($this->totals['available'])" icon="check-badge" tone="green" />
            <x-stat-card label="Low-stock lines" :value="number_format($this->stockLevels->filter(fn ($l) => $l->isLow())->count())" icon="exclamation-triangle" :tone="$this->stockLevels->filter(fn ($l) => $l->isLow())->count() > 0 ? 'red' : 'green'" />
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <x-card :title="$this->warehouse->name.' stock'" description="Live quantities, including reservations" class="lg:col-span-2" :padding="false">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b border-zinc-200 bg-zinc-50 text-left text-[11px] uppercase tracking-wide text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800/50 dark:text-zinc-400">
                            <tr>
                                <th class="px-4 py-2 font-semibold">Product</th>
                                <th class="px-3 py-2 text-right font-semibold">On hand</th>
                                <th class="px-3 py-2 text-right font-semibold">Reserved</th>
                                <th class="px-3 py-2 text-right font-semibold">Available</th>
                                <th class="px-3 py-2 text-right font-semibold">Reorder</th>
                                <th class="px-4 py-2 text-right font-semibold">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                            @forelse ($this->stockLevels as $level)
                                <tr>
                                    <td class="px-4 py-2.5">
                                        <p class="font-medium text-zinc-900 dark:text-white">{{ $level->product->name }}</p>
                                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $level->product->sku }}</p>
                                    </td>
                                    <td class="px-3 py-2.5 text-right text-zinc-700 dark:text-zinc-300">{{ $level->quantity }}</td>
                                    <td class="px-3 py-2.5 text-right text-amber-700 dark:text-amber-300">{{ $level->reserved_quantity }}</td>
                                    <td class="px-3 py-2.5 text-right font-semibold text-zinc-900 dark:text-white">{{ $level->available() }}</td>
                                    <td class="px-3 py-2.5 text-right text-zinc-500 dark:text-zinc-400">{{ $level->product->reorder_level }}</td>
                                    <td class="px-4 py-2.5 text-right">
                                        @if ($level->available() <= 0)
                                            <x-status-badge status="overdue" label="Out of stock" />
                                        @elseif ($level->isLow())
                                            <x-status-badge status="pending_approval" label="Low" />
                                        @else
                                            <x-status-badge status="completed" label="Healthy" />
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-4 py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">No stock has been received at this warehouse yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-card>

            <x-card title="Low-stock alerts" description="Across every warehouse">
                <div class="space-y-2">
                    @forelse ($this->lowStock->take(10) as $level)
                        <div class="flex items-start justify-between gap-2 rounded-lg border border-zinc-100 p-2.5 dark:border-zinc-800">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $level->product->name }}</p>
                                <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $level->warehouse->name }}</p>
                            </div>
                            <span class="shrink-0 rounded-full bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-700 dark:bg-red-500/10 dark:text-red-300">{{ $level->available() }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-green-700 dark:text-green-300">All stock levels are healthy.</p>
                    @endforelse
                </div>
            </x-card>
        </div>

        <x-card title="Stock movement history" description="Receipts, transfers, adjustments, reservations and sales" :padding="false">
            <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($this->movements as $movement)
                    <div class="flex flex-col gap-1 px-4 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="text-sm text-zinc-900 dark:text-white">
                                <span class="font-medium">{{ $movement->typeLabel() }}</span>
                                · {{ $movement->product->name }}
                                @if ($movement->notes)<span class="text-zinc-500 dark:text-zinc-400"> · {{ $movement->notes }}</span>@endif
                            </p>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $movement->created_at->format('d M Y H:i') }}{{ $movement->user ? ' · '.$movement->user->name : '' }}
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-3 text-xs">
                            <span class="{{ $movement->quantity_change > 0 ? 'text-green-700 dark:text-green-300' : ($movement->quantity_change < 0 ? 'text-red-700 dark:text-red-300' : 'text-zinc-400') }}">
                                Qty {{ $movement->quantity_change > 0 ? '+' : '' }}{{ $movement->quantity_change }}
                            </span>
                            <span class="{{ $movement->reserved_change > 0 ? 'text-amber-700 dark:text-amber-300' : ($movement->reserved_change < 0 ? 'text-blue-700 dark:text-blue-300' : 'text-zinc-400') }}">
                                Reserved {{ $movement->reserved_change > 0 ? '+' : '' }}{{ $movement->reserved_change }}
                            </span>
                        </div>
                    </div>
                @empty
                    <div class="p-6"><x-empty-state icon="archive-box" title="No movements yet" description="Stock receipts and adjustments will be logged here." /></div>
                @endforelse
            </div>
        </x-card>
    @endif

    <flux:modal name="stock-movement" class="md:w-[480px]">
        <form wire:submit="saveMovement" class="space-y-4">
            <div>
                <flux:heading size="lg">
                    @switch($movementType)
                        @case('receipt') Receive stock @break
                        @case('transfer') Transfer stock @break
                        @case('adjustment') Adjust stock @break
                        @case('damage') Write off damaged stock @break
                        @case('return') Accept returned stock @break
                    @endswitch
                </flux:heading>
                <flux:text class="mt-1">{{ $this->warehouse?->name }}</flux:text>
            </div>

            <flux:select wire:model.live="productId" label="Product" required>
                <flux:select.option value="">Choose a product</flux:select.option>
                @foreach ($this->products as $product)
                    <flux:select.option :value="$product->id">{{ $product->name }} ({{ $product->sku }})</flux:select.option>
                @endforeach
            </flux:select>

            @if ($movementType === 'transfer')
                <flux:select wire:model="toWarehouseId" label="Destination warehouse" required>
                    <flux:select.option value="">Choose a warehouse</flux:select.option>
                    @foreach ($this->warehouses->where('id', '!=', $warehouseId) as $warehouse)
                        <flux:select.option :value="$warehouse->id">{{ $warehouse->name }} — {{ $warehouse->city }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            @if ($movementType === 'adjustment')
                <flux:input wire:model="newQuantity" type="number" min="0" label="New counted quantity" required />
            @else
                <flux:input wire:model="quantity" type="number" min="1" label="Quantity" required />
            @endif

            <flux:textarea wire:model="movementNotes" label="Notes" rows="2" placeholder="Reason, supplier or reference" />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">Record movement</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="warehouse-form" class="md:w-[480px]">
        <form wire:submit="saveWarehouse" class="space-y-4">
            <flux:heading size="lg">Add warehouse</flux:heading>
            <div class="grid gap-3 sm:grid-cols-2">
                <flux:input wire:model="warehouseForm.name" label="Name" required />
                <flux:input wire:model="warehouseForm.code" label="Code" placeholder="JHB" required />
                <flux:input wire:model="warehouseForm.city" label="City" required />
                <flux:input wire:model="warehouseForm.phone" label="Phone" />
                <div class="sm:col-span-2"><flux:input wire:model="warehouseForm.address" label="Address" /></div>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">Add warehouse</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
