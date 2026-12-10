<?php

use App\Models\Order;
use App\Services\OrderService;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Order approvals')] class extends Component {
    public ?int $selectedOrderId = null;

    public string $approvalNotes = '';

    public string $rejectReason = '';

    #[Computed]
    public function orders()
    {
        return Order::query()
            ->where('status', Order::PENDING_APPROVAL)
            ->with(['client', 'user', 'warehouse', 'items'])
            ->oldest('placed_at')
            ->get();
    }

    private function selected(): Order
    {
        Gate::authorize('approve-orders');

        return Order::where('status', Order::PENDING_APPROVAL)->findOrFail($this->selectedOrderId);
    }

    public function openApprove(int $orderId): void
    {
        Gate::authorize('approve-orders');

        $this->selectedOrderId = $orderId;
        $this->approvalNotes = '';
        $this->resetValidation();
        Flux::modal('approve-exception')->show();
    }

    public function approve(OrderService $service): void
    {
        $order = $this->selected();

        $service->approve($order, auth()->user(), $this->approvalNotes ?: null);

        Flux::modal('approve-exception')->close();
        Flux::toast(variant: 'success', text: "{$order->reference} approved.");
    }

    public function openReject(int $orderId): void
    {
        Gate::authorize('approve-orders');

        $this->selectedOrderId = $orderId;
        $this->rejectReason = '';
        $this->resetValidation();
        Flux::modal('reject-exception')->show();
    }

    public function reject(OrderService $service): void
    {
        $order = $this->selected();

        $this->validate(['rejectReason' => ['required', 'string', 'min:3', 'max:1000']]);

        $service->reject($order, auth()->user(), $this->rejectReason);

        Flux::modal('reject-exception')->close();
        Flux::toast(variant: 'success', text: "{$order->reference} rejected.");
    }
}; ?>

<div class="space-y-4">
    <x-page-header title="Order approvals" description="Stock availability is validated on submission. Only business-rule exceptions land in this queue.">
        <x-slot name="actions">
            <flux:button icon="arrow-left" :href="route('orders.index')" wire:navigate>All orders</flux:button>
        </x-slot>
    </x-page-header>

    @if ($this->orders->isEmpty())
        <x-empty-state icon="check-badge" title="No approvals waiting" description="Every submitted order currently meets the auto-approval rules." />
    @else
        <div class="space-y-3">
            @foreach ($this->orders as $order)
                <x-card>
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('orders.show', $order) }}" wire:navigate class="text-sm font-semibold text-zinc-900 hover:text-blue-700 dark:text-white dark:hover:text-blue-300">{{ $order->reference }}</a>
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">Exception</span>
                                <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-[10px] font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ $order->channelLabel() }}</span>
                            </div>
                            <p class="mt-1 text-sm text-zinc-700 dark:text-zinc-300">{{ $order->client->name }} · {{ $order->user->name }} · {{ $order->warehouse->name }}</p>
                            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">Submitted {{ $order->placed_at?->diffForHumans() }} · {{ $order->items->sum('quantity') }} units</p>
                            <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">{{ $order->exception_reason }}</p>
                        </div>

                        <div class="flex shrink-0 flex-col gap-2 sm:flex-row sm:items-center">
                            <div class="text-left sm:text-right">
                                <p class="text-lg font-semibold text-zinc-900 dark:text-white">R {{ number_format($order->total, 2) }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">incl. {{ number_format($order->discount_total, 2) }} discount</p>
                            </div>
                            <div class="flex gap-2">
                                <flux:button size="sm" variant="primary" icon="check" wire:click="openApprove({{ $order->id }})">Approve</flux:button>
                                <flux:button size="sm" variant="danger" icon="x-mark" wire:click="openReject({{ $order->id }})">Reject</flux:button>
                            </div>
                        </div>
                    </div>
                </x-card>
            @endforeach
        </div>
    @endif

    <flux:modal name="approve-exception" class="md:w-96">
        <form wire:submit="approve" class="space-y-4">
            <div>
                <flux:heading size="lg">Approve exception order</flux:heading>
                <flux:text class="mt-1">This overrides the auto-approval rules. Stock remains reserved for the order.</flux:text>
            </div>
            <flux:textarea wire:model="approvalNotes" label="Approval notes" rows="3" placeholder="Why is this exception acceptable?" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">Approve order</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="reject-exception" class="md:w-96">
        <form wire:submit="reject" class="space-y-4">
            <div>
                <flux:heading size="lg">Reject exception order</flux:heading>
                <flux:text class="mt-1">Reserved stock will be released immediately.</flux:text>
            </div>
            <flux:textarea wire:model="rejectReason" label="Reason for rejection" rows="3" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="danger" type="submit">Reject order</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
