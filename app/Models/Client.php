<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    protected $fillable = [
        'code',
        'name',
        'type',
        'contact_name',
        'email',
        'phone',
        'address',
        'city',
        'province',
        'credit_limit',
        'payment_terms_days',
        'assigned_rep_id',
        'notes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:2',
            'payment_terms_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public const TYPES = [
        'retail' => 'Retail store',
        'wholesale' => 'Wholesale',
        'on_trade' => 'On-trade (bar/restaurant)',
        'hotel' => 'Hotel / lodge',
        'distributor' => 'Distributor',
    ];

    public function rep(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_rep_id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(ClientContact::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isRole(User::ROLE_DISTRIBUTION_SALES)) {
            return $query->where('assigned_rep_id', $user->id);
        }

        return $query;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function outstandingBalance(): float
    {
        return (float) $this->invoices()
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->sum(\Illuminate\Support\Facades\DB::raw('total - amount_paid'));
    }

    public function lifetimeSales(): float
    {
        return (float) $this->orders()
            ->whereNotIn('status', ['cancelled', 'rejected', 'draft', 'pending_approval'])
            ->sum('total');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }
}
