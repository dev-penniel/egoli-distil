<?php

use App\Models\Product;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Product catalogue')] class extends Component {
    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [
        'sku' => '',
        'name' => '',
        'category' => '',
        'unit' => 'bottle',
        'cost_price' => 0,
        'sell_price' => 0,
        'reorder_level' => 10,
        'description' => '',
        'is_active' => true,
    ];

    #[Computed]
    public function products()
    {
        return Product::query()
            ->withSum('stockLevels as on_hand', 'quantity')
            ->withSum('stockLevels as reserved', 'reserved_quantity')
            ->when($this->search !== '', function ($q) {
                $term = '%'.$this->search.'%';
                $q->where(fn ($inner) => $inner->where('name', 'like', $term)->orWhere('sku', 'like', $term)->orWhere('category', 'like', $term));
            })
            ->orderBy('name')
            ->get();
    }

    public function openCreate(): void
    {
        Gate::authorize('manage-catalog');

        $this->resetValidation();
        $this->editingId = null;
        $this->form = [
            'sku' => '',
            'name' => '',
            'category' => '',
            'unit' => 'bottle',
            'cost_price' => 0,
            'sell_price' => 0,
            'reorder_level' => 10,
            'description' => '',
            'is_active' => true,
        ];
        $this->showForm = true;
        Flux::modal('product-form')->show();
    }

    public function openEdit(int $productId): void
    {
        Gate::authorize('manage-catalog');

        $product = Product::findOrFail($productId);

        $this->resetValidation();
        $this->editingId = $product->id;
        $this->form = [
            'sku' => $product->sku,
            'name' => $product->name,
            'category' => $product->category ?? '',
            'unit' => $product->unit,
            'cost_price' => (float) $product->cost_price,
            'sell_price' => (float) $product->sell_price,
            'reorder_level' => $product->reorder_level,
            'description' => $product->description ?? '',
            'is_active' => $product->is_active,
        ];
        $this->showForm = true;
        Flux::modal('product-form')->show();
    }

    public function save(): void
    {
        Gate::authorize('manage-catalog');

        $validated = $this->validate([
            'form.sku' => ['required', 'string', 'max:50', Rule::unique('products', 'sku')->ignore($this->editingId)],
            'form.name' => ['required', 'string', 'max:255'],
            'form.category' => ['nullable', 'string', 'max:120'],
            'form.unit' => ['required', 'string', 'max:40'],
            'form.cost_price' => ['required', 'numeric', 'min:0'],
            'form.sell_price' => ['required', 'numeric', 'min:0'],
            'form.reorder_level' => ['required', 'integer', 'min:0', 'max:100000'],
            'form.description' => ['nullable', 'string', 'max:2000'],
            'form.is_active' => ['boolean'],
        ])['form'];

        $validated['sku'] = strtoupper($validated['sku']);

        if ($this->editingId) {
            Product::findOrFail($this->editingId)->update($validated);
            $message = 'Product updated.';
        } else {
            Product::create($validated);
            $message = 'Product created.';
        }

        Flux::modal('product-form')->close();
        Flux::toast(variant: 'success', text: $message);
    }
}; ?>

<div class="space-y-4">
    <x-page-header title="Product catalogue" description="Pricing, reorder levels, units and active status for every SKU.">
        <x-slot name="actions">
            <flux:button variant="primary" icon="plus" wire:click="openCreate">Add product</flux:button>
        </x-slot>
    </x-page-header>

    <x-card :padding="false">
        <div class="border-b border-zinc-200 p-4 dark:border-zinc-700">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Search product, SKU or category" class="max-w-md" />
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="border-b border-zinc-200 bg-zinc-50 text-left text-[11px] uppercase tracking-wide text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800/50 dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-2 font-semibold">Product</th>
                        <th class="px-3 py-2 text-right font-semibold">Cost</th>
                        <th class="px-3 py-2 text-right font-semibold">Sell</th>
                        <th class="px-3 py-2 text-right font-semibold">On hand</th>
                        <th class="px-3 py-2 text-right font-semibold">Reorder</th>
                        <th class="px-3 py-2 font-semibold">Status</th>
                        <th class="px-4 py-2 text-right font-semibold">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @forelse ($this->products as $product)
                        <tr>
                            <td class="px-4 py-3">
                                <p class="font-medium text-zinc-900 dark:text-white">{{ $product->name }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $product->sku }}{{ $product->category ? ' · '.$product->category : '' }} · per {{ $product->unit }}</p>
                            </td>
                            <td class="px-3 py-3 text-right text-zinc-600 dark:text-zinc-300">R {{ number_format($product->cost_price, 2) }}</td>
                            <td class="px-3 py-3 text-right font-medium text-zinc-900 dark:text-white">R {{ number_format($product->sell_price, 2) }}</td>
                            <td class="px-3 py-3 text-right text-zinc-600 dark:text-zinc-300">{{ (int) ($product->on_hand ?? 0) - (int) ($product->reserved ?? 0) }}</td>
                            <td class="px-3 py-3 text-right text-zinc-500 dark:text-zinc-400">{{ $product->reorder_level }}</td>
                            <td class="px-3 py-3">
                                <x-status-badge :status="$product->is_active ? 'completed' : 'cancelled'" :label="$product->is_active ? 'Active' : 'Inactive'" />
                            </td>
                            <td class="px-4 py-3 text-right">
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openEdit({{ $product->id }})" />
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">No products found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>

    <flux:modal name="product-form" class="md:w-[560px]">
        <form wire:submit="save" class="space-y-4">
            <div>
                <flux:heading size="lg">{{ $editingId ? 'Edit product' : 'Add product' }}</flux:heading>
                <flux:text class="mt-1">Pricing here is used for new order lines and invoices.</flux:text>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.name" label="Product name" required />
                <flux:input wire:model="form.sku" label="SKU" required />
                <flux:input wire:model="form.category" label="Category" />
                <flux:input wire:model="form.unit" label="Unit" required />
                <flux:input wire:model="form.cost_price" type="number" step="0.01" min="0" label="Cost price (R)" required />
                <flux:input wire:model="form.sell_price" type="number" step="0.01" min="0" label="Selling price (R)" required />
                <flux:input wire:model="form.reorder_level" type="number" min="0" label="Reorder level" required />
                <div class="flex items-end pb-1">
                    <flux:checkbox wire:model="form.is_active" label="Active product" />
                </div>
            </div>
            <flux:textarea wire:model="form.description" label="Description" rows="3" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">{{ $editingId ? 'Save product' : 'Create product' }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
