<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class InvoicePdfController extends Controller
{
    public function download(Request $request, Invoice $invoice): Response
    {
        $this->authorise($request, $invoice);

        $invoice->load(['items', 'client', 'order']);

        $pdf = Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'company' => config('app.name'),
        ])->setPaper('a4');

        return $pdf->download("{$invoice->number}.pdf");
    }

    public function print(Request $request, Invoice $invoice): Response
    {
        $this->authorise($request, $invoice);

        $invoice->load(['items', 'client', 'order']);

        return response()->view('pdf.invoice-print', [
            'invoice' => $invoice,
            'company' => config('app.name'),
        ]);
    }

    private function authorise(Request $request, Invoice $invoice): void
    {
        abort_unless(Gate::allows('view-invoices'), 403);

        /** @var User $user */
        $user = $request->user();

        if ($user->isSalesRep() && $invoice->order?->user_id !== $user->id) {
            abort(403);
        }
    }
}
