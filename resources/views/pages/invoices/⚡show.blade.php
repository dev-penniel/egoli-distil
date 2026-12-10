<?php

use App\Mail\InvoiceMail;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\InvoiceService;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Invoice')] class extends Component {
    public Invoice $invoice;

    public string $amount = '';

    public string $method = 'eft';

    public string $reference = '';

    public string $paidAt = '';

    public string $paymentNotes = '';

    public function mount(Invoice $invoice): void
    {
        $user = auth()->user();

        if ($user->isSalesRep() && $invoice->order?->user_id !== $user->id) {
            abort(403);
        }

        $this->invoice = $invoice->load(['items', 'client', 'order.user', 'payments.user', 'issuedBy']);
        $this->paidAt = now()->toDateString();
    }

    #[Computed]
    public function auditLogs()
    {
        return $this->invoice->auditLogs()->with('user')->limit(15)->get();
    }

    public function openPayment(): void
    {
        Gate::authorize('manage-invoices');

        $this->resetValidation();
        $this->amount = number_format($this->invoice->remaining(), 2, '.', '');
        $this->method = 'eft';
        $this->reference = '';
        $this->paidAt = now()->toDateString();
        $this->paymentNotes = '';
        Flux::modal('record-payment')->show();
    }

    public function recordPayment(InvoiceService $service): void
    {
        Gate::authorize('manage-invoices');

        $validated = $this->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'in:'.implode(',', array_keys(Payment::METHODS))],
            'reference' => ['nullable', 'string', 'max:255'],
            'paidAt' => ['required', 'date'],
            'paymentNotes' => ['nullable', 'string', 'max:1000'],
        ]);

        $service->recordPayment(
            $this->invoice,
            auth()->user(),
            (float) $validated['amount'],
            $validated['method'],
            $validated['reference'] ?: null,
            $validated['paidAt'],
            $validated['paymentNotes'] ?: null,
        );

        $this->invoice->refresh()->load(['payments.user']);
        Flux::modal('record-payment')->close();
        Flux::toast(variant: 'success', text: 'Payment recorded.');
    }

    public function emailInvoice(InvoiceService $service): void
    {
        Gate::authorize('manage-invoices');

        if (! $this->invoice->client->email) {
            Flux::toast(variant: 'danger', text: 'This client has no email address on file.');
            return;
        }

        try {
            Mail::to($this->invoice->client->email)->send(new InvoiceMail($this->invoice));
            $service->markEmailed($this->invoice);
            $this->invoice->refresh();
            Flux::toast(variant: 'success', text: 'Invoice emailed to '.$this->invoice->client->email.'.');
        } catch (\Throwable $e) {
            report($e);
            Flux::toast(variant: 'danger', text: 'The invoice could not be emailed. Check mail configuration.');
        }
    }
}; ?>

