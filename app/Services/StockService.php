<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    public function stockFor(Warehouse $warehouse, Product $product, bool $lock = false): StockLevel
    {
        $query = StockLevel::query()
            ->where('warehouse_id', $warehouse->id)
            ->where('product_id', $product->id);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->firstOrCreate(
            ['warehouse_id' => $warehouse->id, 'product_id' => $product->id],
            ['quantity' => 0, 'reserved_quantity' => 0],
        );
    }

    public function record(
        Warehouse $warehouse,
        Product $product,
        ?User $user,
        string $type,
        int $quantityChange,
        int $reservedChange,
        ?Model $reference = null,
        ?string $notes = null,
    ): StockMovement {
        $stock = $this->stockFor($warehouse, $product, lock: true);

        $stock->quantity += $quantityChange;
        $stock->reserved_quantity += $reservedChange;

        if ($stock->quantity < 0 || $stock->reserved_quantity < 0) {
            throw ValidationException::withMessages([
                'stock' => "Stock for {$product->name} at {$warehouse->name} cannot go negative.",
            ]);
        }

        $stock->save();

        return StockMovement::create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'user_id' => $user?->id,
            'type' => $type,
            'quantity_change' => $quantityChange,
            'reserved_change' => $reservedChange,
            'reference_type' => $reference ? $reference::class : null,
            'reference_id' => $reference?->getKey(),
            'notes' => $notes,
        ]);
    }

    public function receipt(Warehouse $warehouse, Product $product, int $quantity, ?User $user, ?string $notes = null): StockMovement
    {
        return $this->record($warehouse, $product, $user, 'receipt', $quantity, 0, null, $notes);
    }

    public function adjust(Warehouse $warehouse, Product $product, int $newQuantity, ?User $user, ?string $notes = null): StockMovement
    {
        $stock = $this->stockFor($warehouse, $product, lock: true);
        $delta = $newQuantity - $stock->quantity;

        return $this->record($warehouse, $product, $user, 'adjustment', $delta, 0, null, $notes);
    }

    public function transfer(Warehouse $from, Warehouse $to, Product $product, int $quantity, ?User $user, ?string $notes = null): void
    {
        if ($from->id === $to->id) {
            throw ValidationException::withMessages(['transfer' => 'Choose two different warehouses.']);
        }

        $stock = $this->stockFor($from, $product, lock: true);

        if ($stock->available() < $quantity) {
            throw ValidationException::withMessages([
                'transfer' => "Only {$stock->available()} units of {$product->name} are available at {$from->name}.",
            ]);
        }

        $this->record($from, $product, $user, 'transfer_out', -$quantity, 0, null, $notes);
        $this->record($to, $product, $user, 'transfer_in', $quantity, 0, null, $notes);
    }

    public function damage(Warehouse $warehouse, Product $product, int $quantity, ?User $user, ?string $notes = null): StockMovement
    {
        $stock = $this->stockFor($warehouse, $product, lock: true);

        if ($stock->available() < $quantity) {
            throw ValidationException::withMessages([
                'damage' => "Only {$stock->available()} available units can be written off.",
            ]);
        }

        return $this->record($warehouse, $product, $user, 'damage', -$quantity, 0, null, $notes);
    }

    public function returnStock(Warehouse $warehouse, Product $product, int $quantity, ?User $user, ?string $notes = null): StockMovement
    {
        return $this->record($warehouse, $product, $user, 'return', $quantity, 0, null, $notes);
    }

    /**
     * Reserve stock for every line on an order. Throws before any changes if
     * one of the lines cannot be fulfilled from the selected warehouse.
     */
    public function reserve(Order $order, ?User $user = null): void
    {
        DB::transaction(function () use ($order, $user) {
            foreach ($order->items as $item) {
                $product = Product::find($item->product_id);

                if (! $product) {
                    throw ValidationException::withMessages([
                        'items' => 'A product on this order is no longer available.',
                    ]);
                }

                $stock = $this->stockFor($order->warehouse, $product, lock: true);

                if ($stock->available() < $item->quantity) {
                    throw ValidationException::withMessages([
                        'items' => "Insufficient stock for {$product->name}: {$stock->available()} available, {$item->quantity} requested.",
                    ]);
                }

                $this->record($order->warehouse, $product, $user, 'reservation', 0, $item->quantity, $order, "Reserved for {$order->reference}");
            }
        });
    }

    public function release(Order $order, ?User $user = null): void
    {
        DB::transaction(function () use ($order, $user) {
            foreach ($order->items as $item) {
                $product = Product::find($item->product_id);

                if (! $product) {
                    continue;
                }

                $this->record($order->warehouse, $product, $user, 'release', 0, -$item->quantity, $order, "Reservation released for {$order->reference}");
            }
        });
    }

    public function consume(Order $order, ?User $user = null): void
    {
        DB::transaction(function () use ($order, $user) {
            foreach ($order->items as $item) {
                $product = Product::find($item->product_id);

                if (! $product) {
                    continue;
                }

                $this->record($order->warehouse, $product, $user, 'sale', -$item->quantity, -$item->quantity, $order, "Dispatched on {$order->reference}");
            }
        });
    }
}
