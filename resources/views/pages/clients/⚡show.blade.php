<?php

use App\Models\Client;
use App\Models\ClientContact;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Visit;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Client')] class extends Component {
    public Client $client;

    public bool $showContactForm = false;

    /** @var array<string, mixed> */
    public array $contact = [
        'name' => '',
        'position' => '',
        'email' => '',
        'phone' => '',
        'is_primary' => false,
    ];

    public function mount(Client $client): void
    {
        $user = auth()->user();

        if ($user->isRole(\App\Models\User::ROLE_DISTRIBUTION_SALES) && $client->assigned_rep_id !== $user->id) {
            abort(403);
        }

        $this->client = $client->load('rep', 'contacts');
    }

    #[Computed]
    public function outstanding(): float
    {
        return $this->client->invoices()
            ->whereIn('status', [Invoice::UNPAID, Invoice::PARTIAL, Invoice::OVERDUE])
            ->sum(\Illuminate\Support\Facades\DB::raw('total - amount_paid'));
    }

    #[Computed]
    public function lifetimeSales(): float
    {
        return (float) $this->client->orders()
            ->whereNotIn('status', [Order::DRAFT, Order::PENDING_APPROVAL, Order::REJECTED, Order::CANCELLED])
            ->sum('total');
    }

    #[Computed]
    public function orders()
    {
        return $this->client->orders()->with('user')->latest('placed_at')->limit(8)->get();
    }

    #[Computed]
    public function invoices()
    {
        return $this->client->invoices()->latest('issue_date')->limit(8)->get();
    }

    #[Computed]
    public function visits()
    {
        return $this->client->visits()->with('user')->latest('visit_date')->limit(6)->get();
    }

    #[Computed]
    public function tickets()
    {
        return $this->client->tickets()->latest()->limit(5)->get();
    }

    public function openContactForm(): void
    {
        Gate::authorize('manage-clients');

        $this->resetValidation();
        $this->contact = ['name' => '', 'position' => '', 'email' => '', 'phone' => '', 'is_primary' => false];
        $this->showContactForm = true;
        Flux::modal('contact-form')->show();
    }

    public function saveContact(): void
    {
        Gate::authorize('manage-clients');

        $validated = $this->validate([
            'contact.name' => ['required', 'string', 'max:255'],
            'contact.position' => ['nullable', 'string', 'max:120'],
            'contact.email' => ['nullable', 'email', 'max:255'],
            'contact.phone' => ['nullable', 'string', 'max:50'],
            'contact.is_primary' => ['boolean'],
        ])['contact'];

        if ($validated['is_primary']) {
            $this->client->contacts()->update(['is_primary' => false]);
        }

        $this->client->contacts()->create($validated);
        $this->client->load('contacts');

        $this->showContactForm = false;
        Flux::modal('contact-form')->close();
        Flux::toast(variant: 'success', text: 'Contact added.');
    }

    public function removeContact(int $contactId): void
    {
        Gate::authorize('manage-clients');

        ClientContact::where('client_id', $this->client->id)->findOrFail($contactId)->delete();
        $this->client->load('contacts');
        Flux::toast(variant: 'success', text: 'Contact removed.');
    }
}; ?>

