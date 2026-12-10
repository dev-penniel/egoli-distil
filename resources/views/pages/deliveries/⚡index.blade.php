<?php

use App\Models\Courier;
use App\Models\Delivery;
use App\Models\Order;
use App\Services\OrderService;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Deliveries')] class extends Component {
    use WithFileUploads;

    public string $status = '';

    public string $search = '';

    public ?int $selectedDeliveryId = null;

    public ?int $courierId = null;

    public string $scheduledDate = '';

    public string $trackingNote = '';

    public string $receivedBy = '';

    public string $podNotes = '';

    public $proof = null;

    public bool $showCourierForm = false;

    /** @var array<string, mixed> */
    public array $courierForm = ['name' => '', 'phone' => '', 'vehicle' => '', 'is_active' => true];

    #[Computed]
    public function deliveries()
    {
        $query = Delivery::query()->with(['order.client', 'order.user', 'order.warehouse', 'courier']);

        if (auth()->user()->isSalesRep()) {
            $query->whereHas('order', fn ($q) => $q->where('user_id', auth()->id()));
        }

        return $query
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->search !== '', function ($q) {
                $term = '%'.$this->search.'%';
                $q->where(fn ($inner) => $inner
                    ->whereHas('order', fn ($o) => $o->where('reference', 'like', $term))
                    ->orWhereHas('order.client', fn ($c) => $c->where('name', 'like', $term))
                    ->orWhereHas('courier', fn ($c) => $c->where('name', 'like', $term)));
            })
            ->latest()
            ->get();
    }

    #[Computed]
    public function couriers()
    {
        return Courier::where('is_active', true)->orderBy('name')->get();
    }

    #[Computed]
    public function summary(): array
    {
        $base = Delivery::query();

        if (auth()->user()->isSalesRep()) {
            $base->whereHas('order', fn ($q) => $q->where('user_id', auth()->id()));
        }

        return [
            'in_transit' => (clone $base)->where('status', Delivery::DISPATCHED)->count(),
            'pending' => (clone $base)->whereIn('status', [Delivery::PENDING, Delivery::ASSIGNED])->count(),
            'delivered' => (clone $base)->where('status', Delivery::DELIVERED)->where('delivered_at', '>=', now()->startOfMonth())->count(),
            'failed' => (clone $base)->where('status', Delivery::FAILED)->count(),
        ];
    }

    private function selected(): Delivery
    {
        Gate::authorize('manage-deliveries');

        return Delivery::with('order')->findOrFail($this->selectedDeliveryId);
    }

    public function openAssign(int $deliveryId): void
    {
        Gate::authorize('manage-deliveries');

        $delivery = Delivery::findOrFail($deliveryId);
        $this->selectedDeliveryId = $delivery->id;
        $this->courierId = $delivery->courier_id;
        $this->scheduledDate = $delivery->scheduled_date?->toDateString() ?? now()->toDateString();
        $this->trackingNote = $delivery->tracking_note ?? '';
        $this->resetValidation();
        Flux::modal('assign-delivery')->show();
    }

    public function assign(): void
    {
        $delivery = $this->selected();

        $validated = $this->validate([
            'courierId' => ['required', 'integer', 'exists:couriers,id'],
            'scheduledDate' => ['required', 'date'],
            'trackingNote' => ['nullable', 'string', 'max:255'],
        ]);

        $delivery->update([
            'courier_id' => $validated['courierId'],
            'scheduled_date' => $validated['scheduledDate'],
            'tracking_note' => $validated['trackingNote'] ?: null,
            'status' => $delivery->status === Delivery::PENDING ? Delivery::ASSIGNED : $delivery->status,
        ]);

        Flux::modal('assign-delivery')->close();
        Flux::toast(variant: 'success', text: 'Courier assigned.');
    }

    public function openPod(int $deliveryId): void
    {
        Gate::authorize('manage-deliveries');

        $this->selectedDeliveryId = $deliveryId;
        $this->receivedBy = '';
        $this->podNotes = '';
        $this->proof = null;
        $this->resetValidation();
        Flux::modal('delivery-pod')->show();
    }

    public function markDelivered(OrderService $orders): void
    {
        $delivery = $this->selected();
        $order = $delivery->order;

        $this->validate([
            'receivedBy' => ['required', 'string', 'max:255'],
            'podNotes' => ['nullable', 'string', 'max:1000'],
            'proof' => ['nullable', 'image', 'max:5120'],
        ]);

        if ($order->status !== Order::DISPATCHED) {
            Flux::modal('delivery-pod')->close();
            Flux::toast(variant: 'danger', text: 'This order must be dispatched before delivery can be confirmed.');
            return;
        }

        $path = $this->proof?->store('pod', 'public');

        $orders->markDelivered($order, auth()->user(), $this->receivedBy, $this->podNotes ?: null, $path);

        Flux::modal('delivery-pod')->close();
        Flux::toast(variant: 'success', text: 'Delivery confirmed with proof of delivery.');
    }

    public function openCourierForm(): void
    {
        Gate::authorize('manage-deliveries');

        $this->resetValidation();
        $this->courierForm = ['name' => '', 'phone' => '', 'vehicle' => '', 'is_active' => true];
        $this->showCourierForm = true;
        Flux::modal('courier-form')->show();
    }

    public function saveCourier(): void
    {
        Gate::authorize('manage-deliveries');

        $validated = $this->validate([
            'courierForm.name' => ['required', 'string', 'max:255'],
            'courierForm.phone' => ['nullable', 'string', 'max:50'],
            'courierForm.vehicle' => ['nullable', 'string', 'max:120'],
            'courierForm.is_active' => ['boolean'],
        ])['courierForm'];

        Courier::create($validated);

        Flux::modal('courier-form')->close();
        Flux::toast(variant: 'success', text: 'Courier added.');
    }
}; ?>

