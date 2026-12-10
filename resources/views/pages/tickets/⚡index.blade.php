<?php

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Returns & complaints')] class extends Component {
    public string $status = '';

    public string $type = '';

    public string $search = '';

    public bool $showCreateForm = false;

    public ?int $clientId = null;

    public ?int $orderId = null;

    public string $ticketType = 'complaint';

    public string $priority = 'medium';

    public string $subject = '';

    public string $description = '';

    public ?int $selectedTicketId = null;

    public ?int $assignedTo = null;

    public string $manageStatus = 'open';

    public string $resolution = '';

    #[Computed]
    public function tickets()
    {
        $query = Ticket::query()->with(['client', 'order', 'assignee', 'creator']);

        if (auth()->user()->isSalesRep()) {
            $query->where(fn ($q) => $q
                ->where('created_by', auth()->id())
                ->orWhereHas('client', fn ($c) => $c->where('assigned_rep_id', auth()->id())));
        }

        return $query
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->type !== '', fn ($q) => $q->where('type', $this->type))
            ->when($this->search !== '', function ($q) {
                $term = '%'.$this->search.'%';
                $q->where(fn ($inner) => $inner
                    ->where('reference', 'like', $term)
                    ->orWhere('subject', 'like', $term)
                    ->orWhereHas('client', fn ($c) => $c->where('name', 'like', $term)));
            })
            ->latest()
            ->get();
    }

    #[Computed]
    public function clients()
    {
        return Client::query()->visibleTo(auth()->user())->orderBy('name')->get();
    }

    #[Computed]
    public function clientOrders()
    {
        if (! $this->clientId) {
            return collect();
        }

        return Order::query()->where('client_id', $this->clientId)->latest()->limit(25)->get();
    }

    #[Computed]
    public function assignees()
    {
        return User::query()
            ->whereIn('role', [User::ROLE_OWNER, User::ROLE_MANAGEMENT, User::ROLE_FINANCE, User::ROLE_WAREHOUSE])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function summary(): array
    {
        $base = Ticket::query();

        if (auth()->user()->isSalesRep()) {
            $base->where(fn ($q) => $q->where('created_by', auth()->id())->orWhereHas('client', fn ($c) => $c->where('assigned_rep_id', auth()->id())));
        }

        return [
            'open' => (clone $base)->where('status', Ticket::OPEN)->count(),
            'in_progress' => (clone $base)->where('status', Ticket::IN_PROGRESS)->count(),
            'resolved' => (clone $base)->whereIn('status', [Ticket::RESOLVED, Ticket::CLOSED])->where('resolved_at', '>=', now()->startOfMonth())->count(),
            'high' => (clone $base)->whereIn('status', [Ticket::OPEN, Ticket::IN_PROGRESS])->where('priority', 'high')->count(),
        ];
    }

    public function openCreate(): void
    {
        Gate::authorize('view-tickets');

        $this->resetValidation();
        $this->clientId = null;
        $this->orderId = null;
        $this->ticketType = 'complaint';
        $this->priority = 'medium';
        $this->subject = '';
        $this->description = '';
        $this->showCreateForm = true;
        Flux::modal('ticket-form')->show();
    }

    public function create(): void
    {
        Gate::authorize('view-tickets');

        $validated = $this->validate([
            'clientId' => ['required', 'integer', 'exists:clients,id'],
            'orderId' => ['nullable', 'integer', 'exists:orders,id'],
            'ticketType' => ['required', 'in:'.implode(',', array_keys(Ticket::TYPES))],
            'priority' => ['required', 'in:'.implode(',', array_keys(Ticket::PRIORITIES))],
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:3000'],
        ]);

        $client = Client::query()->visibleTo(auth()->user())->findOrFail($validated['clientId']);

        $ticket = Ticket::create([
            'client_id' => $client->id,
            'order_id' => $validated['orderId'] ?: null,
            'created_by' => auth()->id(),
            'assigned_to' => null,
            'type' => $validated['ticketType'],
            'status' => Ticket::OPEN,
            'priority' => $validated['priority'],
            'subject' => $validated['subject'],
            'description' => $validated['description'],
        ]);

        $ticket->update(['reference' => 'TKT-'.now()->format('Y').'-'.str_pad((string) $ticket->id, 4, '0', STR_PAD_LEFT)]);

        AuditLog::record('ticket.created', "Ticket {$ticket->reference} logged for {$client->name}.", $ticket);

        Flux::modal('ticket-form')->close();
        Flux::toast(variant: 'success', text: 'Ticket logged.');
    }

    public function openManage(int $ticketId): void
    {
        Gate::authorize('manage-tickets');

        $ticket = Ticket::findOrFail($ticketId);

        $this->selectedTicketId = $ticket->id;
        $this->assignedTo = $ticket->assigned_to;
        $this->manageStatus = $ticket->status;
        $this->resolution = $ticket->resolution ?? '';
        $this->resetValidation();
        Flux::modal('manage-ticket')->show();
    }

    public function saveManage(): void
    {
        Gate::authorize('manage-tickets');

        $ticket = Ticket::findOrFail($this->selectedTicketId);

        $validated = $this->validate([
            'assignedTo' => ['nullable', 'integer', 'exists:users,id'],
            'manageStatus' => ['required', 'in:'.implode(',', array_keys(Ticket::STATUSES))],
            'resolution' => ['nullable', 'string', 'max:3000'],
        ]);

        $resolved = in_array($validated['manageStatus'], [Ticket::RESOLVED, Ticket::CLOSED], true);

        $ticket->update([
            'assigned_to' => $validated['assignedTo'] ?: null,
            'status' => $validated['manageStatus'],
            'resolution' => $validated['resolution'] ?: null,
            'resolved_at' => $resolved ? ($ticket->resolved_at ?? now()) : null,
        ]);

        AuditLog::record('ticket.updated', "Ticket {$ticket->reference} updated to {$ticket->statusLabel()}.", $ticket, [
            'status' => $ticket->status,
            'assigned_to' => $ticket->assigned_to,
        ]);

        Flux::modal('manage-ticket')->close();
        Flux::toast(variant: 'success', text: 'Ticket updated.');
    }
}; ?>

