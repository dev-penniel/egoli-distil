<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public const AUTO_APPROVAL_LIMIT = 50000.00;

    public const MAX_DISCOUNT_PERCENT = 10.00;

    public const VAT_RATE = 0.15;

    public function __construct(private readonly StockService $stock) {}

    /**
     * @param  array<int, array{product_id: int|string, quantity: int|string, discount_percent?: float|string}>  $lines
     */
    public function place(
        Client $client,
        Warehouse $warehouse,
        array $lines,
        User $user,
        ?string $notes = null,
        ?string $channel = null,
    ): Order {
        return DB::transaction(function () use ($client, $warehouse, $lines, $user, $notes, $channel) {
            $normalised = $this->normaliseLines($lines);

            $productIds = array_column($normalised, 'product_id');
            $products = Product::query()->whereIn('id', $productIds)->where('is_active', true)->get()->keyBy('id');

            if ($products->count() !== count(array_unique($productIds))) {
                throw ValidationException::withMessages(['items' => 'One or more selected products are unavailable.']);
            }

            $subtotal = 0.0;
            $discountTotal = 0.0;
            $prepared = [];

            foreach ($normalised as $line) {
                $product = $products->get($line['product_id']);
                $gross = round($product->sell_price * $line['quantity'], 2);
                $discount = round($gross * ($line['discount_percent'] / 100), 2);

                $subtotal += $gross;
                $discountTotal += $discount;

                $prepared[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'quantity' => $line['quantity'],
                    'unit_price' => $product->sell_price,
                    'discount_percent' => $line['discount_percent'],
                    'line_total' => round($gross - $discount, 2),
                ];
            }

            $tax = round(($subtotal - $discountTotal) * self::VAT_RATE, 2);

            $order = Order::create([
                'client_id' => $client->id,
                'user_id' => $user->id,
                'warehouse_id' => $warehouse->id,
                'channel' => $channel ?? ($user->isRole(User::ROLE_DISTRIBUTION_SALES) ? 'distribution' : 'internal'),
                'status' => Order::DRAFT,
                'subtotal' => $subtotal,
                'discount_total' => $discountTotal,
                'tax_total' => $tax,
                'total' => round($subtotal - $discountTotal + $tax, 2),
                'notes' => $notes,
                'placed_at' => now(),
            ]);

            $order->reference = 'ORD-'.now()->format('Y').'-'.str_pad((string) $order->id, 5, '0', STR_PAD_LEFT);
            $order->save();

            foreach ($prepared as $item) {
                $order->items()->create($item);
            }

            $order->unsetRelation('items');
            $this->stock->reserve($order, $user);

            $exceptions = $this->exceptionReasons($order, $client);
            $order->exception_reason = $exceptions ? implode(' ', $exceptions) : null;

            if ($exceptions === []) {
                $order->status = Order::APPROVED;
                $order->approved_at = now();
                $order->approved_by = null;
                $order->save();

                AuditLog::record('order.auto_approved', "Order {$order->reference} auto-approved on submission.", $order);
            } else {
                $order->status = Order::PENDING_APPROVAL;
                $order->save();

                AuditLog::record('order.submitted', "Order {$order->reference} submitted for approval.", $order, [
                    'exceptions' => $exceptions,
                ]);
            }

            return $order->fresh(['items', 'client', 'warehouse']);
        });
    }

    public function approve(Order $order, User $manager, ?string $notes = null): void
    {
        if ($order->status !== Order::PENDING_APPROVAL) {
            throw ValidationException::withMessages(['order' => 'Only orders pending approval can be approved.']);
        }

        $order->update([
            'status' => Order::APPROVED,
            'approved_by' => $manager->id,
            'approved_at' => now(),
            'approval_notes' => $notes,
        ]);

        AuditLog::record('order.approved', "Order {$order->reference} approved by {$manager->name}.", $order, [
            'notes' => $notes,
        ]);
    }

    public function reject(Order $order, User $manager, string $reason): void
    {
        if ($order->status !== Order::PENDING_APPROVAL) {
            throw ValidationException::withMessages(['order' => 'Only orders pending approval can be rejected.']);
        }

        DB::transaction(function () use ($order, $manager, $reason) {
            $this->stock->release($order, $manager);

            $order->update([
                'status' => Order::REJECTED,
                'approval_notes' => $reason,
            ]);

            AuditLog::record('order.rejected', "Order {$order->reference} rejected: {$reason}", $order, [
                'reason' => $reason,
                'manager' => $manager->name,
            ]);
        });
    }

    public function cancel(Order $order, User $user, string $reason): void
    {
        if (! $order->isCancellable()) {
            throw ValidationException::withMessages(['order' => 'This order can no longer be cancelled.']);
        }

        DB::transaction(function () use ($order, $user, $reason) {
            $this->stock->release($order, $user);

            $order->update(['status' => Order::CANCELLED]);

            AuditLog::record('order.cancelled', "Order {$order->reference} cancelled: {$reason}", $order, [
                'reason' => $reason,
            ]);
        });
    }

    public function startPicking(Order $order, User $user): void
    {
        $this->transition($order, [Order::APPROVED, Order::INVOICED], Order::PICKING, $user, 'Picking started');
    }

    public function markPacked(Order $order, User $user): void
    {
        $this->transition($order, [Order::PICKING], Order::PACKED, $user, 'Order packed');

        $order->delivery()->firstOrCreate([], ['status' => Delivery::PENDING]);
    }

    public function dispatch(Order $order, User $user, ?int $courierId = null, ?string $trackingNote = null): void
    {
        if ($order->status !== Order::PACKED) {
            throw ValidationException::withMessages(['order' => 'Pack the order before dispatching it.']);
        }

        if ($order->delivery && $order->delivery->courier_id === null && $courierId === null) {
            throw ValidationException::withMessages(['courier' => 'Assign a courier before dispatching.']);
        }

        DB::transaction(function () use ($order, $user, $courierId, $trackingNote) {
            $this->stock->consume($order, $user);

            $order->update([
                'status' => Order::DISPATCHED,
                'dispatched_at' => now(),
            ]);

            $delivery = $order->delivery()->firstOrCreate([], [
                'status' => Delivery::PENDING,
            ]);

            $delivery->update([
                'courier_id' => $courierId ?? $delivery->courier_id,
                'status' => Delivery::DISPATCHED,
                'dispatched_at' => now(),
                'tracking_note' => $trackingNote ?? $delivery->tracking_note,
            ]);

            AuditLog::record('order.dispatched', "Order {$order->reference} dispatched from {$order->warehouse->name}.", $order);
        });
    }

    public function markDelivered(Order $order, User $user, string $receivedBy, ?string $notes = null, ?string $proofPath = null): void
    {
        if ($order->status !== Order::DISPATCHED) {
            throw ValidationException::withMessages(['order' => 'Only dispatched orders can be marked delivered.']);
        }

        DB::transaction(function () use ($order, $user, $receivedBy, $notes, $proofPath) {
            $order->update([
                'status' => Order::DELIVERED,
                'delivered_at' => now(),
            ]);

            $order->delivery?->update([
                'status' => Delivery::DELIVERED,
                'delivered_at' => now(),
                'received_by' => $receivedBy,
                'pod_notes' => $notes,
                'proof_path' => $proofPath ?? $order->delivery->proof_path,
            ]);

            AuditLog::record('order.delivered', "Order {$order->reference} delivered and signed for by {$receivedBy}.", $order);
        });
    }

    /**
     * @return array<int, string>
     */
    public function exceptionReasons(Order $order, Client $client): array
    {
        $reasons = [];

        if ((float) $order->total > self::AUTO_APPROVAL_LIMIT) {
            $reasons[] = 'Order total exceeds the R'.number_format(self::AUTO_APPROVAL_LIMIT, 0).' auto-approval limit.';
        }

        foreach ($order->items as $item) {
            if ((float) $item->discount_percent > self::MAX_DISCOUNT_PERCENT) {
                $reasons[] = "A line discount exceeds ".rtrim(rtrim(number_format(self::MAX_DISCOUNT_PERCENT, 2), '0'), '.').'%.';
                break;
            }
        }

        if (! $client->is_active) {
            $reasons[] = 'The client account is inactive.';
        }

        if ((float) $client->credit_limit > 0) {
            $exposure = $client->outstandingBalance() + (float) $order->total;

            if ($exposure > (float) $client->credit_limit) {
                $reasons[] = 'The order exceeds the client credit limit.';
            }
        }

        return $reasons;
    }

    /**
     * @param  array<int, array{product_id: int|string, quantity: int|string, discount_percent?: float|string}>  $lines
     * @return array<int, array{product_id: int, quantity: int, discount_percent: float}>
     */
    private function normaliseLines(array $lines): array
    {
        $normalised = [];

        foreach ($lines as $line) {
            $productId = (int) ($line['product_id'] ?? 0);
            $quantity = (int) ($line['quantity'] ?? 0);
            $discount = (float) ($line['discount_percent'] ?? 0);

            if ($productId <= 0 || $quantity <= 0) {
                continue;
            }

            if ($discount < 0 || $discount > 100) {
                throw ValidationException::withMessages(['items' => 'Line discounts must be between 0 and 100%.']);
            }

            $normalised[] = [
                'product_id' => $productId,
                'quantity' => $quantity,
                'discount_percent' => round($discount, 2),
            ];
        }

        if ($normalised === []) {
            throw ValidationException::withMessages(['items' => 'Add at least one product to the order.']);
        }

        return $normalised;
    }

    private function transition(Order $order, array $from, string $to, User $user, string $label): void
    {
        if (! in_array($order->status, $from, true)) {
            throw ValidationException::withMessages(['order' => 'This order cannot move to that stage yet.']);
        }

        $order->update(['status' => $to]);

        AuditLog::record('order.'.$to, "{$label} for {$order->reference} by {$user->name}.", $order);
    }
}
