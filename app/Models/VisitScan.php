<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitScan extends Model
{
    protected $fillable = ['visit_id', 'product_id', 'product_name', 'stock_count', 'notes'];

    protected function casts(): array
    {
        return ['stock_count' => 'integer'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