<div class="space-y-4">
    <x-page-header :title="$client->name" :description="$client->code.' · '.$client->typeLabel().($client->city ? ' · '.$client->city : '')">
        <x-slot name="actions">
            <flux:button icon="arrow-left" :href="route('clients.index')" wire:navigate>All clients</flux:button>
            @can('create-orders')
                <flux:button variant="primary" icon="plus" :href="route('orders.create', ['client' => $client->id])" wire:navigate>New order</flux:button>
            @endcan
        </x-slot>
    </x-page-header>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat-card label="Outstanding balance" :value="'R '.number_format($this->outstanding, 0)" :tone="$this->outstanding > 0 ? 'red' : 'green'" icon="banknotes" :hint="$client->credit_limit > 0 ? 'Credit limit R'.number_format($client->credit_limit, 0) : 'No credit facility'" />
        <x-stat-card label="Lifetime sales" :value="'R '.number_format($this->lifetimeSales, 0)" icon="chart-bar" tone="blue" />
        <x-stat-card label="Orders placed" :value="number_format($client->orders()->count())" icon="clipboard-document-list" tone="zinc" />
        <x-stat-card label="Visits logged" :value="number_format($client->visits()->count())" icon="map-pin" tone="green" />
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <x-card title="Account details">
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between gap-3">
                    <dt class="text-zinc-500 dark:text-zinc-400">Contact</dt>
                    <dd class="text-right font-medium text-zinc-900 dark:text-white">{{ $client->contact_name ?: '—' }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-zinc-500 dark:text-zinc-400">Phone</dt>
                    <dd class="text-right font-medium text-zinc-900 dark:text-white">{{ $client->phone ?: '—' }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-zinc-500 dark:text-zinc-400">Email</dt>
                    <dd class="truncate text-right font-medium text-zinc-900 dark:text-white">{{ $client->email ?: '—' }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-zinc-500 dark:text-zinc-400">Address</dt>
                    <dd class="text-right font-medium text-zinc-900 dark:text-white">{{ trim(($client->address ?? '').' '.($client->city ?? '')) ?: '—' }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-zinc-500 dark:text-zinc-400">Representative</dt>
                    <dd class="text-right font-medium text-zinc-900 dark:text-white">{{ $client->rep?->name ?? 'Unassigned' }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-zinc-500 dark:text-zinc-400">Payment terms</dt>
                    <dd class="text-right font-medium text-zinc-900 dark:text-white">{{ $client->payment_terms_days }} days</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-zinc-500 dark:text-zinc-400">Status</dt>
                    <dd><x-status-badge :status="$client->is_active ? 'completed' : 'cancelled'" :label="$client->is_active ? 'Active' : 'Inactive'" /></dd>
                </div>
            </dl>
            @if ($client->notes)
                <div class="mt-4 rounded-lg bg-zinc-50 p-3 text-sm text-zinc-600 dark:bg-zinc-800/60 dark:text-zinc-300">
                    {{ $client->notes }}
                </div>
            @endif
        </x-card>

        <x-card title="Contacts" description="People at this account">
            <x-slot name="actions">
                @can('manage-clients')
                    <flux:button size="sm" variant="ghost" icon="plus" wire:click="openContactForm">Add</flux:button>
                @endcan
            </x-slot>

            <div class="space-y-3">
                @forelse ($client->contacts as $contact)
                    <div class="flex items-start justify-between gap-3 rounded-lg border border-zinc-100 p-3 dark:border-zinc-800">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-zinc-900 dark:text-white">
                                {{ $contact->name }}
                                @if ($contact->is_primary)
                                    <span class="ml-1 rounded-full bg-blue-50 px-1.5 py-0.5 text-[10px] font-semibold text-blue-700 dark:bg-blue-500/10 dark:text-blue-300">Primary</span>
                                @endif
                            </p>
                            <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $contact->position ?: 'Contact' }}</p>
                            @if ($contact->phone)<p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ $contact->phone }}</p>@endif
                            @if ($contact->email)<p class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $contact->email }}</p>@endif
                        </div>
                        @can('manage-clients')
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeContact({{ $contact->id }})" wire:confirm="Remove this contact?" />
                        @endcan
                    </div>
                @empty
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">No contacts captured yet.</p>
                @endforelse
            </div>
        </x-card>

        <x-card title="Recent visits" description="Field activity at this client">
            <div class="space-y-3">
                @forelse ($this->visits as $visit)
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <p class="text-sm font-medium text-zinc-900 dark:text-white">{{ $visit->visit_date->format('d M Y') }}</p>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $visit->user->name }} &middot; {{ $visit->statusLabel() }}</p>
                        </div>
                        @if ($visit->check_in_at)
                            <span class="text-[11px] text-zinc-400">{{ $visit->check_in_at->format('H:i') }}</span>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">No visits logged yet.</p>
                @endforelse
            </div>
        </x-card>
    </div>

    <x-card title="Order history" :description="'Orders placed for '.$client->name" :padding="false">
        <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @forelse ($this->orders as $order)
                <a href="{{ route('orders.show', $order) }}" wire:navigate class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                    <div>
                        <p class="text-sm font-medium text-zinc-900 dark:text-white">{{ $order->reference }}</p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $order->placed_at?->format('d M Y') }} &middot; {{ $order->user->name }}</p>
                    </div>
                    <div class="flex items-center gap-3">
                        <x-status-badge :status="$order->status" />
                        <span class="text-sm font-semibold text-zinc-900 dark:text-white">R {{ number_format($order->total, 2) }}</span>
                    </div>
                </a>
            @empty
                <div class="p-6"><x-empty-state icon="clipboard-document-list" title="No orders yet" description="This client has not placed an order." /></div>
            @endforelse
        </div>
    </x-card>

    <div class="grid gap-4 lg:grid-cols-2">
        <x-card title="Invoices" :padding="false">
            <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($this->invoices as $invoice)
                    <a href="{{ route('invoices.show', $invoice) }}" wire:navigate class="flex items-center justify-between gap-2 px-4 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                        <div>
                            <p class="text-sm font-medium text-zinc-900 dark:text-white">{{ $invoice->number }}</p>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">Due {{ $invoice->due_date->format('d M Y') }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <x-status-badge :status="$invoice->status" />
                            <span class="text-sm font-semibold text-zinc-900 dark:text-white">R {{ number_format($invoice->total, 2) }}</span>
                        </div>
                    </a>
                @empty
                    <div class="p-6"><x-empty-state icon="banknotes" title="No invoices" description="Invoices generated from orders will appear here." /></div>
                @endforelse
            </div>
        </x-card>

        <x-card title="Service tickets" :padding="false">
            <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($this->tickets as $ticket)
                    <div class="px-4 py-3">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-sm font-medium text-zinc-900 dark:text-white">{{ $ticket->subject }}</p>
                            <x-status-badge :status="$ticket->status" />
                        </div>
                        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">{{ $ticket->reference }} &middot; {{ $ticket->typeLabel() }}</p>
                    </div>
                @empty
                    <div class="p-6"><x-empty-state icon="ticket" title="No tickets" description="Returns and complaints are logged here." /></div>
                @endforelse
            </div>
        </x-card>
    </div>

    <flux:modal name="contact-form" class="md:w-96">
        <form wire:submit="saveContact" class="space-y-4">
            <flux:heading size="lg">Add contact</flux:heading>
            <flux:input wire:model="contact.name" label="Name" required autofocus />
            <flux:input wire:model="contact.position" label="Position" />
            <flux:input wire:model="contact.email" type="email" label="Email" />
            <flux:input wire:model="contact.phone" label="Phone" />
            <flux:checkbox wire:model="contact.is_primary" label="Primary contact" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">Add contact</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