<div class="space-y-4">
    <x-page-header :title="$invoice->number" :description="$invoice->client->name.' · Issued '.$invoice->issue_date->format('d M Y').' · Due '.$invoice->due_date->format('d M Y')">
        <x-slot name="actions">
            <flux:button icon="arrow-left" :href="route('invoices.index')" wire:navigate>Invoices</flux:button>
            <flux:button icon="arrow-down-tray" :href="route('invoices.pdf', $invoice)">PDF</flux:button>
            <flux:button icon="printer" :href="route('invoices.print', $invoice)" target="_blank">Print</flux:button>
            @can('manage-invoices')
                <flux:button icon="envelope" wire:click="emailInvoice">Email</flux:button>
                @if ($invoice->remaining() > 0)
                    <flux:button variant="primary" icon="banknotes" wire:click="openPayment">Record payment</flux:button>
                @endif
            @endcan
        </x-slot>
    </x-page-header>

    <div class="flex flex-wrap items-center gap-2">
        <x-status-badge :status="$invoice->status" />
        @if ($invoice->isOverdue())
            <span class="text-xs font-medium text-red-600 dark:text-red-400">This invoice is overdue.</span>
        @endif
        @if ($invoice->emailed_at)
            <span class="text-xs text-zinc-500 dark:text-zinc-400">Emailed {{ $invoice->emailed_at->format('d M Y H:i') }}</span>
        @endif
        @if ($invoice->order)
            <a href="{{ route('orders.show', $invoice->order) }}" wire:navigate class="text-xs font-medium text-blue-700 hover:underline dark:text-blue-300">Order {{ $invoice->order->reference }}</a>
        @endif
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <x-card :padding="false">
                <div class="flex flex-col gap-4 border-b border-zinc-200 p-5 sm:flex-row sm:justify-between dark:border-zinc-700">
                    <div>
                        <p class="text-lg font-bold tracking-tight text-zinc-900 dark:text-white">{{ config('distribution.company.name') }}</p>
                        <p class="mt-1 max-w-xs text-xs text-zinc-500 dark:text-zinc-400">{{ config('distribution.company.address') }}</p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ config('distribution.company.email') }} · {{ config('distribution.company.phone') }}</p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">VAT {{ config('distribution.company.vat_number') }}</p>
                    </div>
                    <div class="sm:text-right">
                        <p class="text-xs font-semibold uppercase tracking-wide text-zinc-400">Invoice</p>
                        <p class="text-lg font-semibold text-zinc-900 dark:text-white">{{ $invoice->number }}</p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">Issued {{ $invoice->issue_date->format('d M Y') }}</p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">Due {{ $invoice->due_date->format('d M Y') }}</p>
                    </div>
                </div>

                <div class="grid gap-4 border-b border-zinc-200 p-5 sm:grid-cols-2 dark:border-zinc-700">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-zinc-400">Bill to</p>
                        <p class="mt-1 text-sm font-semibold text-zinc-900 dark:text-white">{{ $invoice->client->name }}</p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $invoice->client->address }}</p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $invoice->client->city }} {{ $invoice->client->province }}</p>
                        @if ($invoice->client->email)<p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $invoice->client->email }}</p>@endif
                        @if ($invoice->client->phone)<p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $invoice->client->phone }}</p>@endif
                    </div>
                    <div class="sm:text-right">
                        <p class="text-xs font-semibold uppercase tracking-wide text-zinc-400">Payment terms</p>
                        <p class="mt-1 text-sm text-zinc-900 dark:text-white">{{ $invoice->client->payment_terms_days }} days</p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">Balance due</p>
                        <p class="text-lg font-semibold {{ $invoice->remaining() > 0 ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400' }}">R {{ number_format($invoice->remaining(), 2) }}</p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b border-zinc-200 bg-zinc-50 text-left text-[11px] uppercase tracking-wide text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800/50 dark:text-zinc-400">
                            <tr>
                                <th class="px-5 py-2 font-semibold">Description</th>
                                <th class="px-3 py-2 text-right font-semibold">Qty</th>
                                <th class="px-3 py-2 text-right font-semibold">Unit price</th>
                                <th class="px-5 py-2 text-right font-semibold">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                            @foreach ($invoice->items as $item)
                                <tr>
                                    <td class="px-5 py-3 text-zinc-900 dark:text-white">{{ $item->description }}</td>
                                    <td class="px-3 py-3 text-right text-zinc-600 dark:text-zinc-300">{{ $item->quantity }}</td>
                                    <td class="px-3 py-3 text-right text-zinc-600 dark:text-zinc-300">R {{ number_format($item->unit_price, 2) }}</td>
                                    <td class="px-5 py-3 text-right font-medium text-zinc-900 dark:text-white">R {{ number_format($item->line_total, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="flex justify-end border-t border-zinc-200 p-5 dark:border-zinc-700">
                    <dl class="w-full max-w-xs space-y-1 text-sm">
                        <div class="flex justify-between"><dt class="text-zinc-500 dark:text-zinc-400">Subtotal</dt><dd class="text-zinc-900 dark:text-white">R {{ number_format($invoice->subtotal, 2) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-zinc-500 dark:text-zinc-400">Discount</dt><dd class="text-amber-700 dark:text-amber-300">- R {{ number_format($invoice->discount_total, 2) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-zinc-500 dark:text-zinc-400">VAT (15%)</dt><dd class="text-zinc-900 dark:text-white">R {{ number_format($invoice->tax_total, 2) }}</dd></div>
                        <div class="flex justify-between border-t border-zinc-200 pt-1 dark:border-zinc-700"><dt class="font-semibold text-zinc-900 dark:text-white">Total</dt><dd class="font-semibold text-zinc-900 dark:text-white">R {{ number_format($invoice->total, 2) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-zinc-500 dark:text-zinc-400">Paid</dt><dd class="text-green-700 dark:text-green-300">- R {{ number_format($invoice->amount_paid, 2) }}</dd></div>
                        <div class="flex justify-between border-t border-zinc-200 pt-1 dark:border-zinc-700"><dt class="font-semibold text-zinc-900 dark:text-white">Balance</dt><dd class="font-semibold text-zinc-900 dark:text-white">R {{ number_format($invoice->remaining(), 2) }}</dd></div>
                    </dl>
                </div>
            </x-card>

            <x-card title="Payments" :padding="false">
                <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @forelse ($invoice->payments->sortByDesc('paid_at') as $payment)
                        <div class="flex items-center justify-between gap-3 px-4 py-3">
                            <div>
                                <p class="text-sm font-medium text-zinc-900 dark:text-white">R {{ number_format($payment->amount, 2) }} · {{ \App\Models\Payment::METHODS[$payment->method] ?? $payment->method }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $payment->paid_at->format('d M Y') }}
                                    @if ($payment->reference) · {{ $payment->reference }} @endif
                                    @if ($payment->user) · captured by {{ $payment->user->name }} @endif
                                </p>
                            </div>
                            <span class="rounded-full bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700 dark:bg-green-500/10 dark:text-green-300">Received</span>
                        </div>
                    @empty
                        <div class="px-4 py-6 text-sm text-zinc-500 dark:text-zinc-400">No payments recorded yet.</div>
                    @endforelse
                </div>
            </x-card>
        </div>

        <div class="space-y-4">
            <x-card title="Summary">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-zinc-500 dark:text-zinc-400">Invoice total</dt><dd class="font-medium text-zinc-900 dark:text-white">R {{ number_format($invoice->total, 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-zinc-500 dark:text-zinc-400">Amount paid</dt><dd class="font-medium text-green-700 dark:text-green-300">R {{ number_format($invoice->amount_paid, 2) }}</dd></div>
                    <div class="flex justify-between border-t border-zinc-200 pt-2 dark:border-zinc-700"><dt class="font-semibold text-zinc-900 dark:text-white">Outstanding</dt><dd class="font-semibold text-zinc-900 dark:text-white">R {{ number_format($invoice->remaining(), 2) }}</dd></div>
                </dl>
            </x-card>

            <x-card title="Banking details">
                <p class="text-sm text-zinc-700 dark:text-zinc-300">{{ config('distribution.company.bank') }}</p>
                <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">Please use {{ $invoice->number }} as payment reference.</p>
            </x-card>

            <x-card title="Audit trail">
                <ol class="space-y-3">
                    @forelse ($this->auditLogs as $log)
                        <li class="flex gap-2">
                            <span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-blue-600"></span>
                            <div>
                                <p class="text-xs text-zinc-900 dark:text-white">{{ $log->description }}</p>
                                <p class="text-[11px] text-zinc-500 dark:text-zinc-400">{{ $log->created_at->format('d M Y H:i') }}</p>
                            </div>
                        </li>
                    @empty
                        <li class="text-sm text-zinc-500 dark:text-zinc-400">No audit entries.</li>
                    @endforelse
                </ol>
            </x-card>
        </div>
    </div>

    <flux:modal name="record-payment" class="md:w-96">
        <form wire:submit="recordPayment" class="space-y-4">
            <div>
                <flux:heading size="lg">Record payment</flux:heading>
                <flux:text class="mt-1">Outstanding balance: R {{ number_format($invoice->remaining(), 2) }}</flux:text>
            </div>
            <flux:input wire:model="amount" type="number" step="0.01" min="0.01" :max="$invoice->remaining()" label="Amount (R)" required />
            <flux:select wire:model="method" label="Payment method">
                @foreach (\App\Models\Payment::METHODS as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="reference" label="Reference" placeholder="Bank reference or receipt number" />
            <flux:input wire:model="paidAt" type="date" label="Payment date" required />
            <flux:textarea wire:model="paymentNotes" label="Notes" rows="2" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">Record payment</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
