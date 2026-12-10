<?php

use App\Models\Order;
use App\Models\SalesTarget;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Team & targets')] class extends Component {
    public string $period = '';

    public ?int $targetUserId = null;

    public string $targetAmount = '';

    public string $targetNotes = '';

    public ?int $editingUserId = null;

    public bool $showUserForm = false;

    /** @var array<string, mixed> */
    public array $userForm = [
        'name' => '',
        'email' => '',
        'role' => 'internal_sales',
        'phone' => '',
        'employee_code' => '',
        'password' => '',
        'is_active' => true,
    ];

    public function mount(): void
    {
        $this->period = now()->format('Y-m');
    }

    #[Computed]
    public function reps()
    {
        return User::query()
            ->whereIn('role', [User::ROLE_INTERNAL_SALES, User::ROLE_DISTRIBUTION_SALES])
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function users()
    {
        return User::query()->orderBy('name')->get();
    }

    #[Computed]
    public function performance()
    {
        return $this->reps->map(function (User $rep) {
            $orders = Order::query()
                ->where('user_id', $rep->id)
                ->whereYear('placed_at', (int) substr($this->period, 0, 4))
                ->whereMonth('placed_at', (int) substr($this->period, 5, 2))
                ->whereNotIn('status', [Order::DRAFT, Order::PENDING_APPROVAL, Order::REJECTED, Order::CANCELLED]);

            $achieved = (float) (clone $orders)->sum('total');
            $target = (float) (SalesTarget::where('user_id', $rep->id)->where('period', $this->period)->value('target_amount') ?? 0);

            return [
                'rep' => $rep,
                'orders' => (clone $orders)->count(),
                'achieved' => $achieved,
                'target' => $target,
                'percentage' => $target > 0 ? (int) round($achieved / $target * 100) : null,
            ];
        })->sortByDesc('achieved')->values();
    }

    #[Computed]
    public function targetSummary(): array
    {
        $target = (float) SalesTarget::where('period', $this->period)->sum('target_amount');
        $achieved = (float) collect($this->performance)->sum('achieved');

        return [
            'target' => $target,
            'achieved' => $achieved,
            'percentage' => $target > 0 ? (int) round($achieved / $target * 100) : null,
        ];
    }

    public function openTarget(int $userId): void
    {
        Gate::authorize('view-team');

        $this->targetUserId = $userId;
        $this->targetAmount = (string) (SalesTarget::where('user_id', $userId)->where('period', $this->period)->value('target_amount') ?? '');
        $this->targetNotes = (string) (SalesTarget::where('user_id', $userId)->where('period', $this->period)->value('notes') ?? '');
        $this->resetValidation();
        Flux::modal('target-form')->show();
    }

    public function saveTarget(): void
    {
        Gate::authorize('view-team');

        $validated = $this->validate([
            'targetUserId' => ['required', 'integer', 'exists:users,id'],
            'period' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'targetAmount' => ['required', 'numeric', 'min:0'],
            'targetNotes' => ['nullable', 'string', 'max:255'],
        ]);

        SalesTarget::updateOrCreate(
            ['user_id' => $validated['targetUserId'], 'period' => $validated['period']],
            ['target_amount' => $validated['targetAmount'], 'notes' => $validated['targetNotes'] ?: null],
        );

        Flux::modal('target-form')->close();
        Flux::toast(variant: 'success', text: 'Sales target saved.');
    }

    public function openUserForm(?int $userId = null): void
    {
        Gate::authorize('manage-users');

        $this->resetValidation();
        $this->editingUserId = $userId;

        if ($userId) {
            $user = User::findOrFail($userId);
            $this->userForm = [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'phone' => $user->phone ?? '',
                'employee_code' => $user->employee_code ?? '',
                'password' => '',
                'is_active' => $user->is_active,
            ];
        } else {
            $this->userForm = [
                'name' => '',
                'email' => '',
                'role' => User::ROLE_INTERNAL_SALES,
                'phone' => '',
                'employee_code' => '',
                'password' => '',
                'is_active' => true,
            ];
        }

        $this->showUserForm = true;
        Flux::modal('user-form')->show();
    }

    public function saveUser(): void
    {
        Gate::authorize('manage-users');

        $rules = [
            'userForm.name' => ['required', 'string', 'max:255'],
            'userForm.email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->editingUserId)],
            'userForm.role' => ['required', 'in:'.implode(',', array_keys(User::ROLES))],
            'userForm.phone' => ['nullable', 'string', 'max:50'],
            'userForm.employee_code' => ['nullable', 'string', 'max:30', Rule::unique('users', 'employee_code')->ignore($this->editingUserId)],
            'userForm.password' => [$this->editingUserId ? 'nullable' : 'required', 'string', 'min:8'],
            'userForm.is_active' => ['boolean'],
        ];

        $validated = $this->validate($rules)['userForm'];

        if ($this->editingUserId === auth()->id() && ! $validated['is_active']) {
            $this->addError('userForm.is_active', 'You cannot deactivate your own account.');
            return;
        }

        if ($validated['password'] === '') {
            unset($validated['password']);
        }

        if ($this->editingUserId) {
            $user = User::findOrFail($this->editingUserId);
            $user->update($validated);
            $message = 'User updated.';
        } else {
            $user = User::create($validated);
            $user->forceFill(['email_verified_at' => now()])->save();
            $message = 'User created.';
        }

        Flux::modal('user-form')->close();
        Flux::toast(variant: 'success', text: $message);
    }
}; ?>

