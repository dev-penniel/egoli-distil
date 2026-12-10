<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $invoice->number }} - {{ $company }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif; font-size: 13px; color: #27272a; margin: 0; padding: 32px; background: #f4f4f5; }
        .sheet { max-width: 820px; margin: 0 auto; background: #fff; padding: 38px 42px; border-radius: 8px; box-shadow: 0 1px 2px rgba(0,0,0,.06); }
        .brand { font-size: 24px; font-weight: bold; color: #1e3a8a; letter-spacing: -0.5px; }
        .doc-title { font-size: 10px; letter-spacing: 2px; color: #71717a; font-weight: bold; }
        .doc-number { font-size: 18px; font-weight: bold; color: #18181b; margin-top: 2px; }
        .muted { color: #71717a; font-size: 11px; line-height: 1.6; }
        .label { font-size: 9px; text-transform: uppercase; letter-spacing: 1px; color: #a1a1aa; font-weight: bold; margin-bottom: 3px; }
        .party-name { font-size: 14px; font-weight: bold; color: #18181b; line-height: 1.5; }
        .balance { font-size: 20px; font-weight: bold; color: #b91c1c; }
        .status { display: inline-block; padding: 3px 9px; border: 1px solid #d4d4d8; border-radius: 10px; font-size: 9px; font-weight: bold; color: #3f3f46; }
        .header { margin-bottom: 28px; }
        .parties { margin-bottom: 22px; border-top: 2px solid #1e40af; padding-top: 16px; }
        .items { border-collapse: collapse; margin-bottom: 18px; }
        .items th { background: #f4f4f5; border-bottom: 1px solid #d4d4d8; padding: 8px; font-size: 9px; text-transform: uppercase; letter-spacing: 1px; color: #52525b; }
        .items td { border-bottom: 1px solid #e4e4e7; padding: 8px; font-size: 12px; }
        .totals { border-top: 1px solid #e4e4e7; padding-top: 12px; }
        .totals td { padding: 3px 4px; font-size: 12px; }
        .total-label { font-weight: bold; color: #18181b; border-top: 1px solid #d4d4d8; padding-top: 6px; }
        .total-value { font-weight: bold; color: #18181b; border-top: 1px solid #d4d4d8; padding-top: 6px; }
        .footer { margin-top: 30px; border-top: 1px solid #e4e4e7; padding-top: 10px; color: #a1a1aa; font-size: 10px; }
        .toolbar { max-width: 820px; margin: 0 auto 14px; display: flex; justify-content: flex-end; gap: 8px; }
        .toolbar button, .toolbar a { border: 1px solid #d4d4d8; background: #fff; color: #27272a; padding: 7px 12px; border-radius: 6px; font-size: 12px; cursor: pointer; text-decoration: none; }
        .toolbar button.primary { background: #1e40af; border-color: #1e40af; color: #fff; }
        @media print {
            body { background: #fff; padding: 0; }
            .sheet { box-shadow: none; border-radius: 0; padding: 0; max-width: none; }
            .toolbar { display: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('invoices.show', $invoice) }}">Back to invoice</a>
        <a href="{{ route('invoices.pdf', $invoice) }}">Download PDF</a>
        <button class="primary" onclick="window.print()">Print</button>
    </div>
    <div class="sheet">
        @include('pdf.partials.invoice')
    </div>
    <script>window.addEventListener('load', () => window.print());</script>
</body>
</html>
