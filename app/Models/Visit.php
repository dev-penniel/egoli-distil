<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Visit extends Model
{
    public const PLANNED = 'planned';

    public const CHECKED_IN = 'checked_in';

    public const COMPLETED = 'completed';

    public const MISSED = 'missed';

    public const STATUSES = [
        self::PLANNED => 'Planned',
        self::CHECKED_IN => 'Checked in',
        self::COMPLETED => 'Completed',
        self::MISSED => 'Missed',
    ];

    protected $fillable = [
        'client_id',
        'user_id',
        'order_id',
        'visit_date',
        'status',
        'check_in_at',
        'check_out_at',
        'latitude',
        'longitude',
        'accuracy',
        'notes',
        'stock_notes',
        'merchandise_notes',
        'competitor_notes',
        'photos',
    ];

    protected function casts(): array
    {
        return [
            'visit_date' => 'date',
            'check_in_at' => 'datetime',
            'check_out_at' => 'datetime',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'accuracy' => 'decimal:2',
            'photos' => 'array',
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

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function scans(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(VisitScan::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }
}
