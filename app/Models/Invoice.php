<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Invoice extends Model
{
    public const UNPAID = 'unpaid';

    public const PARTIAL = 'partial';

    public const PAID = 'paid';

    public const OVERDUE = 'overdue';

    public const STATUSES = [
        self::UNPAID => 'Unpaid',
        self::PARTIAL => 'Partially paid',
        self::PAID => 'Paid',
        self::OVERDUE => 'Overdue',
    ];

    protected $fillable = [
        'number',
        'order_id',
        'client_id',
        'issued_by',
        'issue_date',
        'due_date',
        'status',
        'subtotal',
        'discount_total',
        'tax_total',
        'total',
        'amount_paid',
        'notes',
        'emailed_at',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'due_date' => 'date',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'emailed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable')->latest();
    }

    public function remaining(): float
    {
        return max(0, (float) $this->total - (float) $this->amount_paid);
    }

    public function isOverdue(): bool
    {
        return $this->remaining() > 0 && $this->due_date->isPast();
    }

    public function refreshStatus(): void
    {
        $paid = (float) $this->payments()->sum('amount');
        $total = (float) $this->total;

        $this->amount_paid = $paid;

        $this->status = match (true) {
            $paid + 0.001 >= $total && $total > 0 => self::PAID,
            $paid > 0 => self::PARTIAL,
            $this->due_date->isPast() => self::OVERDUE,
            default => self::UNPAID,
        };

        $this->save();
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }
}
