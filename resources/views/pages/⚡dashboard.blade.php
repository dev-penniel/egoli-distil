<?php

use App\Models\Client;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\SalesTarget;
use App\Models\StockLevel;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component {
    #[Computed]
    public function currentUser(): User
    {
        return auth()->user();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<Order>
     */
    private function orderQuery()
    {
        return Order::query()->visibleTo($this->currentUser);
    }

    private function invoiceQuery()
    {
        $query = Invoice::query();

        if ($this->currentUser->isSalesRep()) {
            $query->whereHas('order', fn ($q) => $q->where('user_id', $this->currentUser->id));
        }

        return $query;
    }

    #[Computed]
    public function revenueThisMonth(): float
    {
        return (float) $this->orderQuery()
            ->whereBetween('placed_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->whereNotIn('status', [Order::DRAFT, Order::PENDING_APPROVAL, Order::REJECTED, Order::CANCELLED])
            ->sum('total');
    }

    #[Computed]
    public function revenueLastMonth(): float
    {
        return (float) $this->orderQuery()
            ->whereBetween('placed_at', [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()])
            ->whereNotIn('status', [Order::DRAFT, Order::PENDING_APPROVAL, Order::REJECTED, Order::CANCELLED])
            ->sum('total');
    }

    #[Computed]
    public function revenueChange(): ?int
    {
        if ($this->revenueLastMonth <= 0) {
            return $this->revenueThisMonth > 0 ? 100 : null;
        }

        return (int) round(($this->revenueThisMonth - $this->revenueLastMonth) / $this->revenueLastMonth * 100);
    }

    #[Computed]
    public function openOrderCount(): int
    {
        return $this->orderQuery()->open()->count();
    }

    #[Computed]
    public function pendingApprovals(): int
    {
        return $this->currentUser->can('approve-orders')
            ? Order::where('status', Order::PENDING_APPROVAL)->count()
            : 0;
    }

    #[Computed]
    public function outstandingTotal(): float
    {
        return (float) $this->invoiceQuery()->whereIn('status', [Invoice::UNPAID, Invoice::PARTIAL, Invoice::OVERDUE])->sum(\Illuminate\Support\Facades\DB::raw('total - amount_paid'));
    }

    #[Computed]
    public function overdueTotal(): float
    {
        return (float) $this->invoiceQuery()
            ->whereIn('status', [Invoice::UNPAID, Invoice::PARTIAL, Invoice::OVERDUE])
            ->whereDate('due_date', '<', now()->toDateString())
            ->sum(\Illuminate\Support\Facades\DB::raw('total - amount_paid'));
    }

    #[Computed]
    public function inTransitCount(): int
    {
        $query = Delivery::query()->where('status', Delivery::DISPATCHED);

        if ($this->currentUser->isSalesRep()) {
            $query->whereHas('order', fn ($q) => $q->where('user_id', $this->currentUser->id));
        }

        return $query->count();
    }

    #[Computed]
    public function clientCount(): int
    {
        return Client::query()->visibleTo($this->currentUser)->where('is_active', true)->count();
    }

    #[Computed]
    public function newClientCount(): int
    {
        return Client::query()->visibleTo($this->currentUser)
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();
    }

    #[Computed]
    public function lowStockLevels()
    {
        return StockLevel::query()
            ->with(['product', 'warehouse'])
            ->whereHas('warehouse', fn ($q) => $q->where('is_active', true))
            ->whereHas('product', fn ($q) => $q->where('is_active', true))
            ->get()
            ->filter(fn (StockLevel $level) => $level->isLow())
            ->sortBy(fn (StockLevel $level) => $level->available())
            ->values();
    }

    #[Computed]
    public function lowStockCount(): int
    {
        return $this->lowStockLevels->count();
    }

    #[Computed]
    public function recentOrders()
    {
        return $this->orderQuery()->with(['client', 'user'])->latest('placed_at')->limit(6)->get();
    }

    #[Computed]
    public function recentApprovals()
    {
        return Order::query()
            ->where('status', Order::PENDING_APPROVAL)
            ->with(['client', 'user'])
            ->oldest('placed_at')
            ->limit(5)
            ->get();
    }

    #[Computed]
    public function salesTrend(): array
    {
        $labels = [];
        $values = [];

        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonthsNoOverflow($i);
            $labels[] = $month->format('M');
            $values[] = round((float) $this->orderQuery()
                ->whereBetween('placed_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
                ->whereNotIn('status', [Order::DRAFT, Order::PENDING_APPROVAL, Order::REJECTED, Order::CANCELLED])
                ->sum('total'), 2);
        }

        return [
            'type' => 'line',
            'currency' => true,
            'data' => [
                'labels' => $labels,
                'datasets' => [[
                    'label' => 'Sales (incl. VAT)',
                    'data' => $values,
                    'borderColor' => '#1e40af',
                    'backgroundColor' => 'rgba(30, 64, 175, 0.08)',
                    'fill' => true,
                    'tension' => 0.35,
                    'pointRadius' => 3,
                    'pointBackgroundColor' => '#1e40af',
                ]],
            ],
            'options' => [
                'plugins' => ['legend' => ['display' => false]],
            ],
        ];
    }

    #[Computed]
    public function orderMix(): array
    {
        $counts = $this->orderQuery()
            ->whereIn('status', [Order::PENDING_APPROVAL, Order::APPROVED, Order::INVOICED, Order::PICKING, Order::PACKED, Order::DISPATCHED])
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $map = [
            Order::PENDING_APPROVAL => ['Pending approval', '#f59e0b'],
            Order::APPROVED => ['Approved', '#1d4ed8'],
            Order::INVOICED => ['Invoiced', '#4f46e5'],
            Order::PICKING => ['Picking', '#0ea5e9'],
            Order::PACKED => ['Packed', '#8b5cf6'],
            Order::DISPATCHED => ['In transit', '#d97706'],
        ];

        $labels = [];
        $values = [];
        $colors = [];

        foreach ($map as $status => [$label, $color]) {
            $count = (int) ($counts[$status] ?? 0);

            if ($count > 0) {
                $labels[] = $label;
                $values[] = $count;
                $colors[] = $color;
            }
        }

        if ($values === []) {
            $labels = ['No open orders'];
            $values = [1];
            $colors = ['#e4e4e7'];
        }

        return [
            'type' => 'doughnut',
            'data' => [
                'labels' => $labels,
                'datasets' => [[
                    'data' => $values,
                    'backgroundColor' => $colors,
                    'borderWidth' => 0,
                    'hoverOffset' => 4,
                ]],
            ],
            'options' => [
                'cutout' => '68%',
                'plugins' => ['legend' => ['position' => 'bottom']],
            ],
        ];
    }

    #[Computed]
    public function warehouseStock(): array
    {
        $rows = StockLevel::query()
            ->join('warehouses', 'warehouses.id', '=', 'stock_levels.warehouse_id')
            ->where('warehouses.is_active', true)
            ->select('warehouses.name')
            ->selectRaw('SUM(stock_levels.quantity) as on_hand')
            ->selectRaw('SUM(stock_levels.reserved_quantity) as reserved')
            ->groupBy('warehouses.id', 'warehouses.name')
            ->orderBy('warehouses.name')
            ->get();

        return [
            'type' => 'bar',
            'data' => [
                'labels' => $rows->pluck('name')->all(),
                'datasets' => [
                    [
                        'label' => 'On hand',
                        'data' => $rows->map(fn ($row) => (int) $row->on_hand - (int) $row->reserved)->all(),
                        'backgroundColor' => '#1e40af',
                        'borderRadius' => 4,
                    ],
                    [
                        'label' => 'Reserved',
                        'data' => $rows->map(fn ($row) => (int) $row->reserved)->all(),
                        'backgroundColor' => '#f59e0b',
                        'borderRadius' => 4,
                    ],
                ],
            ],
            'options' => [
                'plugins' => ['legend' => ['position' => 'bottom']],
            ],
        ];
    }

    #[Computed]
    public function leaderboard()
    {
        if (! $this->currentUser->can('view-team')) {
            return collect();
        }

        $period = now()->format('Y-m');

        return User::query()
            ->whereIn('role', [User::ROLE_INTERNAL_SALES, User::ROLE_DISTRIBUTION_SALES])
            ->where('is_active', true)
            ->get()
            ->map(function (User $rep) use ($period) {
                $achieved = (float) Order::query()
                    ->where('user_id', $rep->id)
                    ->whereBetween('placed_at', [now()->startOfMonth(), now()->endOfMonth()])
                    ->whereNotIn('status', [Order::DRAFT, Order::PENDING_APPROVAL, Order::REJECTED, Order::CANCELLED])
                    ->sum('total');

                $target = (float) (SalesTarget::where('user_id', $rep->id)->where('period', $period)->value('target_amount') ?? 0);

                return [
                    'rep' => $rep,
                    'achieved' => $achieved,
                    'target' => $target,
                    'percentage' => $target > 0 ? (int) round($achieved / $target * 100) : null,
                ];
            })
            ->sortByDesc('achieved')
            ->take(5)
            ->values();
    }

    #[Computed]
    public function recentTickets()
    {
        return Ticket::query()
            ->whereIn('status', [Ticket::OPEN, Ticket::IN_PROGRESS])
            ->with(['client', 'assignee'])
            ->latest()
            ->limit(4)
            ->get();
    }
}; ?>

<div class="space-y-5">
    <x-page-header
        :title="(now()->hour < 12 ? 'Good morning' : (now()->hour < 17 ? 'Good afternoon' : 'Good evening')).', '.explode(' ', auth()->user()->name)[0]"
        :description="'Here is what is happening across '.config('app.name').' today.'"
    >
        <x-slot name="actions">
            @can('create-orders')
                <flux:button variant="primary" icon="plus" :href="route('orders.create')" wire:navigate>New order</flux:button>
            @endcan
            @can('manage-clients')
                <flux:button icon="building-storefront" :href="route('clients.index')" wire:navigate>Clients</flux:button>
            @endcan
        </x-slot>
    </x-page-header>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat-card
            label="Sales this month"
            :value="'R '.number_format($this->revenueThisMonth, 0)"
            :hint="$this->revenueChange === null ? 'No prior month data' : ($this->revenueChange >= 0 ? '+' : '').$this->revenueChange.'% vs last month'"
            icon="chart-bar"
            tone="blue"
        />
        <x-stat-card
            label="Open orders"
            :value="number_format($this->openOrderCount)"
            hint="{{ $this->pendingApprovals > 0 ? $this->pendingApprovals.' awaiting approval' : 'No approvals waiting' }}"
            icon="clipboard-document-list"
            :tone="$this->pendingApprovals > 0 ? 'amber' : 'zinc'"
        />
        <x-stat-card
            label="Outstanding invoices"
            :value="'R '.number_format($this->outstandingTotal, 0)"
            :hint="$this->overdueTotal > 0 ? 'R '.number_format($this->overdueTotal, 0).' overdue' : 'Nothing overdue'"
            icon="banknotes"
            :tone="$this->overdueTotal > 0 ? 'red' : 'green'"
        />
        <x-stat-card
            label="Low stock lines"
            :value="number_format($this->lowStockCount)"
            hint="{{ $this->inTransitCount }} deliveries in transit"
            icon="exclamation-triangle"
            :tone="$this->lowStockCount > 0 ? 'amber' : 'green'"
        />
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <x-card title="Sales trend" description="Placed order value over the last six months" class="lg:col-span-2">
            <div class="h-64" x-data="chartCanvas(@js($this->salesTrend))" wire:ignore>
                <canvas x-ref="canvas"></canvas>
            </div>
        </x-card>

        <x-card title="Order pipeline" description="Open orders by workflow stage">
            <div class="h-64" x-data="chartCanvas(@js($this->orderMix))" wire:ignore>
                <canvas x-ref="canvas"></canvas>
            </div>
        </x-card>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <x-card title="Sales by warehouse" description="Available and reserved units" class="lg:col-span-2">
            <div class="h-64" x-data="chartCanvas(@js($this->warehouseStock))" wire:ignore>
                <canvas x-ref="canvas"></canvas>
            </div>
        </x-card>

        <x-card title="Client base" description="Active clients and recent growth">
            <div class="flex h-64 flex-col justify-center gap-4">
                <div class="text-center">
                    <p class="text-4xl font-semibold tracking-tight text-zinc-900 dark:text-white">{{ number_format($this->clientCount) }}</p>
                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">active clients</p>
                </div>
                <div class="rounded-lg bg-green-50 p-3 text-center dark:bg-green-500/10">
                    <p class="text-lg font-semibold text-green-700 dark:text-green-300">+{{ $this->newClientCount }}</p>
                    <p class="text-xs text-green-700/80 dark:text-green-300/80">new this month</p>
                </div>
            </div>
        </x-card>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <x-card title="Recent orders" description="Latest activity across the order book" class="lg:col-span-2">
            <div class="space-y-2">
                @forelse ($this->recentOrders as $order)
                    <a href="{{ route('orders.show', $order) }}" wire:navigate class="flex items-center justify-between gap-3 rounded-lg border border-zinc-100 p-3 transition hover:border-zinc-300 dark:border-zinc-800 dark:hover:border-zinc-600">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ $order->reference }}</span>
                                <x-status-badge :status="$order->status" />
                            </div>
                            <p class="mt-0.5 truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $order->client->name }} &middot; {{ $order->user->name }}</p>
                        </div>
                        <span class="shrink-0 text-sm font-semibold text-zinc-900 dark:text-white">R {{ number_format($order->total, 0) }}</span>
                    </a>
                @empty
                    <x-empty-state icon="clipboard-document-list" title="No orders yet" description="Orders placed by your team will appear here." />
                @endforelse
            </div>
        </x-card>

        <div class="space-y-4">
            @can('approve-orders')
                <x-card title="Approval exceptions" description="Orders that need a decision">
                    <div class="space-y-2">
                        @forelse ($this->recentApprovals as $order)
                            <a href="{{ route('orders.show', $order) }}" wire:navigate class="block rounded-lg border border-amber-200 bg-amber-50/60 p-3 dark:border-amber-500/30 dark:bg-amber-500/10">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ $order->reference }}</span>
                                    <span class="text-xs font-semibold text-amber-700 dark:text-amber-300">R {{ number_format($order->total, 0) }}</span>
                                </div>
                                <p class="mt-0.5 truncate text-xs text-zinc-600 dark:text-zinc-400">{{ $order->client->name }}</p>
                            </a>
                        @empty
                            <p class="text-sm text-zinc-500 dark:text-zinc-400">No approvals waiting.</p>
                        @endforelse
                    </div>
                </x-card>
            @endcan

            <x-card title="Low stock" description="At or below reorder level">
                <div class="space-y-2">
                    @forelse ($this->lowStockLevels->take(5) as $level)
                        <div class="flex items-center justify-between gap-2 text-sm">
                            <div class="min-w-0">
                                <p class="truncate font-medium text-zinc-900 dark:text-white">{{ $level->product->name }}</p>
                                <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $level->warehouse->name }}</p>
                            </div>
                            <span class="shrink-0 rounded-full bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-700 dark:bg-red-500/10 dark:text-red-300">{{ $level->available() }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-green-700 dark:text-green-300">All stock levels are healthy.</p>
                    @endforelse
                </div>
            </x-card>
        </div>
    </div>

    @can('view-team')
        <div class="grid gap-4 lg:grid-cols-3">
            <x-card title="Representative leaderboard" description="Sales placed this month" class="lg:col-span-2">
                <div class="space-y-3">
                    @forelse ($this->leaderboard as $index => $row)
                        <div class="flex items-center gap-3">
                            <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-xs font-semibold text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ $index + 1 }}</span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $row['rep']->name }}</p>
                                    <span class="shrink-0 text-sm font-semibold text-zinc-900 dark:text-white">R {{ number_format($row['achieved'], 0) }}</span>
                                </div>
                                <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800">
                                    <div class="h-full rounded-full bg-blue-700" style="width: {{ min(100, $row['percentage'] ?? 0) }}%"></div>
                                </div>
                                <p class="mt-0.5 text-[11px] text-zinc-500 dark:text-zinc-400">
                                    {{ $row['percentage'] === null ? 'No target set' : $row['percentage'].'% of R'.number_format($row['target'], 0).' target' }}
                                </p>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">No sales representatives yet.</p>
                    @endforelse
                </div>
            </x-card>

            <x-card title="Open service tickets" description="Returns and complaints">
                <div class="space-y-2">
                    @forelse ($this->recentTickets as $ticket)
                        <div class="rounded-lg border border-zinc-100 p-3 dark:border-zinc-800">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ $ticket->reference }}</span>
                                <x-status-badge :status="$ticket->priority" />
                            </div>
                            <p class="mt-1 truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $ticket->subject }}</p>
                            <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $ticket->client->name }}</p>
                        </div>
                    @empty
                        <p class="text-sm text-green-700 dark:text-green-300">No open tickets.</p>
                    @endforelse
                </div>
            </x-card>
        </div>
    @endcan
</div>