<div class="space-y-4">
    <x-page-header title="Returns & complaints" description="Log damaged stock, returns, invoice disputes and client complaints. Assign responsibility and track resolution.">
        <x-slot name="actions">
            <flux:button variant="primary" icon="plus" wire:click="openCreate">Log ticket</flux:button>
        </x-slot>
    </x-page-header>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat-card label="Open" :value="number_format($this->summary['open'])" icon="ticket" :tone="$this->summary['open'] > 0 ? 'amber' : 'zinc'" />
        <x-stat-card label="In progress" :value="number_format($this->summary['in_progress'])" icon="clock" tone="blue" />
        <x-stat-card label="Resolved this month" :value="number_format($this->summary['resolved'])" icon="check-badge" tone="green" />
        <x-stat-card label="High priority open" :value="number_format($this->summary['high'])" icon="exclamation-triangle" :tone="$this->summary['high'] > 0 ? 'red' : 'zinc'" />
    </div>

    <x-card :padding="false">
        <div class="grid gap-3 border-b border-zinc-200 p-4 sm:grid-cols-3 dark:border-zinc-700">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Search ticket or client" />
            <flux:select wire:model.live="status" placeholder="All statuses">
                <flux:select.option value="">All statuses</flux:select.option>
                @foreach (\App\Models\Ticket::STATUSES as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="type" placeholder="All types">
                <flux:select.option value="">All types</flux:select.option>
                @foreach (\App\Models\Ticket::TYPES as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @forelse ($this->tickets as $ticket)
                <div class="p-4">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $ticket->subject }}</span>
                                <x-status-badge :status="$ticket->status" />
                                <x-status-badge :status="$ticket->priority" />
                                <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-[10px] font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ $ticket->typeLabel() }}</span>
                            </div>
                            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">
                                {{ $ticket->client->name }} · {{ $ticket->reference }}
                                @if ($ticket->order) · {{ $ticket->order->reference }}@endif
                            </p>
                            <p class="mt-1 line-clamp-2 text-xs text-zinc-500 dark:text-zinc-400">{{ $ticket->description }}</p>
                            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                Logged {{ $ticket->created_at->format('d M Y') }} by {{ $ticket->creator->name }}
                                @if ($ticket->assignee) · Assigned to {{ $ticket->assignee->name }} @else · Unassigned @endif
                            </p>
                            @if ($ticket->resolution)
                                <p class="mt-2 rounded-lg bg-green-50 px-3 py-2 text-xs text-green-800 dark:bg-green-500/10 dark:text-green-300"><span class="font-semibold">Resolution:</span> {{ $ticket->resolution }}</p>
                            @endif
                        </div>

                        @can('manage-tickets')
                            <flux:button size="sm" icon="pencil-square" wire:click="openManage({{ $ticket->id }})">Manage</flux:button>
                        @endcan
                    </div>
                </div>
            @empty
                <div class="p-6"><x-empty-state icon="ticket" title="No tickets" description="Returns and complaints logged by the team will appear here." /></div>
            @endforelse
        </div>
    </x-card>

    <flux:modal name="ticket-form" class="md:w-[560px]">
        <form wire:submit="create" class="space-y-4">
            <div>
                <flux:heading size="lg">Log a ticket</flux:heading>
                <flux:text class="mt-1">Returns, damaged stock, complaints and disputes.</flux:text>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model.live="clientId" label="Client" required>
                    <flux:select.option value="">Choose a client</flux:select.option>
                    @foreach ($this->clients as $client)
                        <flux:select.option :value="$client->id">{{ $client->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="orderId" label="Related order" placeholder="No order">
                    <flux:select.option value="">No order</flux:select.option>
                    @foreach ($this->clientOrders as $order)
                        <flux:select.option :value="$order->id">{{ $order->reference }} · R{{ number_format($order->total, 2) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="ticketType" label="Type">
                    @foreach (\App\Models\Ticket::TYPES as $value => $label)
                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="priority" label="Priority">
                    @foreach (\App\Models\Ticket::PRIORITIES as $value => $label)
                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:input wire:model="subject" label="Subject" required />
            <flux:textarea wire:model="description" label="Description" rows="4" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">Log ticket</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="manage-ticket" class="md:w-[520px]">
        <form wire:submit="saveManage" class="space-y-4">
            <div>
                <flux:heading size="lg">Manage ticket</flux:heading>
                <flux:text class="mt-1">Assign responsibility and record the resolution.</flux:text>
            </div>
            <flux:select wire:model="assignedTo" label="Assign to" placeholder="Unassigned">
                <flux:select.option value="">Unassigned</flux:select.option>
                @foreach ($this->assignees as $assignee)
                    <flux:select.option :value="$assignee->id">{{ $assignee->name }} · {{ $assignee->roleLabel() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="manageStatus" label="Status">
                @foreach (\App\Models\Ticket::STATUSES as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:textarea wire:model="resolution" label="Resolution notes" rows="4" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">Save ticket</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
