<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class StockMovement extends Model
{
    protected $fillable = [
        'warehouse_id',
        'product_id',
        'user_id',
        'type',
        'quantity_change',
        'reserved_change',
        'reference_type',
        'reference_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity_change' => 'integer',
            'reserved_change' => 'integer',
        ];
    }

    public const TYPES = [
        'receipt' => 'Stock receipt',
        'transfer_in' => 'Transfer in',
        'transfer_out' => 'Transfer out',
        'adjustment' => 'Adjustment',
        'reservation' => 'Reservation',
        'release' => 'Reservation released',
        'sale' => 'Sale / dispatch',
        'damage' => 'Damaged stock',
        'return' => 'Customer return',
    ];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }
}