<div class="space-y-4">
    <x-page-header title="Deliveries" description="Assign couriers, track dispatch and capture proof of delivery.">
        <x-slot name="actions">
            @can('manage-deliveries')
                <flux:button icon="user-plus" wire:click="openCourierForm">Add courier</flux:button>
            @endcan
        </x-slot>
    </x-page-header>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat-card label="In transit" :value="number_format($this->summary['in_transit'])" icon="truck" :tone="$this->summary['in_transit'] > 0 ? 'amber' : 'zinc'" />
        <x-stat-card label="Awaiting dispatch" :value="number_format($this->summary['pending'])" icon="clock" tone="blue" />
        <x-stat-card label="Delivered this month" :value="number_format($this->summary['delivered'])" icon="check-badge" tone="green" />
        <x-stat-card label="Failed" :value="number_format($this->summary['failed'])" icon="exclamation-triangle" :tone="$this->summary['failed'] > 0 ? 'red' : 'zinc'" />
    </div>

    <x-card :padding="false">
        <div class="grid gap-3 border-b border-zinc-200 p-4 sm:grid-cols-2 dark:border-zinc-700">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Search order, client or courier" />
            <flux:select wire:model.live="status" placeholder="All statuses">
                <flux:select.option value="">All statuses</flux:select.option>
                @foreach (\App\Models\Delivery::STATUSES as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @forelse ($this->deliveries as $delivery)
                <div class="p-4">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $delivery->order->reference }}</span>
                                <x-status-badge :status="$delivery->status" />
                                @if ($delivery->order->status === \App\Models\Order::DISPATCHED)
                                    <span class="text-[11px] font-medium text-amber-700 dark:text-amber-300">Order in transit</span>
                                @endif
                            </div>
                            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">{{ $delivery->order->client->name }}</p>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $delivery->order->warehouse->name }}
                                @if ($delivery->courier) · {{ $delivery->courier->name }} @else · No courier @endif
                                @if ($delivery->scheduled_date) · Scheduled {{ $delivery->scheduled_date->format('d M Y') }} @endif
                            </p>
                            @if ($delivery->tracking_note)
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Tracking: {{ $delivery->tracking_note }}</p>
                            @endif
                            @if ($delivery->received_by)
                                <p class="mt-1 text-xs text-green-700 dark:text-green-300">Signed for by {{ $delivery->received_by }} on {{ $delivery->delivered_at?->format('d M Y H:i') }}</p>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('orders.show', $delivery->order) }}" wire:navigate class="text-xs font-medium text-blue-700 hover:underline dark:text-blue-300">Order</a>
                            @if ($delivery->proof_path)
                                <a href="{{ Storage::disk('public')->url($delivery->proof_path) }}" target="_blank" class="text-xs font-medium text-blue-700 hover:underline dark:text-blue-300">Proof</a>
                            @endif
                            @can('manage-deliveries')
                                <flux:button size="sm" icon="user" wire:click="openAssign({{ $delivery->id }})">Assign</flux:button>
                                @if ($delivery->status === \App\Models\Delivery::DISPATCHED)
                                    <flux:button size="sm" variant="primary" icon="check-badge" wire:click="openPod({{ $delivery->id }})">Confirm delivery</flux:button>
                                @endif
                            @endcan
                        </div>
                    </div>
                </div>
            @empty
                <div class="p-6"><x-empty-state icon="truck" title="No deliveries" description="Packed orders will create deliveries once they reach the warehouse dispatch stage." /></div>
            @endforelse
        </div>
    </x-card>

    <flux:modal name="assign-delivery" class="md:w-[460px]">
        <form wire:submit="assign" class="space-y-4">
            <div>
                <flux:heading size="lg">Assign courier</flux:heading>
                <flux:text class="mt-1">Set the courier and planned delivery date.</flux:text>
            </div>
            <flux:select wire:model="courierId" label="Courier" required>
                <flux:select.option value="">Choose a courier</flux:select.option>
                @foreach ($this->couriers as $courier)
                    <flux:select.option :value="$courier->id">{{ $courier->name }}{{ $courier->vehicle ? ' · '.$courier->vehicle : '' }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="scheduledDate" type="date" label="Scheduled delivery date" required />
            <flux:input wire:model="trackingNote" label="Tracking note" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">Save assignment</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="delivery-pod" class="md:w-[460px]">
        <form wire:submit="markDelivered" class="space-y-4">
            <div>
                <flux:heading size="lg">Confirm delivery</flux:heading>
                <flux:text class="mt-1">Capture proof of delivery and close the order.</flux:text>
            </div>
            <flux:input wire:model="receivedBy" label="Received by" required />
            <flux:textarea wire:model="podNotes" label="Delivery notes" rows="2" />
            <div>
                <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Photo of delivery note</label>
                <input type="file" wire:model="proof" accept="image/*" class="block w-full text-sm text-zinc-500 file:mr-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-sm file:font-medium dark:file:bg-zinc-800 dark:file:text-zinc-200" />
                @error('proof')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">Confirm delivery</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="courier-form" class="md:w-[420px]">
        <form wire:submit="saveCourier" class="space-y-4">
            <flux:heading size="lg">Add courier</flux:heading>
            <flux:input wire:model="courierForm.name" label="Name" required />
            <flux:input wire:model="courierForm.phone" label="Phone" />
            <flux:input wire:model="courierForm.vehicle" label="Vehicle / description" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">Add courier</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
