<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 dark:bg-zinc-900">
        @php
            $pendingApprovals = auth()->user()->can('approve-orders')
                ? \App\Models\Order::where('status', \App\Models\Order::PENDING_APPROVAL)->count()
                : 0;
        @endphp

        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.group heading="Overview" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        Dashboard
                    </flux:sidebar.item>
                </flux:sidebar.group>

                @can('view-clients')
                    <flux:sidebar.group heading="Sales" class="grid">
                        <flux:sidebar.item icon="building-storefront" :href="route('clients.index')" :current="request()->routeIs('clients.*')" wire:navigate>
                            Clients
                        </flux:sidebar.item>
                        @can('view-visits')
                            <flux:sidebar.item icon="map-pin" :href="route('visits.index')" :current="request()->routeIs('visits.*')" wire:navigate>
                                Visits
                            </flux:sidebar.item>
                        @endcan
                        @can('view-orders')
                            <flux:sidebar.item icon="clipboard-document-list" :href="route('orders.index')" :current="request()->routeIs('orders.index') || request()->routeIs('orders.show')" wire:navigate>
                                Orders
                            </flux:sidebar.item>
                        @endcan
                        @can('approve-orders')
                            <flux:sidebar.item icon="check-badge" :href="route('orders.approvals')" :current="request()->routeIs('orders.approvals')" wire:navigate>
                                <span class="flex w-full items-center justify-between gap-2">
                                    Approvals
                                    @if ($pendingApprovals > 0)
                                        <span class="rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">{{ $pendingApprovals }}</span>
                                    @endif
                                </span>
                            </flux:sidebar.item>
                        @endcan
                        @can('view-invoices')
                            <flux:sidebar.item icon="banknotes" :href="route('invoices.index')" :current="request()->routeIs('invoices.*')" wire:navigate>
                                Invoices
                            </flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endcan

                @can('view-inventory')
                    <flux:sidebar.group heading="Fulfilment" class="grid">
                        <flux:sidebar.item icon="archive-box" :href="route('inventory.index')" :current="request()->routeIs('inventory.*')" wire:navigate>
                            Inventory
                        </flux:sidebar.item>
                        @can('view-deliveries')
                            <flux:sidebar.item icon="truck" :href="route('deliveries.index')" :current="request()->routeIs('deliveries.*')" wire:navigate>
                                Deliveries
                            </flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endcan

                @can('view-tickets')
                    <flux:sidebar.group heading="Service" class="grid">
                        <flux:sidebar.item icon="ticket" :href="route('tickets.index')" :current="request()->routeIs('tickets.*')" wire:navigate>
                            Returns &amp; complaints
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan

                @if (auth()->user()->can('view-team') || auth()->user()->can('manage-catalog'))
                    <flux:sidebar.group heading="Administration" class="grid">
                        @can('manage-catalog')
                            <flux:sidebar.item icon="cube" :href="route('products.index')" :current="request()->routeIs('products.*')" wire:navigate>
                                Product catalogue
                            </flux:sidebar.item>
                        @endcan
                        @can('view-team')
                            <flux:sidebar.item icon="user-group" :href="route('team.index')" :current="request()->routeIs('team.*')" wire:navigate>
                                Team &amp; targets
                            </flux:sidebar.item>
                        @endcan
                    </flux:sidebar.group>
                @endif
            </flux:sidebar.nav>

            <flux:spacer />

            <div class="mx-2 mb-2 rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 dark:border-zinc-700 dark:bg-zinc-800/60">
                <p class="truncate text-xs font-medium text-zinc-900 dark:text-white">{{ auth()->user()->name }}</p>
                <p class="truncate text-[11px] text-zinc-500 dark:text-zinc-400">{{ auth()->user()->roleLabel() }}</p>
            </div>

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile header -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->roleLabel() }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            Settings
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full cursor-pointer" data-test="logout-button">
                            Log out
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
