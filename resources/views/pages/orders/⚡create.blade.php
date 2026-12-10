<?php

use App\Models\Client as ClientModel;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OrderService;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('New order')] class extends Component {
    public ?int $clientId = null;

    public ?int $warehouseId = null;

    public string $channel = 'internal';

    public string $notes = '';

    /** @var array<int, array{product_id: int|string|null, quantity: int|string, discount_percent: float|string}> */
    public array $items = [
        ['product_id' => null, 'quantity' => 1, 'discount_percent' => 0],
    ];

    public function mount(): void
    {
        $user = auth()->user();

        if ($user->isRole(User::ROLE_DISTRIBUTION_SALES)) {
            $this->channel = 'distribution';
        }

        $requestedClient = (int) request()->query('client');

        if ($requestedClient > 0 && ClientModel::query()->visibleTo($user)->whereKey($requestedClient)->exists()) {
            $this->clientId = $requestedClient;
        }

        $this->warehouseId = Warehouse::active()->orderBy('name')->value('id');
    }

    #[Computed]
    public function clients()
    {
        return ClientModel::query()
            ->visibleTo(auth()->user())
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function warehouses()
    {
        return Warehouse::active()->orderBy('name')->get();
    }

    #[Computed]
    public function products()
    {
        return Product::active()->orderBy('name')->get();
    }

    #[Computed]
    public function productMap()
    {
        return $this->products->keyBy('id');
    }

    #[Computed]
    public function stockMap()
    {
        if (! $this->warehouseId) {
            return collect();
        }

        return StockLevel::query()
            ->where('warehouse_id', $this->warehouseId)
            ->get()
            ->keyBy('product_id');
    }

    public function availableStock(int|string|null $productId): ?int
    {
        if (! $productId) {
            return null;
        }

        $level = $this->stockMap->get((int) $productId);

        return $level ? $level->available() : 0;
    }

    public function unitPrice(int|string|null $productId): float
    {
        if (! $productId) {
            return 0.0;
        }

        return (float) ($this->productMap->get((int) $productId)?->sell_price ?? 0);
    }

    #[Computed]
    public function totals(): array
    {
        $subtotal = 0.0;
        $discount = 0.0;

        foreach ($this->items as $item) {
            $price = $this->unitPrice($item['product_id'] ?? null);
            $quantity = max(0, (int) ($item['quantity'] ?? 0));
            $gross = $price * $quantity;
            $lineDiscount = $gross * (max(0, min(100, (float) ($item['discount_percent'] ?? 0))) / 100);

            $subtotal += $gross;
            $discount += $lineDiscount;
        }

        $tax = round(($subtotal - $discount) * \App\Services\OrderService::VAT_RATE, 2);

        return [
            'subtotal' => round($subtotal, 2),
            'discount' => round($discount, 2),
            'tax' => $tax,
            'total' => round($subtotal - $discount + $tax, 2),
        ];
    }

    public function addLine(): void
    {
        $this->items[] = ['product_id' => null, 'quantity' => 1, 'discount_percent' => 0];
    }

    public function removeLine(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);

        if ($this->items === []) {
            $this->addLine();
        }
    }

    public function submit(OrderService $orders): void
    {
        Gate::authorize('create-orders');

        $validated = $this->validate([
            'clientId' => ['required', 'integer', 'exists:clients,id'],
            'warehouseId' => ['required', 'integer', 'exists:warehouses,id'],
            'channel' => ['required', 'in:internal,distribution'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.discount_percent' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        $user = auth()->user();
        $client = ClientModel::query()->visibleTo($user)->findOrFail($validated['clientId']);
        $warehouse = Warehouse::active()->findOrFail($validated['warehouseId']);

        if ($user->isRole(User::ROLE_DISTRIBUTION_SALES)) {
            $validated['channel'] = 'distribution';
        }

        $order = $orders->place(
            $client,
            $warehouse,
            $validated['items'],
            $user,
            $validated['notes'] ?: null,
            $validated['channel'],
        );

        Flux::toast(
            variant: $order->status === \App\Models\Order::PENDING_APPROVAL ? 'warning' : 'success',
            text: $order->status === \App\Models\Order::PENDING_APPROVAL
                ? "{$order->reference} submitted for management approval."
                : "{$order->reference} approved and stock reserved.",
        );

        $this->redirectRoute('orders.show', ['order' => $order->id]);
    }
}; ?>

<div class="space-y-4">
    <x-page-header title="New order" description="Build an order, validate stock and route it through the central workflow.">
        <x-slot name="actions">
            <flux:button icon="arrow-left" :href="route('orders.index')" wire:navigate>Back to orders</flux:button>
        </x-slot>
    </x-page-header>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <x-card title="Order lines" description="Pricing and availability are checked against the selected warehouse">
                <x-slot name="actions">
                    <flux:button size="sm" variant="ghost" icon="plus" wire:click="addLine">Add line</flux:button>
                </x-slot>

                <div class="space-y-4">
                    @foreach ($items as $index => $item)
                        <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700" wire:key="line-{{ $index }}">
                            <div class="grid gap-3 sm:grid-cols-12">
                                <div class="sm:col-span-6">
                                    <flux:select wire:model.live="items.{{ $index }}.product_id" label="Product">
                                        <flux:select.option value="">Choose a product</flux:select.option>
                                        @foreach ($this->products as $product)
                                            <flux:select.option :value="$product->id">{{ $product->name }} · R{{ number_format($product->sell_price, 2) }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                    @if ($item['product_id'])
                                        @php $available = $this->availableStock($item['product_id']); @endphp
                                        <p class="mt-1 text-xs {{ $available < (int) $item['quantity'] ? 'text-red-600 dark:text-red-400' : 'text-zinc-500 dark:text-zinc-400' }}">
                                            {{ $available }} available at selected warehouse
                                        </p>
                                    @endif
                                </div>
                                <div class="sm:col-span-2">
                                    <flux:input wire:model.live="items.{{ $index }}.quantity" type="number" min="1" label="Qty" />
                                </div>
                                <div class="sm:col-span-2">
                                    <flux:input wire:model.live="items.{{ $index }}.discount_percent" type="number" min="0" max="100" step="0.5" label="Disc %" />
                                </div>
                                <div class="flex items-end justify-between gap-2 sm:col-span-2">
                                    <div class="text-right">
                                        <p class="text-[11px] uppercase tracking-wide text-zinc-400">Line</p>
                                        <p class="text-sm font-semibold text-zinc-900 dark:text-white">
                                            R {{ number_format($this->unitPrice($item['product_id']) * max(0, (int) $item['quantity']) * (1 - (float) $item['discount_percent'] / 100), 2) }}
                                        </p>
                                    </div>
                                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeLine({{ $index }})" />
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                @error('items')
                    <p class="mt-3 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
                @error('items.*')
                    <p class="mt-3 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </x-card>

            <x-card title="Notes" description="Delivery instructions or client requests">
                <flux:textarea wire:model="notes" rows="3" placeholder="Optional notes for the warehouse and client" />
            </x-card>
        </div>

        <div class="space-y-4">
            <x-card title="Order details">
                <div class="space-y-4">
                    <flux:select wire:model.live="clientId" label="Client" required>
                        <flux:select.option value="">Choose a client</flux:select.option>
                        @foreach ($this->clients as $client)
                            <flux:select.option :value="$client->id">{{ $client->name }} ({{ $client->code }})</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:select wire:model.live="warehouseId" label="Fulfilment warehouse" required>
                        @foreach ($this->warehouses as $warehouse)
                            <flux:select.option :value="$warehouse->id">{{ $warehouse->name }} — {{ $warehouse->city }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    @if (auth()->user()->isManager())
                        <flux:select wire:model="channel" label="Sales channel">
                            <flux:select.option value="internal">Internal sales</flux:select.option>
                            <flux:select.option value="distribution">Distribution</flux:select.option>
                        </flux:select>
                    @else
                        <div>
                            <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Sales channel</p>
                            <p class="mt-1 text-sm font-medium text-zinc-900 dark:text-white">{{ auth()->user()->roleLabel() }}</p>
                        </div>
                    @endif
                </div>
            </x-card>

            <x-card title="Totals">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-zinc-500 dark:text-zinc-400">Subtotal</dt><dd class="font-medium text-zinc-900 dark:text-white">R {{ number_format($this->totals['subtotal'], 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-zinc-500 dark:text-zinc-400">Discount</dt><dd class="font-medium text-amber-700 dark:text-amber-300">- R {{ number_format($this->totals['discount'], 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-zinc-500 dark:text-zinc-400">VAT (15%)</dt><dd class="font-medium text-zinc-900 dark:text-white">R {{ number_format($this->totals['tax'], 2) }}</dd></div>
                    <div class="flex justify-between border-t border-zinc-200 pt-2 dark:border-zinc-700">
                        <dt class="font-semibold text-zinc-900 dark:text-white">Total</dt>
                        <dd class="text-lg font-semibold text-zinc-900 dark:text-white">R {{ number_format($this->totals['total'], 2) }}</dd>
                    </div>
                </dl>

                <div class="mt-4 rounded-lg bg-blue-50 p-3 text-xs text-blue-800 dark:bg-blue-500/10 dark:text-blue-300">
                    Orders within R{{ number_format(\App\Services\OrderService::AUTO_APPROVAL_LIMIT, 0) }}, with discounts up to 10% and within the client's credit limit are approved automatically. Everything else is sent to management.
                </div>

                <flux:button variant="primary" class="mt-4 w-full" type="button" wire:click="submit" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="submit">Submit order</span>
                    <span wire:loading wire:target="submit">Validating stock…</span>
                </flux:button>
            </x-card>
        </div>
    </div>
</div>
