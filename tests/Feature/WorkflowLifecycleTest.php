<?php

use App\Models\Client;
use App\Models\Courier;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InvoiceService;
use App\Services\OrderService;
use App\Services\StockService;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function workflowUser(string $email): User
{
    return User::where('email', $email)->firstOrFail();
}

test('an approved order moves through invoice, picking, packing, dispatch and delivery', function () {
    $client = Client::where('name', 'Stellenbosch Wine Co')->firstOrFail();
    $warehouse = Warehouse::where('code', 'JHB')->firstOrFail();
    $product = Product::where('sku', 'EG-GIN-750')->firstOrFail();
    $rep = workflowUser('rep@egoli.test');
    $warehouseUser = workflowUser('warehouse@egoli.test');
    $finance = workflowUser('finance@egoli.test');

    $stock = StockLevel::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->firstOrFail();
    $quantityBefore = (int) $stock->quantity;
    $reservedBefore = (int) $stock->reserved_quantity;

    $order = app(OrderService::class)->place($client, $warehouse, [
        ['product_id' => $product->id, 'quantity' => 2, 'discount_percent' => 0],
    ], $rep);

    expect($order->status)->toBe(Order::APPROVED);

    $invoice = app(InvoiceService::class)->generate($order, $finance);
    expect($invoice->status)->toBe(Invoice::UNPAID);
    expect($invoice->number)->toStartWith('INV-');

    app(OrderService::class)->startPicking($order->refresh(), $warehouseUser);
    app(OrderService::class)->markPacked($order->refresh(), $warehouseUser);

    $order->refresh();
    expect($order->status)->toBe(Order::PACKED);
    expect($order->delivery)->not->toBeNull();

    $courier = Courier::query()->where('is_active', true)->firstOrFail();
    app(OrderService::class)->dispatch($order, $warehouseUser, $courier->id, 'Test tracking note');

    $order->refresh();
    expect($order->status)->toBe(Order::DISPATCHED);
    expect($order->delivery->status)->toBe(Delivery::DISPATCHED);

    $stock->refresh();
    expect((int) $stock->quantity)->toBe($quantityBefore - 2);
    expect((int) $stock->reserved_quantity)->toBe($reservedBefore);

    app(OrderService::class)->markDelivered($order, $warehouseUser, 'Store manager', 'Left at reception');

    $order->refresh();
    expect($order->status)->toBe(Order::DELIVERED);

    $delivery = $order->delivery->refresh();
    expect($delivery->status)->toBe(Delivery::DELIVERED);
    expect($delivery->received_by)->toBe('Store manager');

    expect(StockMovement::where('reference_type', Order::class)->where('reference_id', $order->id)->where('type', 'sale')->exists())->toBeTrue();
    expect($order->auditLogs()->where('action', 'order.dispatched')->exists())->toBeTrue();
    expect($order->auditLogs()->where('action', 'order.delivered')->exists())->toBeTrue();
});

test('warehouse receipts, adjustments, transfers and write-offs keep stock and movements in step', function () {
    $stock = app(StockService::class);
    $warehouse = Warehouse::where('code', 'JHB')->firstOrFail();
    $other = Warehouse::where('code', 'CPT')->firstOrFail();
    $product = Product::where('sku', 'EG-RUM-750')->firstOrFail();
    $user = workflowUser('warehouse@egoli.test');

    $level = StockLevel::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->firstOrFail();
    $start = (int) $level->quantity;
    $targetStart = (int) StockLevel::where('warehouse_id', $other->id)->where('product_id', $product->id)->value('quantity');

    $stock->receipt($warehouse, $product, 10, $user, 'Delivery from production');
    expect((int) $level->refresh()->quantity)->toBe($start + 10);

    $stock->transfer($warehouse, $other, $product, 4, $user, 'Rebalance stock');
    expect((int) $level->refresh()->quantity)->toBe($start + 6);

    $target = StockLevel::where('warehouse_id', $other->id)->where('product_id', $product->id)->firstOrFail();
    expect((int) $target->quantity)->toBe($targetStart + 4);

    $stock->adjust($warehouse, $product, $start + 3, $user, 'Stock take count');
    expect((int) $level->refresh()->quantity)->toBe($start + 3);

    $stock->damage($warehouse, $product, 2, $user, 'Broken bottles');
    expect((int) $level->refresh()->quantity)->toBe($start + 1);

    expect(StockMovement::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->where('type', 'receipt')->exists())->toBeTrue();
    expect(StockMovement::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->where('type', 'transfer_out')->exists())->toBeTrue();
    expect(StockMovement::where('warehouse_id', $other->id)->where('product_id', $product->id)->where('type', 'transfer_in')->exists())->toBeTrue();
    expect(StockMovement::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->where('type', 'damage')->exists())->toBeTrue();
});

test('a distribution rep can check in with GPS and file a visit report', function () {
    $rep = workflowUser('rep@egoli.test');
    $this->actingAs($rep);

    $visit = $rep->visits()->whereNull('check_in_at')->firstOrFail();

    \Livewire\Livewire::test('pages::visits.index')
        ->call('checkIn', $visit->id, -26.2041, 28.0473, 12.5)
        ->assertHasNoErrors();

    $visit->refresh();
    expect($visit->check_in_at)->not->toBeNull();
    expect((float) $visit->latitude)->toBe(-26.2041);
    expect($visit->status)->toBe(\App\Models\Visit::CHECKED_IN);
    expect(\App\Models\AuditLog::where('action', 'visit.checked_in')
        ->where('auditable_type', \App\Models\Visit::class)
        ->where('auditable_id', $visit->id)
        ->exists())->toBeTrue();
});
