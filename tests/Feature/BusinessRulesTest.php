<?php

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InvoiceService;
use App\Services\OrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function rulesUser(string $email): User
{
    return User::where('email', $email)->firstOrFail();
}

function rulesContext(string $clientName, string $sku): array
{
    return [
        Client::where('name', $clientName)->firstOrFail(),
        Warehouse::where('code', 'JHB')->firstOrFail(),
        Product::where('sku', $sku)->firstOrFail(),
    ];
}

test('an order within the approval limits is auto-approved and reserves stock', function () {
    [$client, $warehouse, $product] = rulesContext('Stellenbosch Wine Co', 'EG-GIN-750');
    $rep = rulesUser('rep@egoli.test');

    $before = StockLevel::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->value('reserved_quantity');

    $order = app(OrderService::class)->place($client, $warehouse, [
        ['product_id' => $product->id, 'quantity' => 4, 'discount_percent' => 0],
    ], $rep);

    expect($order->status)->toBe(Order::APPROVED);
    expect($order->exception_reason)->toBeNull();

    $after = StockLevel::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->value('reserved_quantity');
    expect($after)->toBe($before + 4);

    expect(StockMovement::where('reference_type', Order::class)->where('reference_id', $order->id)->where('type', 'reservation')->exists())->toBeTrue();
});

test('orders above the auto-approval limit are routed to management', function () {
    [$client, $warehouse, $product] = rulesContext('Stellenbosch Wine Co', 'EG-GIN-750');
    $rep = rulesUser('rep@egoli.test');

    $order = app(OrderService::class)->place($client, $warehouse, [
        ['product_id' => $product->id, 'quantity' => 200, 'discount_percent' => 0],
    ], $rep);

    expect($order->status)->toBe(Order::PENDING_APPROVAL);
    expect($order->exception_reason)->toContain('auto-approval limit');
});

test('line discounts above ten percent require approval', function () {
    [$client, $warehouse, $product] = rulesContext('Stellenbosch Wine Co', 'EG-GIN-750');
    $rep = rulesUser('rep@egoli.test');

    $order = app(OrderService::class)->place($client, $warehouse, [
        ['product_id' => $product->id, 'quantity' => 5, 'discount_percent' => 15],
    ], $rep);

    expect($order->status)->toBe(Order::PENDING_APPROVAL);
    expect($order->exception_reason)->toContain('discount');
});

test('an order larger than available stock is rejected and leaves no order behind', function () {
    [$client, $warehouse, $product] = rulesContext('Stellenbosch Wine Co', 'EG-GIN-750');
    $rep = rulesUser('rep@egoli.test');

    $countBefore = Order::count();
    $reservedBefore = (int) StockLevel::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->value('reserved_quantity');

    expect(fn () => app(OrderService::class)->place($client, $warehouse, [
        ['product_id' => $product->id, 'quantity' => 999999, 'discount_percent' => 0],
    ], $rep))->toThrow(ValidationException::class);

    expect(Order::count())->toBe($countBefore);

    $reservedAfter = (int) StockLevel::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->value('reserved_quantity');
    expect($reservedAfter)->toBe($reservedBefore);
});

test('a full payment settles the invoice and records an audit entry', function () {
    $finance = rulesUser('finance@egoli.test');
    $invoice = Invoice::query()
        ->whereIn('status', [Invoice::UNPAID, Invoice::PARTIAL, Invoice::OVERDUE])
        ->whereRaw('total > amount_paid')
        ->firstOrFail();

    app(InvoiceService::class)->recordPayment($invoice, $finance, $invoice->remaining(), 'eft', 'TEST-REF');

    $invoice->refresh();

    expect($invoice->status)->toBe(Invoice::PAID);
    expect((float) $invoice->amount_paid)->toEqual(round((float) $invoice->total, 2));
    expect($invoice->payments()->count())->toBeGreaterThan(0);
    expect($invoice->auditLogs()->where('action', 'payment.recorded')->exists())->toBeTrue();
});

test('a warehouse user cannot place orders', function () {
    $this->actingAs(rulesUser('warehouse@egoli.test'));

    $this->get('/orders/create')->assertForbidden();
});
