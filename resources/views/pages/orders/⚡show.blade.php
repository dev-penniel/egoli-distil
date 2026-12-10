<?php

use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\OrderService;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Order')] class extends Component {
    use WithFileUploads;

    public Order $order;

    public string $approvalNotes = '';

    public string $rejectReason = '';

    public string $cancelReason = '';

    public ?int $courierId = null;

    public string $trackingNote = '';

    public string $receivedBy = '';

    public string $podNotes = '';

    public $proof = null;

    public function mount(Order $order): void
    {
        $user = auth()->user();

        if ($user->isSalesRep() && $order->user_id !== $user->id) {
            abort(403);
        }

        $this->order = $order->load(['client.rep', 'user', 'warehouse', 'items', 'invoice.payments', 'delivery.courier', 'approvedBy']);
        $this->courierId = $this->order->delivery?->courier_id;
    }

    #[Computed]
    public function couriers()
    {
        return Courier::where('is_active', true)->orderBy('name')->get();
    }

    private function refreshOrder(): void
    {
        $this->order->refresh()->load(['client.rep', 'user', 'warehouse', 'items', 'invoice.payments', 'delivery.courier', 'approvedBy']);
    }

    public function openApprove(): void
    {
        Gate::authorize('approve-orders');
        $this->resetValidation();
        Flux::modal('approve-order')->show();
    }

    public function approve(OrderService $service): void
    {
        Gate::authorize('approve-orders');

        $service->approve($this->order, auth()->user(), $this->approvalNotes ?: null);
        $this->refreshOrder();

        Flux::modal('approve-order')->close();
        Flux::toast(variant: 'success', text: 'Order approved.');
    }

    public function openReject(): void
    {
        Gate::authorize('approve-orders');
        $this->resetValidation();
        $this->rejectReason = '';
        Flux::modal('reject-order')->show();
    }

    public function reject(OrderService $service): void
    {
        Gate::authorize('approve-orders');

        $this->validate(['rejectReason' => ['required', 'string', 'min:3', 'max:1000']]);

        $service->reject($this->order, auth()->user(), $this->rejectReason);
        $this->refreshOrder();

        Flux::modal('reject-order')->close();
        Flux::toast(variant: 'success', text: 'Order rejected and stock released.');
    }

    public function openCancel(): void
    {
        $user = auth()->user();

        if ($user->isSalesRep() && $this->order->user_id !== $user->id) {
            abort(403);
        }

        $this->resetValidation();
        $this->cancelReason = '';
        Flux::modal('cancel-order')->show();
    }

    public function cancel(OrderService $service): void
    {
        $user = auth()->user();

        if ($user->isSalesRep() && $this->order->user_id !== $user->id) {
            abort(403);
        }

        $this->validate(['cancelReason' => ['required', 'string', 'min:3', 'max:1000']]);

        $service->cancel($this->order, $user, $this->cancelReason);
        $this->refreshOrder();

        Flux::modal('cancel-order')->close();
        Flux::toast(variant: 'success', text: 'Order cancelled and reservation released.');
    }

    public function generateInvoice(InvoiceService $service): void
    {
        Gate::authorize('manage-invoices');

        $invoice = $service->generate($this->order, auth()->user());

        Flux::toast(variant: 'success', text: "Invoice {$invoice->number} generated.");
        $this->redirectRoute('invoices.show', ['invoice' => $invoice->id]);
    }

    public function startPicking(OrderService $service): void
    {
        Gate::authorize('fulfil-orders');

        $service->startPicking($this->order, auth()->user());
        $this->refreshOrder();
        Flux::toast(variant: 'success', text: 'Picking started.');
    }

    public function markPacked(OrderService $service): void
    {
        Gate::authorize('fulfil-orders');

        $service->markPacked($this->order, auth()->user());
        $this->refreshOrder();
        Flux::toast(variant: 'success', text: 'Order packed and ready for dispatch.');
    }

    public function openDispatch(): void
    {
        Gate::authorize('fulfil-orders');

        $this->resetValidation();
        $this->courierId = $this->order->delivery?->courier_id;
        $this->trackingNote = $this->order->delivery?->tracking_note ?? '';
        Flux::modal('dispatch-order')->show();
    }

    public function dispatchOrder(OrderService $service): void
    {
        Gate::authorize('fulfil-orders');

        $this->validate([
            'courierId' => ['required', 'integer', 'exists:couriers,id'],
            'trackingNote' => ['nullable', 'string', 'max:255'],
        ]);

        $service->dispatch($this->order, auth()->user(), $this->courierId, $this->trackingNote ?: null);
        $this->refreshOrder();

        Flux::modal('dispatch-order')->close();
        Flux::toast(variant: 'success', text: 'Order dispatched. Stock has been deducted.');
    }

    public function openPod(): void
    {
        Gate::authorize('fulfil-orders');

        $this->resetValidation();
        $this->receivedBy = '';
        $this->podNotes = '';
        $this->proof = null;
        Flux::modal('pod-order')->show();
    }

    public function markDelivered(OrderService $service): void
    {
        Gate::authorize('fulfil-orders');

        $this->validate([
            'receivedBy' => ['required', 'string', 'max:255'],
            'podNotes' => ['nullable', 'string', 'max:1000'],
            'proof' => ['nullable', 'image', 'max:5120'],
        ]);

        $path = $this->proof?->store('pod', 'public');

        $service->markDelivered($this->order, auth()->user(), $this->receivedBy, $this->podNotes ?: null, $path);
        $this->refreshOrder();

        Flux::modal('pod-order')->close();
        Flux::toast(variant: 'success', text: 'Proof of delivery captured.');
    }
}; ?>

