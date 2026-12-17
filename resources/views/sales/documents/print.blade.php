@php
    $title = $doc->printTitle($company->vat_registered);
    $c = $doc->customer;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} {{ $doc->number }} · {{ $company->name }}</title>
<style>
    @page { size: A4; margin: 14mm; }
    * { box-sizing: border-box; }
    body { font: 13px/1.45 Inter, "Helvetica Neue", Arial, sans-serif; color: #0b0c0d; margin: 0; background: #eef1f3; }
    .page { background: #fff; max-width: 210mm; margin: 20px auto; padding: 18mm 16mm; }
    .bar { display: flex; justify-content: space-between; gap: 12px; max-width: 210mm; margin: 16px auto 0; font: 14px Inter, Arial, sans-serif; }
    .bar button, .bar a { font: 600 14px Inter, Arial, sans-serif; padding: 9px 16px; border-radius: 6px; border: 1px solid #0b0c0d; background: #0b0c0d; color: #fff; cursor: pointer; text-decoration: none; }
    .bar a { background: transparent; color: #0b0c0d; }
    header { display: flex; justify-content: space-between; gap: 24px; border-bottom: 3px solid #0b0c0d; padding-bottom: 14px; }
    h1 { font-size: 26px; margin: 0 0 4px; letter-spacing: -.01em; }
    .red { width: 12px; height: 12px; background: #e8251a; display: inline-block; margin-right: 8px; }
    .co { font-weight: 700; font-size: 16px; display: flex; align-items: center; }
    .muted { color: #4d565e; }
    .parties { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin: 18px 0; }
    .label { font-size: 11px; text-transform: uppercase; letter-spacing: .06em; color: #4d565e; font-weight: 600; margin-bottom: 4px; }
    dl { display: grid; grid-template-columns: auto 1fr; gap: 2px 12px; margin: 0; }
    dt { color: #4d565e; } dd { margin: 0; font-weight: 600; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th, td { padding: 8px 6px; border-bottom: 1px solid #c3cad0; text-align: left; vertical-align: top; }
    th { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: #4d565e; }
    .n { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .totals { margin-left: auto; width: 320px; margin-top: 10px; }
    .totals td { border: 0; padding: 4px 6px; }
    .totals tr.grand td { border-top: 2px solid #0b0c0d; font-weight: 700; font-size: 15px; padding-top: 8px; }
    .foot { margin-top: 26px; display: grid; grid-template-columns: 1fr 1fr; gap: 24px; font-size: 12px; }
    .pre { white-space: pre-line; }
    @media print { body { background: #fff; } .page { margin: 0; padding: 0; max-width: none; } .bar { display: none; } }
</style>
</head>
<body>
<div class="bar">
    <a href="{{ url()->previous() }}">Back</a>
    <button type="button" onclick="window.print()">Print or save as PDF</button>
</div>
<div class="page">
    <header>
        <div>
            <div class="co"><span class="red"></span>{{ $company->legal_name ?: $company->name }}</div>
            <div class="muted">{{ collect([$company->address, $company->po_box ? 'PO Box '.$company->po_box : null, $company->emirate, 'United Arab Emirates'])->filter()->implode(', ') }}</div>
            @if ($company->phone || $company->email)<div class="muted">{{ collect([$company->phone, $company->email])->filter()->implode(' · ') }}</div>@endif
            @if ($company->vat_registered && $company->trn)<div><b>TRN {{ $company->trn }}</b></div>@endif
        </div>
        <div style="text-align:right">
            <h1>{{ $title }}</h1>
            <div><b>{{ $doc->number ?? 'DRAFT' }}</b></div>
        </div>
    </header>

    <div class="parties">
        <div>
            <div class="label">{{ $doc->type === 'quotation' ? 'Prepared for' : 'Bill to' }}</div>
            <div style="font-weight:700">{{ $c->printName() }}</div>
            @if ($c->address)<div>{{ $c->address }}</div>@endif
            <div>{{ $c->isInUae() ? ($c->emirate ? $c->emirate.', ' : '').'United Arab Emirates' : $c->country }}</div>
            @if ($c->trn)<div><b>TRN {{ $c->trn }}</b></div>@endif
            @if ($c->contact_name)<div class="muted">Attn: {{ $c->contact_name }}</div>@endif
        </div>
        <dl>
            <dt>Date</dt><dd>{{ $doc->issue_date->format('j F Y') }}</dd>
            @if ($doc->supply_date && ! $doc->supply_date->eq($doc->issue_date))<dt>Date of supply</dt><dd>{{ $doc->supply_date->format('j F Y') }}</dd>@endif
            @if ($doc->due_date)<dt>Due date</dt><dd>{{ $doc->due_date->format('j F Y') }}</dd>@endif
            @if ($doc->valid_until)<dt>Valid until</dt><dd>{{ $doc->valid_until->format('j F Y') }}</dd>@endif
            @if ($doc->type === 'credit_note' && $doc->related)<dt>Original invoice</dt><dd>{{ $doc->related->number }}, {{ $doc->related->issue_date->format('j M Y') }}</dd>
            @elseif ($doc->reference)<dt>Your reference</dt><dd>{{ $doc->reference }}</dd>@endif
            @if ($doc->emirate && $doc->vat_total)<dt>Place of supply</dt><dd>{{ $doc->emirate }}</dd>@endif
            <dt>Currency</dt><dd>AED</dd>
        </dl>
    </div>

    <table>
        <thead><tr><th>#</th><th>Description</th><th class="n">Qty</th><th class="n">Unit price</th><th class="n">Amount</th>@if ($company->vat_registered)<th class="n">VAT rate</th><th class="n">VAT</th>@endif<th class="n">Total</th></tr></thead>
        <tbody>
        @foreach ($doc->lines as $l)
            <tr>
                <td class="muted">{{ $l->line_no }}</td>
                <td>{{ $l->description }}</td>
                <td class="n">{{ $l->quantityText() }}</td>
                <td class="n">{{ \App\Support\Money::format($l->unit_price) }}</td>
                <td class="n">{{ \App\Support\Money::format($l->net) }}</td>
                @if ($company->vat_registered)
                    <td class="n">{{ $l->taxCode?->ratePercent() ?? '0%' }}{{ $l->taxCode && $l->taxCode->kind === 'zero' ? ' (ZR)' : '' }}</td>
                    <td class="n">{{ \App\Support\Money::format($l->vat) }}</td>
                @endif
                <td class="n">{{ \App\Support\Money::format($l->net + $l->vat) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Total before VAT</td><td class="n">{{ \App\Support\Money::format($doc->subtotal) }}</td></tr>
        @if ($company->vat_registered)
            @foreach ($doc->vatSummary() as $v)
                @if ($v['vat'])<tr><td>VAT {{ $v['rate'] }}</td><td class="n">{{ \App\Support\Money::format($v['vat']) }}</td></tr>@endif
            @endforeach
            <tr><td>Total VAT</td><td class="n">{{ \App\Support\Money::format($doc->vat_total) }}</td></tr>
        @endif
        <tr class="grand"><td>{{ $doc->type === 'credit_note' ? 'Total credited' : 'Total' }} AED</td><td class="n">{{ \App\Support\Money::format($doc->total) }}</td></tr>
    </table>

    @if ($doc->notes)<p style="margin-top:18px"><span class="label">{{ $doc->type === 'credit_note' ? 'Reason' : 'Notes' }}</span><br><span class="pre">{{ $doc->notes }}</span></p>@endif
    @if ($company->vat_registered && collect($doc->lines)->contains(fn ($l) => $l->taxCode?->kind === 'zero'))
        <p class="muted" style="font-size:12px">ZR: zero-rated supply under UAE VAT law.</p>
    @endif

    <div class="foot">
        <div>@if ($doc->type !== 'credit_note' && $company->invoice_bank_details)<div class="label">How to pay</div><div class="pre">{{ $company->invoice_bank_details }}</div>@endif</div>
        <div>@if ($company->invoice_terms)<div class="label">Terms</div><div class="pre muted">{{ $company->invoice_terms }}</div>@endif</div>
    </div>
</div>
</body>
</html>
