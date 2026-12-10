<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Order extends Model
{
    public const DRAFT = 'draft';

    public const PENDING_APPROVAL = 'pending_approval';

    public const APPROVED = 'approved';

    public const INVOICED = 'invoiced';

    public const PICKING = 'picking';

    public const PACKED = 'packed';

    public const DISPATCHED = 'dispatched';

    public const DELIVERED = 'delivered';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [
        self::DRAFT => 'Draft',
        self::PENDING_APPROVAL => 'Pending approval',
        self::APPROVED => 'Approved',
        self::INVOICED => 'Invoiced',
        self::PICKING => 'Picking',
        self::PACKED => 'Packed',
        self::DISPATCHED => 'Dispatched',
        self::DELIVERED => 'Delivered',
        self::REJECTED => 'Rejected',
        self::CANCELLED => 'Cancelled',
    ];

    public const OPEN_STATUSES = [
        self::PENDING_APPROVAL,
        self::APPROVED,
        self::INVOICED,
        self::PICKING,
        self::PACKED,
        self::DISPATCHED,
    ];

    protected $fillable = [
        'reference',
        'client_id',
        'user_id',
        'warehouse_id',
        'channel',
        'status',
        'subtotal',
        'discount_total',
        'tax_total',
        'total',
        'notes',
        'exception_reason',
        'approval_notes',
        'approved_by',
        'approved_at',
        'placed_at',
        'dispatched_at',
        'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'approved_at' => 'datetime',
            'placed_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class);
    }

    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable')->latest();
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSalesRep()) {
            return $query->where('user_id', $user->id);
        }

        return $query;
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst(str_replace('_', ' ', $this->status));
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::DRAFT, self::PENDING_APPROVAL], true);
    }

    public function isCancellable(): bool
    {
        return in_array($this->status, [self::PENDING_APPROVAL, self::APPROVED], true);
    }

    public function canProgress(): bool
    {
        return in_array($this->status, [self::APPROVED, self::INVOICED, self::PICKING, self::PACKED], true);
    }

    public function channelLabel(): string
    {
        return $this->channel === 'distribution' ? 'Distribution' : 'Internal';
    }

    public function paidAmount(): float
    {
        return $this->invoice ? (float) $this->invoice->amount_paid : 0.0;
    }
}
