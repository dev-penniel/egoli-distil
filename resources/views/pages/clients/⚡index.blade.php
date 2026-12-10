<?php

use App\Models\Client;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Clients')] class extends Component {
    use WithPagination;

    public string $search = '';

    public string $type = '';

    public string $status = 'active';

    public string $repFilter = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [
        'name' => '',
        'type' => 'retail',
        'contact_name' => '',
        'email' => '',
        'phone' => '',
        'address' => '',
        'city' => '',
        'province' => '',
        'credit_limit' => 0,
        'payment_terms_days' => 30,
        'assigned_rep_id' => null,
        'notes' => '',
        'is_active' => true,
    ];

    public function updating(string $field): void
    {
        if (in_array($field, ['search', 'type', 'status', 'repFilter'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function clients()
    {
        return Client::query()
            ->visibleTo(auth()->user())
            ->with('rep')
            ->withCount('orders')
            ->withMax('visits', 'visit_date')
            ->withSum(['invoices as invoice_total' => fn ($q) => $q->whereIn('status', ['unpaid', 'partial', 'overdue'])], 'total')
            ->withSum(['invoices as invoice_paid' => fn ($q) => $q->whereIn('status', ['unpaid', 'partial', 'overdue'])], 'amount_paid')
            ->when($this->search !== '', function ($query) {
                $term = '%'.$this->search.'%';
                $query->where(fn ($q) => $q
                    ->where('name', 'like', $term)
                    ->orWhere('code', 'like', $term)
                    ->orWhere('city', 'like', $term)
                    ->orWhere('contact_name', 'like', $term));
            })
            ->when($this->type !== '', fn ($q) => $q->where('type', $this->type))
            ->when($this->status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($this->repFilter !== '', fn ($q) => $q->where('assigned_rep_id', $this->repFilter))
            ->orderBy('name')
            ->paginate(12);
    }

    #[Computed]
    public function reps()
    {
        return User::query()
            ->whereIn('role', [User::ROLE_INTERNAL_SALES, User::ROLE_DISTRIBUTION_SALES])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function openCreate(): void
    {
        Gate::authorize('manage-clients');

        $this->resetValidation();
        $this->editingId = null;
        $this->form = [
            'name' => '',
            'type' => 'retail',
            'contact_name' => '',
            'email' => '',
            'phone' => '',
            'address' => '',
            'city' => '',
            'province' => '',
            'credit_limit' => 0,
            'payment_terms_days' => 30,
            'assigned_rep_id' => auth()->user()->isSalesRep() ? auth()->id() : null,
            'notes' => '',
            'is_active' => true,
        ];

        $this->showForm = true;
        Flux::modal('client-form')->show();
    }

    public function openEdit(int $clientId): void
    {
        Gate::authorize('manage-clients');

        $client = Client::query()->visibleTo(auth()->user())->findOrFail($clientId);

        $this->resetValidation();
        $this->editingId = $client->id;
        $this->form = [
            'name' => $client->name,
            'type' => $client->type,
            'contact_name' => $client->contact_name ?? '',
            'email' => $client->email ?? '',
            'phone' => $client->phone ?? '',
            'address' => $client->address ?? '',
            'city' => $client->city ?? '',
            'province' => $client->province ?? '',
            'credit_limit' => (float) $client->credit_limit,
            'payment_terms_days' => $client->payment_terms_days,
            'assigned_rep_id' => $client->assigned_rep_id,
            'notes' => $client->notes ?? '',
            'is_active' => $client->is_active,
        ];

        $this->showForm = true;
        Flux::modal('client-form')->show();
    }

    public function save(): void
    {
        Gate::authorize('manage-clients');

        $validated = $this->validate([
            'form.name' => ['required', 'string', 'max:255'],
            'form.type' => ['required', 'in:'.implode(',', array_keys(Client::TYPES))],
            'form.contact_name' => ['nullable', 'string', 'max:255'],
            'form.email' => ['nullable', 'email', 'max:255'],
            'form.phone' => ['nullable', 'string', 'max:50'],
            'form.address' => ['nullable', 'string', 'max:255'],
            'form.city' => ['nullable', 'string', 'max:120'],
            'form.province' => ['nullable', 'string', 'max:120'],
            'form.credit_limit' => ['required', 'numeric', 'min:0'],
            'form.payment_terms_days' => ['required', 'integer', 'min:0', 'max:180'],
            'form.assigned_rep_id' => ['nullable', 'exists:users,id'],
            'form.notes' => ['nullable', 'string', 'max:2000'],
            'form.is_active' => ['boolean'],
        ])['form'];

        if (auth()->user()->isSalesRep()) {
            $validated['assigned_rep_id'] = auth()->id();
        }

        if ($this->editingId) {
            $client = Client::query()->visibleTo(auth()->user())->findOrFail($this->editingId);
            $client->update($validated);
            $message = 'Client updated.';
        } else {
            $client = Client::create($validated + ['code' => 'TMP-'.uniqid()]);
            $client->update(['code' => 'CLI-'.str_pad((string) $client->id, 4, '0', STR_PAD_LEFT)]);
            $message = 'Client registered.';
        }

        $this->showForm = false;
        Flux::modal('client-form')->close();
        Flux::toast(variant: 'success', text: $message);
    }
}; ?>

<div class="space-y-4">
    <x-page-header title="Clients" :description="auth()->user()->isSalesRep() ? 'Your allocated client base and account balances.' : 'Every customer account, assigned representative and outstanding balance.'">
        <x-slot name="actions">
            @can('manage-clients')
                <flux:button variant="primary" icon="plus" wire:click="openCreate">Register client</flux:button>
            @endcan
        </x-slot>
    </x-page-header>

    <x-card :padding="false">
        <div class="grid gap-3 border-b border-zinc-200 p-4 sm:grid-cols-2 lg:grid-cols-4 dark:border-zinc-700">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Search name, code or city" />
            <flux:select wire:model.live="type" placeholder="All client types">
                <flux:select.option value="">All client types</flux:select.option>
                @foreach (\App\Models\Client::TYPES as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="status">
                <flux:select.option value="active">Active clients</flux:select.option>
                <flux:select.option value="inactive">Inactive clients</flux:select.option>
                <flux:select.option value="">All clients</flux:select.option>
            </flux:select>
            @unless (auth()->user()->isSalesRep())
                <flux:select wire:model.live="repFilter" placeholder="All representatives">
                    <flux:select.option value="">All representatives</flux:select.option>
                    @foreach ($this->reps as $rep)
                        <flux:select.option :value="$rep->id">{{ $rep->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endunless
        </div>

        <div class="hidden grid-cols-[2fr_1fr_1fr_1fr_80px] gap-3 border-b border-zinc-200 bg-zinc-50 px-4 py-2 text-[11px] font-semibold uppercase tracking-wide text-zinc-500 md:grid dark:border-zinc-700 dark:bg-zinc-800/50 dark:text-zinc-400">
            <span>Client</span>
            <span>Representative</span>
            <span>Outstanding</span>
            <span>Last visit</span>
            <span class="text-right">Action</span>
        </div>

        <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @forelse ($this->clients as $client)
                @php
                    $outstanding = (float) ($client->invoice_total ?? 0) - (float) ($client->invoice_paid ?? 0);
                @endphp
                <div class="grid gap-2 px-4 py-3 md:grid-cols-[2fr_1fr_1fr_1fr_80px] md:items-center md:gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('clients.show', $client) }}" wire:navigate class="truncate text-sm font-semibold text-zinc-900 hover:text-blue-700 dark:text-white dark:hover:text-blue-300">
                                {{ $client->name }}
                            </a>
                            @unless ($client->is_active)
                                <x-status-badge status="cancelled" label="Inactive" />
                            @endunless
                        </div>
                        <p class="mt-0.5 truncate text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $client->code }} &middot; {{ $client->typeLabel() }}@if ($client->city) &middot; {{ $client->city }}@endif
                        </p>
                    </div>
                    <div class="text-sm text-zinc-600 dark:text-zinc-300">
                        <span class="md:hidden text-xs text-zinc-400">Rep: </span>{{ $client->rep?->name ?? 'Unassigned' }}
                    </div>
                    <div class="text-sm">
                        <span class="md:hidden text-xs text-zinc-400">Outstanding: </span>
                        <span class="{{ $outstanding > 0 ? 'font-semibold text-red-600 dark:text-red-400' : 'text-zinc-500 dark:text-zinc-400' }}">
                            R {{ number_format($outstanding, 0) }}
                        </span>
                    </div>
                    <div class="text-sm text-zinc-500 dark:text-zinc-400">
                        <span class="md:hidden text-xs text-zinc-400">Last visit: </span>
                        {{ $client->visits_max_visit_date ? \Illuminate\Support\Carbon::parse($client->visits_max_visit_date)->diffForHumans() : 'Never' }}
                    </div>
                    <div class="flex items-center gap-1 md:justify-end">
                        <flux:button size="sm" variant="ghost" icon="eye" :href="route('clients.show', $client)" wire:navigate />
                        @can('manage-clients')
                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openEdit({{ $client->id }})" />
                        @endcan
                    </div>
                </div>
            @empty
                <div class="p-6">
                    <x-empty-state icon="building-storefront" title="No clients found" description="Try a different search, or register your first client.">
                        @can('manage-clients')
                            <flux:button size="sm" variant="primary" icon="plus" wire:click="openCreate">Register client</flux:button>
                        @endcan
                    </x-empty-state>
                </div>
            @endforelse
        </div>

        @if ($this->clients->hasPages())
            <div class="border-t border-zinc-200 px-4 py-3 dark:border-zinc-700">
                {{ $this->clients->links() }}
            </div>
        @endif
    </x-card>

    <flux:modal name="client-form" class="md:w-[640px]">
        <form wire:submit="save" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ $editingId ? 'Edit client' : 'Register a new client' }}</flux:heading>
                <flux:text class="mt-1">Account details, billing terms and representative allocation.</flux:text>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.name" label="Business name" required autofocus />
                <flux:select wire:model="form.type" label="Client type" required>
                    @foreach (\App\Models\Client::TYPES as $value => $label)
                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="form.contact_name" label="Primary contact" />
                <flux:input wire:model="form.phone" label="Phone" />
                <flux:input wire:model="form.email" type="email" label="Email" />
                <flux:input wire:model="form.city" label="City" />
                <flux:input wire:model="form.province" label="Province" />
                <flux:input wire:model="form.address" label="Street address" />
                <flux:input wire:model="form.credit_limit" type="number" step="0.01" min="0" label="Credit limit (R)" />
                <flux:input wire:model="form.payment_terms_days" type="number" min="0" max="180" label="Payment terms (days)" />
                @unless (auth()->user()->isSalesRep())
                    <flux:select wire:model="form.assigned_rep_id" label="Assigned representative" placeholder="Unassigned">
                        <flux:select.option value="">Unassigned</flux:select.option>
                        @foreach ($this->reps as $rep)
                            <flux:select.option :value="$rep->id">{{ $rep->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endunless
                <div class="flex items-end pb-1">
                    <flux:checkbox wire:model="form.is_active" label="Active account" />
                </div>
            </div>

            <flux:textarea wire:model="form.notes" label="Notes" rows="3" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit">{{ $editingId ? 'Save changes' : 'Register client' }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