<div class="space-y-4">
    <x-page-header title="Team & targets" description="Representative performance, monthly sales targets and system access.">
        <x-slot name="actions">
            <flux:input wire:model.live="period" type="month" class="w-40" />
            @can('manage-users')
                <flux:button variant="primary" icon="user-plus" wire:click="openUserForm">Add user</flux:button>
            @endcan
        </x-slot>
    </x-page-header>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat-card label="Team members" :value="number_format($this->users->count())" icon="user-group" tone="zinc" />
        <x-stat-card label="Sales representatives" :value="number_format($this->reps->count())" icon="identification" tone="blue" />
        <x-stat-card label="Monthly target" :value="'R '.number_format($this->targetSummary['target'], 0)" icon="flag" tone="amber" />
        <x-stat-card label="Achieved" :value="'R '.number_format($this->targetSummary['achieved'], 0)" :hint="$this->targetSummary['percentage'] !== null ? $this->targetSummary['percentage'].'% of target' : 'No targets set'" icon="chart-bar" :tone="($this->targetSummary['percentage'] ?? 0) >= 100 ? 'green' : 'blue'" />
    </div>

    <x-card title="Representative performance" :description="'Sales placed in '.$period" :padding="false">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="border-b border-zinc-200 bg-zinc-50 text-left text-[11px] uppercase tracking-wide text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800/50 dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-2 font-semibold">Representative</th>
                        <th class="px-3 py-2 text-right font-semibold">Orders</th>
                        <th class="px-3 py-2 text-right font-semibold">Achieved</th>
                        <th class="px-3 py-2 text-right font-semibold">Target</th>
                        <th class="px-3 py-2 font-semibold">Progress</th>
                        <th class="px-4 py-2 text-right font-semibold">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @forelse ($this->performance as $row)
                        <tr>
                            <td class="px-4 py-3">
                                <p class="font-medium text-zinc-900 dark:text-white">{{ $row['rep']->name }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $row['rep']->roleLabel() }}</p>
                            </td>
                            <td class="px-3 py-3 text-right text-zinc-700 dark:text-zinc-300">{{ $row['orders'] }}</td>
                            <td class="px-3 py-3 text-right font-medium text-zinc-900 dark:text-white">R {{ number_format($row['achieved'], 0) }}</td>
                            <td class="px-3 py-3 text-right text-zinc-500 dark:text-zinc-400">{{ $row['target'] > 0 ? 'R '.number_format($row['target'], 0) : '—' }}</td>
                            <td class="px-3 py-3">
                                @if ($row['percentage'] !== null)
                                    <div class="flex items-center gap-2">
                                        <div class="h-1.5 w-24 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800">
                                            <div class="h-full rounded-full {{ $row['percentage'] >= 100 ? 'bg-green-600' : 'bg-blue-700' }}" style="width: {{ min(100, $row['percentage']) }}%"></div>
                                        </div>
                                        <span class="text-xs font-medium text-zinc-600 dark:text-zinc-300">{{ $row['percentage'] }}%</span>
                                    </div>
                                @else
                                    <span class="text-xs text-zinc-400">No target</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openTarget({{ $row['rep']->id }})">Target</flux:button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">No sales representatives yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>

    <x-card title="System users" description="Roles and access control" :padding="false">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="border-b border-zinc-200 bg-zinc-50 text-left text-[11px] uppercase tracking-wide text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800/50 dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-2 font-semibold">User</th>
                        <th class="px-3 py-2 font-semibold">Role</th>
                        <th class="px-3 py-2 font-semibold">Contact</th>
                        <th class="px-3 py-2 font-semibold">Status</th>
                        <th class="px-4 py-2 text-right font-semibold">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($this->users as $user)
                        <tr>
                            <td class="px-4 py-3">
                                <p class="font-medium text-zinc-900 dark:text-white">{{ $user->name }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $user->email }}</p>
                            </td>
                            <td class="px-3 py-3"><span class="rounded-full bg-blue-50 px-2 py-0.5 text-xs font-medium text-blue-700 dark:bg-blue-500/10 dark:text-blue-300">{{ $user->roleLabel() }}</span></td>
                            <td class="px-3 py-3 text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $user->phone ?: '—' }}<br>{{ $user->employee_code ?: 'No employee code' }}
                            </td>
                            <td class="px-3 py-3">
                                <x-status-badge :status="$user->is_active ? 'completed' : 'cancelled'" :label="$user->is_active ? 'Active' : 'Suspended'" />
                            </td>
                            <td class="px-4 py-3 text-right">
                                @can('manage-users')
                                    <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openUserForm({{ $user->id }})" />
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-card>

    <flux:modal name="target-form" class="md:w-96">
        <form wire:submit="saveTarget" class="space-y-4">
            <div>
                <flux:heading size="lg">Set sales target</flux:heading>
                <flux:text class="mt-1">Target period: {{ $period }}</flux:text>
            </div>
            <flux:input wire:model="targetAmount" type="number" step="0.01" min="0" label="Target amount (R)" required />
            <flux:input wire:model="targetNotes" label="Notes" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">Save target</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="user-form" class="md:w-[520px]">
        <form wire:submit="saveUser" class="space-y-4">
            <div>
                <flux:heading size="lg">{{ $editingUserId ? 'Edit user' : 'Add user' }}</flux:heading>
                <flux:text class="mt-1">Role determines which modules and actions are available.</flux:text>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="userForm.name" label="Full name" required />
                <flux:input wire:model="userForm.email" type="email" label="Email" required />
                <flux:select wire:model="userForm.role" label="Role">
                    @foreach (\App\Models\User::ROLES as $value => $label)
                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="userForm.phone" label="Phone" />
                <flux:input wire:model="userForm.employee_code" label="Employee code" />
                <flux:input wire:model="userForm.password" type="password" :label="$editingUserId ? 'New password (optional)' : 'Password'" :required="! $editingUserId" />
                <div class="flex items-end pb-1">
                    <flux:checkbox wire:model="userForm.is_active" label="Active account" />
                </div>
            </div>
            @error('userForm.is_active')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancel</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">{{ $editingUserId ? 'Save user' : 'Create user' }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
