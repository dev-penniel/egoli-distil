<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesTarget extends Model
{
    protected $fillable = ['user_id', 'period', 'target_amount', 'notes'];

    protected function casts(): array
    {
        return ['target_amount' => 'decimal:2'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Sales achieved by the rep for this target period (order value placed).
     */
    public function achieved(): float
    {
        [$year, $month] = explode('-', $this->period);

        return (float) $this->user->orders()
            ->whereYear('placed_at', (int) $year)
            ->whereMonth('placed_at', (int) $month)
            ->whereNotIn('status', [Order::REJECTED, Order::CANCELLED, Order::DRAFT, Order::PENDING_APPROVAL])
            ->sum('total');
    }

    public function percentage(): int
    {
        if ((float) $this->target_amount <= 0) {
            return 0;
        }

        return (int) round($this->achieved() / (float) $this->target_amount * 100);
    }
}
