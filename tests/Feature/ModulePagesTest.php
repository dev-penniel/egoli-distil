<?php

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function demoUser(string $email): User
{
    return User::where('email', $email)->firstOrFail();
}

test('owner can open every module page', function () {
    $this->actingAs(demoUser('owner@egoli.test'));

    $routes = [
        '/dashboard',
        '/clients',
        '/visits',
        '/orders',
        '/orders/create',
        '/orders/approvals',
        '/invoices',
        '/inventory',
        '/deliveries',
        '/tickets',
        '/team',
        '/products',
    ];

    foreach ($routes as $uri) {
        $this->get($uri)->assertOk();
    }
});

test('detail pages render for the owner', function () {
    $this->actingAs(demoUser('owner@egoli.test'));

    $order = Order::where('status', Order::DELIVERED)->firstOrFail();
    $invoice = Invoice::whereNotNull('order_id')->firstOrFail();
    $client = Client::firstOrFail();

    $this->get(route('orders.show', $order))->assertOk();
    $this->get(route('invoices.show', $invoice))->assertOk();
    $this->get(route('clients.show', $client))->assertOk();
});

test('distribution rep only sees their own orders and cannot open another rep order', function () {
    $rep = demoUser('rep@egoli.test');
    $this->actingAs($rep);

    $own = Order::where('user_id', $rep->id)->firstOrFail();
    $other = Order::where('user_id', '!=', $rep->id)->firstOrFail();

    $this->get(route('orders.show', $own))->assertOk();
    $this->get(route('orders.show', $other))->assertForbidden();
});

test('production user is blocked from orders', function () {
    $this->actingAs(demoUser('production@egoli.test'));

    $this->get('/orders')->assertForbidden();
    $this->get('/tickets')->assertForbidden();
});

test('invoice pdf and print endpoints respond', function () {
    $this->actingAs(demoUser('finance@egoli.test'));

    $invoice = Invoice::firstOrFail();

    $this->get(route('invoices.pdf', $invoice))->assertOk();
    $this->get(route('invoices.print', $invoice))->assertOk();
});
