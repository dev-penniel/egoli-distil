@php
    $company = config('distribution.company');
    $money = fn ($value) => 'R '.number_format((float) $value, 2);
@endphp

<div class="invoice">
    <table class="header" width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td width="60%">
                <div class="brand">{{ $company['name'] }}</div>
                <div class="muted">{{ $company['tagline'] }}</div>
                <div class="muted" style="margin-top:8px;">{{ $company['address'] }}</div>
                <div class="muted">{{ $company['email'] }} &middot; {{ $company['phone'] }}</div>
                <div class="muted">VAT {{ $company['vat_number'] }}</div>
            </td>
            <td width="40%" align="right">
                <div class="doc-title">TAX INVOICE</div>
                <div class="doc-number">{{ $invoice->number }}</div>
                <div class="muted">Issued {{ $invoice->issue_date->format('d M Y') }}</div>
                <div class="muted">Due {{ $invoice->due_date->format('d M Y') }}</div>
                <div style="margin-top:8px;">
                    <span class="status">{{ strtoupper($invoice->statusLabel()) }}</span>
                </div>
            </td>
        </tr>
    </table>

    <table class="parties" width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td width="55%">
                <div class="label">Bill to</div>
                <div class="party-name">{{ $invoice->client->name }}</div>
                @if ($invoice->client->address)<div class="muted">{{ $invoice->client->address }}</div>@endif
                <div class="muted">{{ trim(($invoice->client->city ?? '').' '.($invoice->client->province ?? '')) }}</div>
                @if ($invoice->client->email)<div class="muted">{{ $invoice->client->email }}</div>@endif
                @if ($invoice->client->phone)<div class="muted">{{ $invoice->client->phone }}</div>@endif
                @if ($invoice->client->code)<div class="muted">Account {{ $invoice->client->code }}</div>@endif
            </td>
            <td width="45%" align="right">
                <div class="label">Payment terms</div>
                <div class="party-name">{{ $invoice->client->payment_terms_days }} days</div>
                @if ($invoice->order)
                    <div class="muted" style="margin-top:8px;">Order {{ $invoice->order->reference }}</div>
                @endif
                <div class="label" style="margin-top:12px;">Balance due</div>
                <div class="balance">{{ $money($invoice->remaining()) }}</div>
            </td>
        </tr>
    </table>

    <table class="items" width="100%" cellpadding="0" cellspacing="0">
        <thead>
            <tr>
                <th align="left">Description</th>
                <th align="right" width="10%">Qty</th>
                <th align="right" width="18%">Unit price</th>
                <th align="right" width="18%">Line total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->items as $item)
                <tr>
                    <td>{{ $item->description }}</td>
                    <td align="right">{{ $item->quantity }}</td>
                    <td align="right">{{ $money($item->unit_price) }}</td>
                    <td align="right">{{ $money($item->line_total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals" width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td width="55%">
                <div class="label">Banking details</div>
                <div class="muted">{{ $company['bank'] }}</div>
                <div class="muted">Use {{ $invoice->number }} as your payment reference.</div>
            </td>
            <td width="45%">
                <table width="100%" cellpadding="0" cellspacing="0">
                    <tr><td class="muted">Subtotal</td><td align="right">{{ $money($invoice->subtotal) }}</td></tr>
                    <tr><td class="muted">Discount</td><td align="right">- {{ $money($invoice->discount_total) }}</td></tr>
                    <tr><td class="muted">VAT (15%)</td><td align="right">{{ $money($invoice->tax_total) }}</td></tr>
                    <tr><td class="total-label">Total</td><td align="right" class="total-value">{{ $money($invoice->total) }}</td></tr>
                    <tr><td class="muted">Paid</td><td align="right">- {{ $money($invoice->amount_paid) }}</td></tr>
                    <tr><td class="total-label">Balance</td><td align="right" class="total-value">{{ $money($invoice->remaining()) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="footer">
        Thank you for your business. Please pay by the due date. Queries: {{ $company['email'] }}.
    </div>
</div>
