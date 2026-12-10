<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $role
 * @property string|null $phone
 * @property string|null $employee_code
 * @property bool $is_active
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'role', 'phone', 'employee_code', 'is_active'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    public const ROLE_OWNER = 'owner';

    public const ROLE_MANAGEMENT = 'management';

    public const ROLE_INTERNAL_SALES = 'internal_sales';

    public const ROLE_DISTRIBUTION_SALES = 'distribution_sales';

    public const ROLE_FINANCE = 'finance';

    public const ROLE_WAREHOUSE = 'warehouse';

    public const ROLE_PRODUCTION = 'production';

    public const ROLES = [
        self::ROLE_OWNER => 'Owner',
        self::ROLE_MANAGEMENT => 'Management',
        self::ROLE_INTERNAL_SALES => 'Internal sales',
        self::ROLE_DISTRIBUTION_SALES => 'Distribution sales',
        self::ROLE_FINANCE => 'Finance',
        self::ROLE_WAREHOUSE => 'Warehouse',
        self::ROLE_PRODUCTION => 'Production',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function isRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isManager(): bool
    {
        return $this->isRole(self::ROLE_OWNER, self::ROLE_MANAGEMENT);
    }

    public function isSalesRep(): bool
    {
        return $this->isRole(self::ROLE_INTERNAL_SALES, self::ROLE_DISTRIBUTION_SALES);
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? Str::headline($this->role);
    }

    public function canViewAllOrders(): bool
    {
        return ! $this->isSalesRep();
    }

    /**
     * @return HasMany<Client, $this>
     */
    public function assignedClients(): HasMany
    {
        return $this->hasMany(Client::class, 'assigned_rep_id');
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasMany<Visit, $this>
     */
    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    /**
     * @return HasMany<SalesTarget, $this>
     */
    public function salesTargets(): HasMany
    {
        return $this->hasMany(SalesTarget::class);
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
