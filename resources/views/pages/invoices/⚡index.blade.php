<?php

use App\Models\Invoice;
use App\Models\Payment;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Invoices')] class extends Component {
    use WithPagination;

    public string $search = '';

    public string $status = '';

    public function updating(string $field): void
    {
        if (in_array($field, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    private function baseQuery()
    {
        $query = Invoice::query();

        if (auth()->user()->isSalesRep()) {
            $query->whereHas('order', fn ($q) => $q->where('user_id', auth()->id()));
        }

        return $query;
    }

    #[Computed]
    public function invoices()
    {
        return $this->baseQuery()
            ->with(['client', 'order.user'])
            ->when($this->search !== '', function ($query) {
                $term = '%'.$this->search.'%';
                $query->where(fn ($q) => $q
                    ->where('number', 'like', $term)
                    ->orWhereHas('client', fn ($c) => $c->where('name', 'like', $term)->orWhere('code', 'like', $term)));
            })
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->latest('issue_date')
            ->latest('id')
            ->paginate(12);
    }

    #[Computed]
    public function summary(): array
    {
        return [
            'outstanding' => (float) (clone $this->baseQuery())->whereIn('status', [Invoice::UNPAID, Invoice::PARTIAL, Invoice::OVERDUE])->sum(\Illuminate\Support\Facades\DB::raw('total - amount_paid')),
            'overdue' => (float) (clone $this->baseQuery())->whereIn('status', [Invoice::UNPAID, Invoice::PARTIAL, Invoice::OVERDUE])->whereDate('due_date', '<', now()->toDateString())->sum(\Illuminate\Support\Facades\DB::raw('total - amount_paid')),
            'paid_month' => (float) Payment::query()
                ->when(auth()->user()->isSalesRep(), fn ($q) => $q->whereHas('invoice.order', fn ($o) => $o->where('user_id', auth()->id())))
                ->whereBetween('paid_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->sum('amount'),
            'count' => (clone $this->baseQuery())->whereIn('status', [Invoice::UNPAID, Invoice::PARTIAL, Invoice::OVERDUE])->count(),
        ];
    }
}; ?>

<div class="space-y-4">
    <x-page-header title="Invoices" description="Billing, payment status and outstanding balances." />

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat-card label="Outstanding" :value="'R '.number_format($this->summary['outstanding'], 0)" icon="banknotes" :tone="$this->summary['outstanding'] > 0 ? 'amber' : 'green'" />
        <x-stat-card label="Overdue" :value="'R '.number_format($this->summary['overdue'], 0)" icon="exclamation-triangle" :tone="$this->summary['overdue'] > 0 ? 'red' : 'green'" />
        <x-stat-card label="Paid this month" :value="'R '.number_format($this->summary['paid_month'], 0)" icon="check-badge" tone="green" />
        <x-stat-card label="Open invoices" :value="number_format($this->summary['count'])" icon="document-text" tone="zinc" />
    </div>

    <x-card :padding="false">
        <div class="grid gap-3 border-b border-zinc-200 p-4 sm:grid-cols-2 dark:border-zinc-700">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Search invoice or client" />
            <flux:select wire:model.live="status" placeholder="All statuses">
                <flux:select.option value="">All statuses</flux:select.option>
                @foreach (\App\Models\Invoice::STATUSES as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @forelse ($this->invoices as $invoice)
                <a href="{{ route('invoices.show', $invoice) }}" wire:navigate class="flex flex-col gap-2 px-4 py-3 transition hover:bg-zinc-50 sm:flex-row sm:items-center sm:justify-between dark:hover:bg-zinc-800/50">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $invoice->number }}</span>
                            <x-status-badge :status="$invoice->status" />
                        </div>
                        <p class="mt-1 truncate text-sm text-zinc-600 dark:text-zinc-300">{{ $invoice->client->name }}@if ($invoice->order) · {{ $invoice->order->reference }}@endif</p>
                        <p class="mt-0.5 text-xs {{ $invoice->isOverdue() ? 'text-red-600 dark:text-red-400' : 'text-zinc-500 dark:text-zinc-400' }}">
                            Issued {{ $invoice->issue_date->format('d M Y') }} · Due {{ $invoice->due_date->format('d M Y') }}
                        </p>
                    </div>
                    <div class="shrink-0 sm:text-right">
                        <p class="text-sm font-semibold text-zinc-900 dark:text-white">R {{ number_format($invoice->total, 2) }}</p>
                        @if ($invoice->remaining() > 0)
                            <p class="text-xs text-red-600 dark:text-red-400">R {{ number_format($invoice->remaining(), 2) }} outstanding</p>
                        @else
                            <p class="text-xs text-green-600 dark:text-green-400">Settled in full</p>
                        @endif
                    </div>
                </a>
            @empty
                <div class="p-6"><x-empty-state icon="banknotes" title="No invoices found" description="Invoices generated from approved orders appear here." /></div>
            @endforelse
        </div>

        @if ($this->invoices->hasPages())
            <div class="border-t border-zinc-200 px-4 py-3 dark:border-zinc-700">{{ $this->invoices->links() }}</div>
        @endif
    </x-card>
</div>
