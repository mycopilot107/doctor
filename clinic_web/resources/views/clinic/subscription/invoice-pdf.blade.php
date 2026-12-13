<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->invoice_no }} - Tax invoice</title>
    <style>
        @page { size: A4; margin: 14mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1f2933; margin: 0; line-height: 1.5; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; }
        h1 { font-size: 20px; margin: 0 0 2px; }
        .muted { color: #5f6b76; }
        .rule { border-top: 2px solid #1f2933; margin: 10px 0 14px; }
        .box { border: 1px solid #c8d0d8; padding: 8px 10px; }
        .items th { background: #eef1f4; text-align: left; border: 1px solid #c8d0d8; padding: 6px; }
        .items td { border: 1px solid #c8d0d8; padding: 6px; }
        .right { text-align: right; }
        .totals td { padding: 3px 6px; }
        .grand td { font-weight: bold; font-size: 13px; border-top: 2px solid #1f2933; padding-top: 6px; }
        .paid { display: inline-block; border: 2px solid #15803d; color: #15803d; font-weight: bold; padding: 2px 10px; letter-spacing: 1px; }
        .footer { margin-top: 30px; border-top: 1px solid #c8d0d8; padding-top: 6px; font-size: 9px; color: #5f6b76; text-align: center; }
    </style>
</head>
<body>
@php
    $seller = $invoice->seller ?? [];
    $buyer = $invoice->buyer ?? [];
    $money = fn ($value) => $invoice->currency.' '.number_format((float) $value, 2);
@endphp

<table>
    <tr>
        <td>
            <h1>Tax Invoice</h1>
            <div class="muted">{{ $invoice->invoice_no }}</div>
        </td>
        <td class="right">
            <div class="paid">PAID</div>
            <div class="muted" style="margin-top: 4px;">Issued {{ $invoice->issued_at->format('d M Y') }}</div>
        </td>
    </tr>
</table>

<div class="rule"></div>

<table>
    <tr>
        <td style="width: 50%; padding-right: 8px;">
            <div class="box">
                <strong>From</strong><br>
                {{ $seller['name'] ?? config('app.name') }}<br>
                @if (! empty($seller['address'])) {!! nl2br(e($seller['address'])) !!}<br> @endif
                @if (! empty($seller['gstin'])) GSTIN: {{ $seller['gstin'] }}<br> @endif
                @if (! empty($seller['email'])) {{ $seller['email'] }} @endif
            </div>
        </td>
        <td style="width: 50%; padding-left: 8px;">
            <div class="box">
                <strong>Billed to</strong><br>
                {{ $buyer['name'] ?? '' }}<br>
                @if (! empty($buyer['address'])) {!! nl2br(e($buyer['address'])) !!}<br> @endif
                @if (! empty($buyer['gstin'])) GSTIN: {{ $buyer['gstin'] }}<br> @endif
                @if (! empty($buyer['email'])) {{ $buyer['email'] }} @endif
            </div>
        </td>
    </tr>
</table>

<br>

<table class="items">
    <thead>
        <tr>
            <th>Description</th>
            <th>Period</th>
            <th class="right">Amount</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>{{ $invoice->description }}</td>
            <td>{{ $invoice->period_start?->format('d M Y') }} - {{ $invoice->period_end?->format('d M Y') }}</td>
            <td class="right">{{ $money($invoice->subtotal) }}</td>
        </tr>
    </tbody>
</table>

<br>

<table class="totals" style="width: 50%; margin-left: 50%;">
    @if ((float) $invoice->credit > 0)
        <tr><td>Credit for unused time</td><td class="right">- {{ $money($invoice->credit) }}</td></tr>
        <tr><td>Taxable amount</td><td class="right">{{ $money($invoice->subtotal - $invoice->credit) }}</td></tr>
    @endif
    @if ((float) $invoice->tax_percent > 0)
        <tr><td>GST ({{ rtrim(rtrim(number_format((float) $invoice->tax_percent, 2), '0'), '.') }}%)</td><td class="right">{{ $money($invoice->tax) }}</td></tr>
    @endif
    <tr class="grand"><td>Total paid</td><td class="right">{{ $money($invoice->total) }}</td></tr>
</table>

<div class="footer">This is a computer-generated invoice and does not require a signature.</div>
</body>
</html>
