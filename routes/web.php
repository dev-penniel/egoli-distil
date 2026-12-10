<?php

use App\Http\Controllers\InvoicePdfController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check()
    ? redirect()->route('dashboard')
    : redirect()->route('login'))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    Route::livewire('clients', 'pages::clients.index')
        ->middleware('can:view-clients')
        ->name('clients.index');
    Route::livewire('clients/{client}', 'pages::clients.show')
        ->middleware('can:view-clients')
        ->name('clients.show');

    Route::livewire('visits', 'pages::visits.index')
        ->middleware('can:view-visits')
        ->name('visits.index');

    Route::livewire('orders', 'pages::orders.index')
        ->middleware('can:view-orders')
        ->name('orders.index');
    Route::livewire('orders/create', 'pages::orders.create')
        ->middleware('can:create-orders')
        ->name('orders.create');
    Route::livewire('orders/approvals', 'pages::orders.approvals')
        ->middleware('can:approve-orders')
        ->name('orders.approvals');
    Route::livewire('orders/{order}', 'pages::orders.show')
        ->middleware('can:view-orders')
        ->name('orders.show');

    Route::livewire('invoices', 'pages::invoices.index')
        ->middleware('can:view-invoices')
        ->name('invoices.index');
    Route::livewire('invoices/{invoice}', 'pages::invoices.show')
        ->middleware('can:view-invoices')
        ->name('invoices.show');
    Route::get('invoices/{invoice}/pdf', [InvoicePdfController::class, 'download'])
        ->middleware('can:view-invoices')
        ->name('invoices.pdf');
    Route::get('invoices/{invoice}/print', [InvoicePdfController::class, 'print'])
        ->middleware('can:view-invoices')
        ->name('invoices.print');

    Route::livewire('inventory', 'pages::inventory.index')
        ->middleware('can:view-inventory')
        ->name('inventory.index');

    Route::livewire('deliveries', 'pages::deliveries.index')
        ->middleware('can:view-deliveries')
        ->name('deliveries.index');

    Route::livewire('tickets', 'pages::tickets.index')
        ->middleware('can:view-tickets')
        ->name('tickets.index');

    Route::livewire('team', 'pages::team.index')
        ->middleware('can:view-team')
        ->name('team.index');

    Route::livewire('products', 'pages::products.index')
        ->middleware('can:manage-catalog')
        ->name('products.index');
});

require __DIR__.'/settings.php';
