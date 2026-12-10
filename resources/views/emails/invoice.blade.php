<x-mail::message>
# Invoice {{ $invoice->number }}

Dear {{ $invoice->client->name }},

Please find your invoice from {{ config('distribution.company.name') }} attached to this email.

<x-mail::table>
| Invoice | Issued | Due | Total | Balance |
|:--------|:-------|:----|------:|--------:|
| {{ $invoice->number }} | {{ $invoice->issue_date->format('d M Y') }} | {{ $invoice->due_date->format('d M Y') }} | R {{ number_format($invoice->total, 2) }} | R {{ number_format($invoice->remaining(), 2) }} |
</x-mail::table>

Please use **{{ $invoice->number }}** as your payment reference.

<x-mail::button :url="route('invoices.show', $invoice)">
View invoice
</x-mail::button>

Thank you for your business.

{{ config('distribution.company.name') }}
{{ config('distribution.company.phone') }} · {{ config('distribution.company.email') }}
</x-mail::message>
