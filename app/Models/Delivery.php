<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Delivery extends Model
{
    public const PENDING = 'pending';

    public const ASSIGNED = 'assigned';

    public const DISPATCHED = 'dispatched';

    public const DELIVERED = 'delivered';

    public const FAILED = 'failed';

    public const STATUSES = [
        self::PENDING => 'Pending',
        self::ASSIGNED => 'Assigned',
        self::DISPATCHED => 'In transit',
        self::DELIVERED => 'Delivered',
        self::FAILED => 'Failed',
    ];

    protected $fillable = [
        'order_id',
        'courier_id',
        'status',
        'scheduled_date',
        'dispatched_at',
        'delivered_at',
        'received_by',
        'pod_notes',
        'proof_path',
        'tracking_note',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'dispatched_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }
}
