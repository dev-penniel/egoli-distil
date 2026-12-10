<?php

namespace App\Providers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configurePermissions();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Central permission definitions. These gates are enforced in routes and
     * Livewire actions, not only in the navigation.
     */
    protected function configurePermissions(): void
    {
        $managers = [User::ROLE_OWNER, User::ROLE_MANAGEMENT];
        $sales = [User::ROLE_OWNER, User::ROLE_MANAGEMENT, User::ROLE_INTERNAL_SALES, User::ROLE_DISTRIBUTION_SALES];
        $finance = [User::ROLE_OWNER, User::ROLE_MANAGEMENT, User::ROLE_FINANCE];
        $warehouse = [User::ROLE_OWNER, User::ROLE_MANAGEMENT, User::ROLE_WAREHOUSE];
        $inventoryViewers = [...$warehouse, User::ROLE_FINANCE, User::ROLE_PRODUCTION];
        $clientViewers = [...$sales, User::ROLE_FINANCE, User::ROLE_WAREHOUSE];

        Gate::define('manage-users', fn (User $user) => $user->isRole(User::ROLE_OWNER));
        Gate::define('view-team', fn (User $user) => $user->isRole(...$managers));
        Gate::define('manage-catalog', fn (User $user) => $user->isRole(...$managers));

        Gate::define('view-clients', fn (User $user) => $user->isRole(...$clientViewers));
        Gate::define('manage-clients', fn (User $user) => $user->isRole(...$sales));

        $orderViewers = [...$sales, User::ROLE_FINANCE, User::ROLE_WAREHOUSE];
        $invoiceViewers = [...$finance, User::ROLE_INTERNAL_SALES, User::ROLE_DISTRIBUTION_SALES];
        $deliveryViewers = [...$sales, User::ROLE_WAREHOUSE, User::ROLE_FINANCE];
        $deliveryManagers = [...$warehouse, User::ROLE_FINANCE];
        $ticketManagers = [...$managers, User::ROLE_FINANCE, User::ROLE_WAREHOUSE];
        $visitViewers = [...$sales, User::ROLE_FINANCE];

        Gate::define('create-orders', fn (User $user) => $user->isRole(...$sales));
        Gate::define('view-orders', fn (User $user) => $user->isRole(...$orderViewers));
        Gate::define('approve-orders', fn (User $user) => $user->isRole(...$managers));
        Gate::define('fulfil-orders', fn (User $user) => $user->isRole(...$warehouse));

        Gate::define('view-invoices', fn (User $user) => $user->isRole(...$invoiceViewers));
        Gate::define('manage-invoices', fn (User $user) => $user->isRole(...$finance));

        Gate::define('view-inventory', fn (User $user) => $user->isRole(...$inventoryViewers));
        Gate::define('manage-inventory', fn (User $user) => $user->isRole(...$warehouse));

        Gate::define('view-deliveries', fn (User $user) => $user->isRole(...$deliveryViewers));
        Gate::define('manage-deliveries', fn (User $user) => $user->isRole(...$deliveryManagers));

        Gate::define('view-tickets', fn (User $user) => ! $user->isRole(User::ROLE_PRODUCTION));
        Gate::define('manage-tickets', fn (User $user) => $user->isRole(...$ticketManagers));

        Gate::define('manage-visits', fn (User $user) => $user->isRole(...$sales));
        Gate::define('view-visits', fn (User $user) => $user->isRole(...$visitViewers));
    }
}
