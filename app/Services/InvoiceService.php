<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    public function generate(Order $order, User $user, ?Carbon $issueDate = null): Invoice
    {
        if (! in_array($order->status, [Order::APPROVED, Order::INVOICED], true)) {
            throw ValidationException::withMessages(['order' => 'Only approved orders can be invoiced.']);
        }

        if ($order->invoice) {
            return $order->invoice;
        }

        return DB::transaction(function () use ($order, $user, $issueDate) {
            $issue = $issueDate ?? now();
            $client = $order->client;

            $invoice = Invoice::create([
                'order_id' => $order->id,
                'client_id' => $order->client_id,
                'issued_by' => $user->id,
                'issue_date' => $issue->toDateString(),
                'due_date' => $issue->copy()->addDays($client->payment_terms_days)->toDateString(),
                'status' => Invoice::UNPAID,
                'subtotal' => $order->subtotal,
                'discount_total' => $order->discount_total,
                'tax_total' => $order->tax_total,
                'total' => $order->total,
                'amount_paid' => 0,
                'notes' => $order->notes,
            ]);

            $invoice->number = 'INV-'.$issue->format('Y').'-'.str_pad((string) $invoice->id, 5, '0', STR_PAD_LEFT);
            $invoice->save();

            foreach ($order->items as $item) {
                $invoice->items()->create([
                    'product_id' => $item->product_id,
                    'description' => $item->product_name,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'line_total' => $item->line_total,
                ]);
            }

            if ($order->status === Order::APPROVED) {
                $order->update(['status' => Order::INVOICED]);
            }

            AuditLog::record('invoice.created', "Invoice {$invoice->number} generated from {$order->reference}.", $invoice, [
                'total' => (float) $invoice->total,
                'due_date' => $invoice->due_date->toDateString(),
            ]);

            return $invoice->fresh(['items', 'client']);
        });
    }

    public function recordPayment(
        Invoice $invoice,
        User $user,
        float $amount,
        string $method,
        ?string $reference = null,
        ?string $paidAt = null,
        ?string $notes = null,
    ): Payment {
        $amount = round($amount, 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter a payment amount greater than zero.']);
        }

        if ($amount > $invoice->remaining() + 0.001) {
            throw ValidationException::withMessages([
                'amount' => 'Payment exceeds the outstanding amount of R'.number_format($invoice->remaining(), 2).'.',
            ]);
        }

        return DB::transaction(function () use ($invoice, $user, $amount, $method, $reference, $paidAt, $notes) {
            $payment = $invoice->payments()->create([
                'user_id' => $user->id,
                'amount' => $amount,
                'method' => $method,
                'reference' => $reference,
                'paid_at' => $paidAt ? Carbon::parse($paidAt) : now(),
                'notes' => $notes,
            ]);

            $invoice->refreshStatus();

            AuditLog::record('payment.recorded', "Payment of R".number_format($amount, 2)." recorded on {$invoice->number}.", $invoice, [
                'amount' => $amount,
                'method' => $method,
                'payment_id' => $payment->id,
            ]);

            return $payment;
        });
    }

    public function markEmailed(Invoice $invoice): void
    {
        $invoice->update(['emailed_at' => now()]);

        AuditLog::record('invoice.emailed', "Invoice {$invoice->number} emailed to {$invoice->client->email}.", $invoice);
    }
}
