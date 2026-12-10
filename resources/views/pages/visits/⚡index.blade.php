<?php

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Product;
use App\Models\User;
use App\Models\Visit;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Client visits')] class extends Component {
    use WithFileUploads;

    public string $range = 'today';

    public string $repFilter = '';

    public bool $showVisitForm = false;

    public ?int $clientId = null;

    public string $visitDate = '';

    public string $visitNotes = '';

    public ?int $selectedVisitId = null;

    public bool $reportReadOnly = false;

    public string $reportNotes = '';

    public string $stockNotes = '';

    public string $merchandiseNotes = '';

    public string $competitorNotes = '';

    /** @var array<int, array{product_id: int|string|null, stock_count: int|string, notes: string}> */
    public array $scans = [];

    /** @var array<int, mixed> */
    public array $visitPhotos = [];

    public function mount(): void
    {
        $this->visitDate = now()->toDateString();
    }

    #[Computed]
    public function visits()
    {
        $query = Visit::query()->with(['client', 'user', 'scans']);

        if (auth()->user()->isSalesRep()) {
            $query->where('user_id', auth()->id());
        } elseif ($this->repFilter !== '') {
            $query->where('user_id', $this->repFilter);
        }

        return $query
            ->when($this->range === 'today', fn ($q) => $q->whereDate('visit_date', now()->toDateString()))
            ->when($this->range === 'upcoming', fn ($q) => $q->whereDate('visit_date', '>', now()->toDateString())->whereIn('status', [Visit::PLANNED, Visit::CHECKED_IN]))
            ->when($this->range === 'completed', fn ($q) => $q->where('status', Visit::COMPLETED))
            ->orderByDesc('visit_date')
            ->orderBy('id')
            ->limit(60)
            ->get();
    }

    #[Computed]
    public function clients()
    {
        return Client::query()
            ->visibleTo(auth()->user())
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function products()
    {
        return Product::active()->orderBy('name')->get();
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

    #[Computed]
    public function summary(): array
    {
        $base = Visit::query();

        if (auth()->user()->isSalesRep()) {
            $base->where('user_id', auth()->id());
        }

        return [
            'today' => (clone $base)->whereDate('visit_date', now()->toDateString())->count(),
            'completed' => (clone $base)->whereDate('visit_date', now()->toDateString())->where('status', Visit::COMPLETED)->count(),
            'checked_in' => (clone $base)->where('status', Visit::CHECKED_IN)->count(),
            'upcoming' => (clone $base)->whereDate('visit_date', '>', now()->toDateString())->where('status', Visit::PLANNED)->count(),
        ];
    }

    public function openVisitForm(): void
    {
        Gate::authorize('manage-visits');

        $this->resetValidation();
        $this->clientId = null;
        $this->visitDate = now()->toDateString();
        $this->visitNotes = '';
        $this->showVisitForm = true;
        Flux::modal('visit-form')->show();
    }

    public function scheduleVisit(): void
    {
        Gate::authorize('manage-visits');

        $validated = $this->validate([
            'clientId' => ['required', 'integer', 'exists:clients,id'],
            'visitDate' => ['required', 'date'],
            'visitNotes' => ['nullable', 'string', 'max:1000'],
        ]);

        $client = Client::query()->visibleTo(auth()->user())->findOrFail($validated['clientId']);

        Visit::create([
            'client_id' => $client->id,
            'user_id' => auth()->id(),
            'visit_date' => $validated['visitDate'],
            'status' => Visit::PLANNED,
            'notes' => $validated['visitNotes'] ?: null,
        ]);

        Flux::modal('visit-form')->close();
        Flux::toast(variant: 'success', text: 'Visit scheduled.');
    }

    public function checkIn(int $visitId, float $latitude, float $longitude, ?float $accuracy = null): void
    {
        Gate::authorize('manage-visits');

        $visit = $this->findVisit($visitId);

        if ($visit->check_in_at) {
            Flux::toast(variant: 'danger', text: 'This visit is already checked in.');
            return;
        }

        if (! is_finite($latitude) || ! is_finite($longitude) || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            Flux::toast(variant: 'danger', text: 'The GPS coordinates received were invalid.');
            return;
        }

        $visit->update([
            'status' => Visit::CHECKED_IN,
            'check_in_at' => now(),
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy' => $accuracy,
        ]);

        AuditLog::record('visit.checked_in', "GPS check-in at {$visit->client->name}.", $visit, [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy' => $accuracy,
        ]);

        Flux::toast(variant: 'success', text: 'Checked in with GPS at '.$visit->client->name.'.');
    }

    public function openReport(int $visitId): void
    {
        Gate::authorize('manage-visits');

        $visit = $this->findVisit($visitId);
        $visit->load('scans');

        $this->selectedVisitId = $visit->id;
        $this->reportReadOnly = $visit->status === Visit::COMPLETED;
        $this->reportNotes = $visit->notes ?? '';
        $this->stockNotes = $visit->stock_notes ?? '';
        $this->merchandiseNotes = $visit->merchandise_notes ?? '';
        $this->competitorNotes = $visit->competitor_notes ?? '';
        $this->scans = $visit->scans->map(fn ($scan) => [
            'product_id' => $scan->product_id,
            'stock_count' => $scan->stock_count,
            'notes' => $scan->notes ?? '',
        ])->all();

        if ($this->scans === []) {
            $this->scans = [['product_id' => null, 'stock_count' => 0, 'notes' => '']];
        }

        $this->visitPhotos = [];
        $this->resetValidation();
        Flux::modal('visit-report')->show();
    }

    public function addScan(): void
    {
        $this->scans[] = ['product_id' => null, 'stock_count' => 0, 'notes' => ''];
    }

    public function removeScan(int $index): void
    {
        unset($this->scans[$index]);
        $this->scans = array_values($this->scans);
    }

    public function saveReport(): void
    {
        Gate::authorize('manage-visits');

        if (! $this->selectedVisitId) {
            return;
        }

        $visit = $this->findVisit($this->selectedVisitId);

        $validated = $this->validate([
            'reportNotes' => ['nullable', 'string', 'max:2000'],
            'stockNotes' => ['nullable', 'string', 'max:2000'],
            'merchandiseNotes' => ['nullable', 'string', 'max:2000'],
            'competitorNotes' => ['nullable', 'string', 'max:2000'],
            'scans' => ['array'],
            'scans.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'scans.*.stock_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'scans.*.notes' => ['nullable', 'string', 'max:255'],
            'visitPhotos' => ['array', 'max:5'],
            'visitPhotos.*' => ['image', 'max:5120'],
        ]);

        $photos = $visit->photos ?? [];

        foreach ($this->visitPhotos as $photo) {
            $photos[] = $photo->store('visits', 'public');
        }

        $visit->update([
            'notes' => $validated['reportNotes'] ?: null,
            'stock_notes' => $validated['stockNotes'] ?: null,
            'merchandise_notes' => $validated['merchandiseNotes'] ?: null,
            'competitor_notes' => $validated['competitorNotes'] ?: null,
            'photos' => $photos,
            'status' => Visit::COMPLETED,
            'check_out_at' => now(),
            'check_in_at' => $visit->check_in_at ?? now(),
        ]);

        $visit->scans()->delete();

        foreach ($validated['scans'] ?? [] as $scan) {
            if (! $scan['product_id'] && ! $scan['notes']) {
                continue;
            }

            $product = $scan['product_id'] ? Product::find($scan['product_id']) : null;

            $visit->scans()->create([
                'product_id' => $product?->id,
                'product_name' => $product?->name ?? 'Other product',
                'stock_count' => (int) ($scan['stock_count'] ?? 0),
                'notes' => $scan['notes'] ?: null,
            ]);
        }

        AuditLog::record('visit.completed', "Visit report completed at {$visit->client->name}.", $visit, [
            'scans' => count($visit->scans),
            'photos' => count($photos),
        ]);

        Flux::modal('visit-report')->close();
        Flux::toast(variant: 'success', text: 'Visit report saved.');
    }

    private function findVisit(int $visitId): Visit
    {
        $query = Visit::query()->with(['client', 'user']);

        if (auth()->user()->isSalesRep()) {
            $query->where('user_id', auth()->id());
        }

        return $query->findOrFail($visitId);
    }
}; ?>

<div class="space-y-4">
    <x-page-header title="Client visits" description="Plan daily calls, check in with GPS, record store stock and complete your visit report.">
        <x-slot name="actions">
            @can('manage-clients')
                <flux:button icon="building-storefront" :href="route('clients.index')" wire:navigate>Register client</flux:button>
            @endcan
            @can('manage-visits')
                <flux:button variant="primary" icon="plus" wire:click="openVisitForm">Schedule visit</flux:button>
            @endcan
        </x-slot>
    </x-page-header>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat-card label="Visits today" :value="number_format($this->summary['today'])" icon="calendar-days" tone="blue" />
        <x-stat-card label="Completed today" :value="number_format($this->summary['completed'])" icon="check-badge" tone="green" />
        <x-stat-card label="Checked in" :value="number_format($this->summary['checked_in'])" icon="map-pin" tone="amber" />
        <x-stat-card label="Upcoming" :value="number_format($this->summary['upcoming'])" icon="clock" tone="zinc" />
    </div>

    <div class="flex flex-wrap items-center gap-2">
        @foreach (['today' => 'Today', 'upcoming' => 'Upcoming', 'completed' => 'Completed', 'all' => 'All visits'] as $value => $label)
            <button
                type="button"
                wire:click="$set('range', '{{ $value }}')"
                @class([
                    'rounded-full border px-3 py-1.5 text-sm font-medium transition',
                    'border-blue-700 bg-blue-700 text-white' => $range === $value,
                    'border-zinc-200 bg-white text-zinc-600 hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' => $range !== $value,
                ])
            >{{ $label }}</button>
        @endforeach

        @unless (auth()->user()->isSalesRep())
            <div class="ms-auto w-full sm:w-56">
                <flux:select wire:model.live="repFilter" placeholder="All representatives">
                    <flux:select.option value="">All representatives</flux:select.option>
                    @foreach ($this->reps as $rep)
                        <flux:select.option :value="$rep->id">{{ $rep->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        @endunless
    </div>

    <div class="space-y-3">
        @forelse ($this->visits as $visit)
            <x-card>
                <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $visit->client->name }}</span>
                            <x-status-badge :status="$visit->status" />
                        </div>
                        <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $visit->visit_date->format('D d M Y') }} · {{ $visit->user->name }}
                            @if ($visit->client->address) · {{ $visit->client->address }}@endif
                            @if ($visit->client->city), {{ $visit->client->city }}@endif
                        </p>

                        @if ($visit->check_in_at)
                            <p class="mt-2 text-xs text-zinc-600 dark:text-zinc-300">
                                Checked in {{ $visit->check_in_at->format('H:i') }}
                                @if ($visit->latitude && $visit->longitude)
                                    · <a href="https://www.google.com/maps?q={{ $visit->latitude }},{{ $visit->longitude }}" target="_blank" class="font-medium text-blue-700 hover:underline dark:text-blue-300">GPS {{ number_format((float) $visit->latitude, 5) }}, {{ number_format((float) $visit->longitude, 5) }}</a>
                                @endif
                            </p>
                        @endif

                        @if ($visit->merchandise_notes || $visit->stock_notes)
                            <p class="mt-1 line-clamp-2 text-xs text-zinc-500 dark:text-zinc-400">{{ $visit->merchandise_notes ?: $visit->stock_notes }}</p>
                        @endif

                        @if (count($visit->photos ?? []))
                            <div class="mt-2 flex gap-2">
                                @foreach (array_slice($visit->photos, 0, 4) as $photo)
                                    <a href="{{ Storage::disk('public')->url($photo) }}" target="_blank" class="block size-10 overflow-hidden rounded border border-zinc-200 dark:border-zinc-700">
                                        <img src="{{ Storage::disk('public')->url($photo) }}" alt="Visit photo" class="size-full object-cover" />
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="flex shrink-0 flex-wrap items-center gap-2">
                        @if ($visit->scans->count())
                            <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $visit->scans->count() }} stock scan(s)</span>
                        @endif

                        @if ($visit->status === \App\Models\Visit::PLANNED)
                            <button
                                type="button"
                                x-data="{ locating: false }"
                                x-on:click="
                                    locating = true;
                                    navigator.geolocation.getCurrentPosition(
                                        position => { $wire.checkIn({{ $visit->id }}, position.coords.latitude, position.coords.longitude, position.coords.accuracy); locating = false; },
                                        () => { alert('Location access is required for GPS check-in. Enable it in your browser and try again.'); locating = false; },
                                        { enableHighAccuracy: true, timeout: 12000 }
                                    );
                                "
                                x-bind:disabled="locating"
                                class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-800 disabled:opacity-60"
                            >
                                <span x-show="!locating">Check in</span>
                                <span x-show="locating" x-cloak>Locating…</span>
                            </button>
                            <flux:button size="sm" variant="ghost" icon="document-text" wire:click="openReport({{ $visit->id }})">Report</flux:button>
                        @elseif ($visit->status === \App\Models\Visit::CHECKED_IN)
                            <flux:button size="sm" variant="primary" icon="document-text" wire:click="openReport({{ $visit->id }})">Complete report</flux:button>
                        @else
                            <flux:button size="sm" icon="eye" wire:click="openReport({{ $visit->id }})">View report</flux:button>
                        @endif

                        <flux:button size="sm" variant="ghost" icon="plus" :href="route('orders.create', ['client' => $visit->client_id])" wire:navigate>Order</flux:button>
                    </div>
                </div>
            </x-card>
        @empty
            <x-empty-state icon="map-pin" title="No visits in this view" description="Schedule a client visit or switch the date range.">
                @can('manage-visits')
                    <flux:button size="sm" variant="primary" icon="plus" wire:click="openVisitForm">Schedule visit</flux:button>
                @endcan
            </x-empty-state>
        @endforelse
    </div>

    <flux:modal name="visit-form" class="md:w-[460px]">
        <form wire:submit="scheduleVisit" class="space-y-4">
            <div>
                <flux:heading size="lg">Schedule a visit</flux:heading>
                <flux:text class="mt-1">Plan your next client call.</flux:text>
            </div>
            <flux:select wire:model="clientId" label="Client" required>
                <flux:select.option value="">Choose a client</flux:select.option>
                @foreach ($this->clients as $client)
                    <flux:select.option :value="$client->id">{{ $client->name }}{{ $client->city ? ' — '.$client->city : '' }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="visitDate" type="date" label="Visit date" required />
            <flux:textarea wire:model="visitNotes" label="Purpose / notes" rows="2" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">Schedule visit</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="visit-report" class="md:w-[720px]">
        <form wire:submit="saveReport" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ $reportReadOnly ? 'Visit report' : 'Complete visit report' }}</flux:heading>
                <flux:text class="mt-1">Store stock takes, merchandising feedback and photos.</flux:text>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:textarea wire:model="reportNotes" label="Visit notes" rows="3" :disabled="$reportReadOnly" />
                <flux:textarea wire:model="merchandiseNotes" label="Merchandise update" rows="3" :disabled="$reportReadOnly" placeholder="Shelf placement, gondola ends, POS" />
                <flux:textarea wire:model="stockNotes" label="Store stock take" rows="3" :disabled="$reportReadOnly" placeholder="Overall stock position in store" />
                <flux:textarea wire:model="competitorNotes" label="Competitor activity" rows="3" :disabled="$reportReadOnly" />
            </div>

            <div>
                <div class="mb-2 flex items-center justify-between">
                    <p class="text-sm font-medium text-zinc-700 dark:text-zinc-300">Product stock scans</p>
                    @unless ($reportReadOnly)
                        <flux:button size="sm" variant="ghost" icon="plus" type="button" wire:click="addScan">Add product</flux:button>
                    @endunless
                </div>

                <div class="space-y-2">
                    @foreach ($scans as $index => $scan)
                        <div class="grid gap-2 sm:grid-cols-12" wire:key="scan-{{ $index }}">
                            <div class="sm:col-span-6">
                                <flux:select wire:model="scans.{{ $index }}.product_id" :disabled="$reportReadOnly" placeholder="Product">
                                    <flux:select.option value="">Choose product</flux:select.option>
                                    @foreach ($this->products as $product)
                                        <flux:select.option :value="$product->id">{{ $product->name }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            </div>
                            <div class="sm:col-span-2">
                                <flux:input wire:model="scans.{{ $index }}.stock_count" type="number" min="0" placeholder="Count" :disabled="$reportReadOnly" />
                            </div>
                            <div class="sm:col-span-3">
                                <flux:input wire:model="scans.{{ $index }}.notes" placeholder="Note" :disabled="$reportReadOnly" />
                            </div>
                            <div class="flex items-center sm:col-span-1">
                                @unless ($reportReadOnly)
                                    <flux:button size="sm" variant="ghost" icon="trash" type="button" wire:click="removeScan({{ $index }})" />
                                @endunless
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            @unless ($reportReadOnly)
                <div>
                    <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Photos</label>
                    <input type="file" wire:model="visitPhotos" multiple accept="image/*" class="block w-full text-sm text-zinc-500 file:mr-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-sm file:font-medium dark:file:bg-zinc-800 dark:file:text-zinc-200" />
                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Up to 5 photos of the shelf, display or store front.</p>
                    @error('visitPhotos.*')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
            @endunless

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ $reportReadOnly ? 'Close' : 'Cancel' }}</flux:button></flux:modal.close>
                @unless ($reportReadOnly)
                    <flux:button variant="primary" type="submit">Save &amp; complete visit</flux:button>
                @endunless
            </div>
        </form>
    </flux:modal>
</div>
