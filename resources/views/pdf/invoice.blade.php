<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->number }} - {{ $company }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; font-size: 11px; color: #27272a; margin: 0; padding: 34px 38px; }
        .brand { font-size: 22px; font-weight: bold; color: #1e3a8a; letter-spacing: -0.5px; }
        .doc-title { font-size: 10px; letter-spacing: 2px; color: #71717a; font-weight: bold; }
        .doc-number { font-size: 16px; font-weight: bold; color: #18181b; margin-top: 2px; }
        .muted { color: #71717a; font-size: 10px; line-height: 1.6; }
        .label { font-size: 9px; text-transform: uppercase; letter-spacing: 1px; color: #a1a1aa; font-weight: bold; margin-bottom: 3px; }
        .party-name { font-size: 12px; font-weight: bold; color: #18181b; line-height: 1.5; }
        .balance { font-size: 18px; font-weight: bold; color: #b91c1c; }
        .status { display: inline-block; padding: 3px 8px; border: 1px solid #d4d4d8; border-radius: 10px; font-size: 9px; font-weight: bold; color: #3f3f46; }
        .header { margin-bottom: 26px; }
        .parties { margin-bottom: 20px; border-top: 2px solid #1e40af; padding-top: 14px; }
        .items { border-collapse: collapse; margin-bottom: 18px; }
        .items th { background: #f4f4f5; border-bottom: 1px solid #d4d4d8; padding: 7px 8px; font-size: 9px; text-transform: uppercase; letter-spacing: 1px; color: #52525b; }
        .items td { border-bottom: 1px solid #e4e4e7; padding: 7px 8px; font-size: 10px; }
        .totals { border-top: 1px solid #e4e4e7; padding-top: 12px; }
        .totals td { padding: 3px 4px; font-size: 10px; }
        .total-label { font-weight: bold; color: #18181b; border-top: 1px solid #d4d4d8; padding-top: 6px; }
        .total-value { font-weight: bold; color: #18181b; border-top: 1px solid #d4d4d8; padding-top: 6px; }
        .footer { margin-top: 30px; border-top: 1px solid #e4e4e7; padding-top: 10px; color: #a1a1aa; font-size: 9px; }
    </style>
</head>
<body>
    @include('pdf.partials.invoice')
</body>
</html>