<div class="space-y-4">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-semibold tracking-tight text-zinc-900 dark:text-white">{{ $order->reference }}</h1>
                <x-status-badge :status="$order->status" />
                <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-[10px] font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ $order->channelLabel() }}</span>
            </div>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                Placed {{ $order->placed_at?->format('d M Y H:i') }} by {{ $order->user->name }} for
                <a href="{{ route('clients.show', $order->client) }}" wire:navigate class="font-medium text-blue-700 hover:underline dark:text-blue-300">{{ $order->client->name }}</a>
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button size="sm" icon="arrow-left" :href="route('orders.index')" wire:navigate>Orders</flux:button>

            @if ($order->status === \App\Models\Order::PENDING_APPROVAL && auth()->user()->can('approve-orders'))
                <flux:button size="sm" variant="primary" icon="check" wire:click="openApprove">Approve</flux:button>
                <flux:button size="sm" variant="danger" icon="x-mark" wire:click="openReject">Reject</flux:button>
            @endif

            @if ($order->status === \App\Models\Order::APPROVED && auth()->user()->can('manage-invoices'))
                <flux:button size="sm" variant="primary" icon="document-currency-dollar" wire:click="generateInvoice">Generate invoice</flux:button>
            @endif

            @if ($order->invoice)
                <flux:button size="sm" icon="banknotes" :href="route('invoices.show', $order->invoice)" wire:navigate>Invoice {{ $order->invoice->number }}</flux:button>
            @endif

            @if ($order->isCancellable() && (auth()->user()->can('approve-orders') || $order->user_id === auth()->id()))
                <flux:button size="sm" variant="ghost" icon="x-circle" wire:click="openCancel">Cancel order</flux:button>
            @endif
        </div>
    </div>

    @if ($order->status === \App\Models\Order::PENDING_APPROVAL)
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
            <p class="font-semibold">Management approval required</p>
            <p class="mt-1">{{ $order->exception_reason }}</p>
        </div>
    @elseif ($order->status === \App\Models\Order::REJECTED)
        <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200">
            <p class="font-semibold">Order rejected</p>
            <p class="mt-1">{{ $order->approval_notes }}</p>
        </div>
    @endif

    @if ($order->exception_reason && $order->status !== \App\Models\Order::PENDING_APPROVAL)
        <div class="rounded-xl border border-zinc-200 bg-zinc-50 p-3 text-xs text-zinc-600 dark:border-zinc-700 dark:bg-zinc-800/60 dark:text-zinc-300">
            Approval exception recorded: {{ $order->exception_reason }}
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <x-card title="Order lines" :description="$order->items->count().' product line(s)'" :padding="false">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b border-zinc-200 bg-zinc-50 text-left text-[11px] uppercase tracking-wide text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800/50 dark:text-zinc-400">
                            <tr>
                                <th class="px-4 py-2 font-semibold">Product</th>
                                <th class="px-3 py-2 text-right font-semibold">Qty</th>
                                <th class="px-3 py-2 text-right font-semibold">Price</th>
                                <th class="px-3 py-2 text-right font-semibold">Disc</th>
                                <th class="px-4 py-2 text-right font-semibold">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                            @foreach ($order->items as $item)
                                <tr>
                                    <td class="px-4 py-3">
                                        <p class="font-medium text-zinc-900 dark:text-white">{{ $item->product_name }}</p>
                                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $item->sku }}</p>
                                    </td>
                                    <td class="px-3 py-3 text-right text-zinc-700 dark:text-zinc-300">{{ $item->quantity }}</td>
                                    <td class="px-3 py-3 text-right text-zinc-700 dark:text-zinc-300">R {{ number_format($item->unit_price, 2) }}</td>
                                    <td class="px-3 py-3 text-right text-zinc-700 dark:text-zinc-300">{{ rtrim(rtrim(number_format($item->discount_percent, 2), '0'), '.') }}%</td>
                                    <td class="px-4 py-3 text-right font-medium text-zinc-900 dark:text-white">R {{ number_format($item->line_total, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="grid gap-4 border-t border-zinc-200 p-4 sm:grid-cols-2 dark:border-zinc-700">
                    <dl class="space-y-1 text-sm">
                        <div class="flex justify-between"><dt class="text-zinc-500 dark:text-zinc-400">Subtotal</dt><dd class="text-zinc-900 dark:text-white">R {{ number_format($order->subtotal, 2) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-zinc-500 dark:text-zinc-400">Discount</dt><dd class="text-amber-700 dark:text-amber-300">- R {{ number_format($order->discount_total, 2) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-zinc-500 dark:text-zinc-400">VAT (15%)</dt><dd class="text-zinc-900 dark:text-white">R {{ number_format($order->tax_total, 2) }}</dd></div>
                        <div class="flex justify-between border-t border-zinc-200 pt-1 dark:border-zinc-700"><dt class="font-semibold text-zinc-900 dark:text-white">Total</dt><dd class="text-lg font-semibold text-zinc-900 dark:text-white">R {{ number_format($order->total, 2) }}</dd></div>
                    </dl>
                    @if ($order->notes)
                        <div class="rounded-lg bg-zinc-50 p-3 text-sm text-zinc-600 dark:bg-zinc-800/60 dark:text-zinc-300">
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-zinc-400">Notes</p>
                            <p class="mt-1 whitespace-pre-line">{{ $order->notes }}</p>
                        </div>
                    @endif
                </div>
            </x-card>

            @can('fulfil-orders')
                <x-card title="Warehouse fulfilment" description="Progress this order through picking, packing and dispatch">
                    <div class="flex flex-wrap items-center gap-2">
                        @if (in_array($order->status, [\App\Models\Order::APPROVED, \App\Models\Order::INVOICED], true))
                            <flux:button size="sm" variant="primary" icon="clipboard-document-check" wire:click="startPicking">Start picking</flux:button>
                        @elseif ($order->status === \App\Models\Order::PICKING)
                            <flux:button size="sm" variant="primary" icon="archive-box-arrow-down" wire:click="markPacked">Mark packed</flux:button>
                        @elseif ($order->status === \App\Models\Order::PACKED)
                            <flux:button size="sm" variant="primary" icon="truck" wire:click="openDispatch">Dispatch order</flux:button>
                        @elseif ($order->status === \App\Models\Order::DISPATCHED)
                            <flux:button size="sm" variant="primary" icon="check-badge" wire:click="openPod">Capture proof of delivery</flux:button>
                        @else
                            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                                @if ($order->status === \App\Models\Order::DELIVERED)
                                    This order has been delivered and signed for.
                                @elseif ($order->status === \App\Models\Order::PENDING_APPROVAL)
                                    Warehouse action starts once the order is approved.
                                @else
                                    No warehouse action is available at this stage.
                                @endif
                            </p>
                        @endif
                    </div>

                    @if ($order->delivery)
                        <div class="mt-4 grid gap-3 rounded-lg border border-zinc-200 p-3 text-sm sm:grid-cols-2 dark:border-zinc-700">
                            <div>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">Courier</p>
                                <p class="font-medium text-zinc-900 dark:text-white">{{ $order->delivery->courier?->name ?? 'Not assigned' }}</p>
                            </div>
                            <div>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">Delivery status</p>
                                <p class="mt-1"><x-status-badge :status="$order->delivery->status" /></p>
                            </div>
                            @if ($order->delivery->tracking_note)
                                <div class="sm:col-span-2">
                                    <p class="text-xs text-zinc-500 dark:text-zinc-400">Tracking note</p>
                                    <p class="font-medium text-zinc-900 dark:text-white">{{ $order->delivery->tracking_note }}</p>
                                </div>
                            @endif
                            @if ($order->delivery->proof_path)
                                <div class="sm:col-span-2">
                                    <a href="{{ Storage::disk('public')->url($order->delivery->proof_path) }}" target="_blank" class="text-sm font-medium text-blue-700 hover:underline dark:text-blue-300">View proof of delivery</a>
                                </div>
                            @endif
                        </div>
                    @endif
                </x-card>
            @endcan

            <x-card title="Audit trail" description="Every status change is recorded">
                <ol class="space-y-3">
                    @forelse ($order->auditLogs as $log)
                        <li class="flex gap-3">
                            <span class="mt-1 flex size-2 shrink-0 rounded-full bg-blue-600"></span>
                            <div>
                                <p class="text-sm text-zinc-900 dark:text-white">{{ $log->description }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $log->created_at->format('d M Y H:i') }}{{ $log->user ? ' · '.$log->user->name : '' }}</p>
                            </div>
                        </li>
                    @empty
                        <li class="text-sm text-zinc-500 dark:text-zinc-400">No audit entries yet.</li>
                    @endforelse
                </ol>
            </x-card>
        </div>

        <div class="space-y-4">
            <x-card title="Client">
                <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $order->client->name }}</p>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $order->client->code }} · {{ $order->client->typeLabel() }}</p>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-2"><dt class="text-zinc-500 dark:text-zinc-400">Contact</dt><dd class="text-right text-zinc-900 dark:text-white">{{ $order->client->contact_name ?: '—' }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-zinc-500 dark:text-zinc-400">Phone</dt><dd class="text-right text-zinc-900 dark:text-white">{{ $order->client->phone ?: '—' }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-zinc-500 dark:text-zinc-400">Terms</dt><dd class="text-right text-zinc-900 dark:text-white">{{ $order->client->payment_terms_days }} days</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-zinc-500 dark:text-zinc-400">Outstanding</dt><dd class="text-right font-medium text-red-600 dark:text-red-400">R {{ number_format($order->client->outstandingBalance(), 2) }}</dd></div>
                </dl>
            </x-card>

            <x-card title="Source">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-2"><dt class="text-zinc-500 dark:text-zinc-400">Warehouse</dt><dd class="text-right text-zinc-900 dark:text-white">{{ $order->warehouse->name }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-zinc-500 dark:text-zinc-400">Sales channel</dt><dd class="text-right text-zinc-900 dark:text-white">{{ $order->channelLabel() }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-zinc-500 dark:text-zinc-400">Representative</dt><dd class="text-right text-zinc-900 dark:text-white">{{ $order->user->name }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-zinc-500 dark:text-zinc-400">Approved by</dt><dd class="text-right text-zinc-900 dark:text-white">{{ $order->approvedBy?->name ?? ($order->approved_at ? 'Auto-approved' : 'Pending') }}</dd></div>
                </dl>
            </x-card>

            @if ($order->invoice)
                <x-card title="Invoice">
                    <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $order->invoice->number }}</p>
                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">Due {{ $order->invoice->due_date->format('d M Y') }}</p>
                    <div class="mt-3 flex items-center justify-between">
                        <x-status-badge :status="$order->invoice->status" />
                        <span class="text-sm font-semibold text-zinc-900 dark:text-white">R {{ number_format($order->invoice->total, 2) }}</span>
                    </div>
                    <flux:button size="sm" class="mt-3 w-full" :href="route('invoices.show', $order->invoice)" wire:navigate>Open invoice</flux:button>
                </x-card>
            @endif
        </div>
    </div>

    <flux:modal name="approve-order" class="md:w-96">
        <form wire:submit="approve" class="space-y-4">
            <div>
                <flux:heading size="lg">Approve {{ $order->reference }}</flux:heading>
                <flux:text class="mt-1">Stock is already reserved. Approval releases the order to invoicing and warehouse fulfilment.</flux:text>
            </div>
            <flux:textarea wire:model="approvalNotes" label="Approval notes" rows="3" placeholder="Optional" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">Approve order</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="reject-order" class="md:w-96">
        <form wire:submit="reject" class="space-y-4">
            <div>
                <flux:heading size="lg">Reject {{ $order->reference }}</flux:heading>
                <flux:text class="mt-1">The reservation will be released back to available stock.</flux:text>
            </div>
            <flux:textarea wire:model="rejectReason" label="Reason" rows="3" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="danger" type="submit">Reject order</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="cancel-order" class="md:w-96">
        <form wire:submit="cancel" class="space-y-4">
            <div>
                <flux:heading size="lg">Cancel {{ $order->reference }}</flux:heading>
                <flux:text class="mt-1">Reserved stock will be released. This cannot be undone.</flux:text>
            </div>
            <flux:textarea wire:model="cancelReason" label="Reason" rows="3" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Keep order</flux:button></flux:modal.close>
                <flux:button variant="danger" type="submit">Cancel order</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="dispatch-order" class="md:w-96">
        <form wire:submit="dispatchOrder" class="space-y-4">
            <div>
                <flux:heading size="lg">Dispatch {{ $order->reference }}</flux:heading>
                <flux:text class="mt-1">Dispatching deducts the reserved stock from {{ $order->warehouse->name }}.</flux:text>
            </div>
            <flux:select wire:model="courierId" label="Courier" required>
                <flux:select.option value="">Choose a courier</flux:select.option>
                @foreach ($this->couriers as $courier)
                    <flux:select.option :value="$courier->id">{{ $courier->name }}{{ $courier->vehicle ? ' · '.$courier->vehicle : '' }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="trackingNote" label="Tracking / waybill note" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">Dispatch order</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="pod-order" class="md:w-96">
        <form wire:submit="markDelivered" class="space-y-4">
            <div>
                <flux:heading size="lg">Proof of delivery</flux:heading>
                <flux:text class="mt-1">Capture who received the order and attach the signed delivery note if available.</flux:text>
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
</div>
