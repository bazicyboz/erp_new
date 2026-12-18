@php
    $e = $line->employee;
    $fmt = fn ($d) => rtrim(rtrim(number_format($d, 1), '0'), '.');
    $rows = array_filter([
        ['Basic salary', $line->basic],
        ['Housing allowance', $line->housing],
        ['Transport allowance', $line->transport],
        ['Other allowance', $line->other_allowance],
        [$line->other_earnings_note ? 'Extra pay: '.$line->other_earnings_note : 'Extra pay', $line->other_earnings],
        ['End-of-service gratuity', $line->gratuity],
        ['Unused annual leave paid out ('.$fmt($line->leave_encashment_days).' days)', $line->leave_encashment],
    ], fn ($r) => $r[1] !== 0);
    $deductions = array_filter([
        ['Unpaid leave ('.$line->unpaid_days.' days)', $line->unpaid_deduction],
        ['Salary advance paid back', $line->advance_recovery],
        [$line->deductions_note ? 'Other: '.$line->deductions_note : 'Other deductions', $line->other_deductions],
    ], fn ($r) => $r[1] !== 0);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Payslip {{ $run->periodLabel() }} · {{ $e->displayName() }}</title>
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
        </div>
        <div style="text-align:right">
            <h1>Payslip</h1>
            <div><b>{{ $run->periodLabel() }}</b></div>
            @if ($run->status === 'draft')<div class="muted">Draft, not approved yet</div>@endif
        </div>
    </header>

    <div class="parties">
        <div>
            <div class="label">Employee</div>
            <div style="font-weight:700">{{ $e->displayName() }}</div>
            <div>{{ collect([$e->user->job_title, $e->user->department?->name])->filter()->implode(', ') }}</div>
            <div class="muted">Code {{ $e->user->employee_code }}</div>
        </div>
        <dl>
            <dt>Pay date</dt><dd>{{ ($run->paid_on ?? $run->pay_date)->format('j F Y') }}</dd>
            <dt>Days paid</dt><dd>{{ $line->days_paid }} of 30</dd>
            <dt>Joined</dt><dd>{{ $e->joining_date->format('j F Y') }}</dd>
            <dt>Paid to</dt><dd>{{ $line->payment_method === 'cash' ? 'Cash or cheque' : ($line->iban ? 'IBAN ending '.substr($line->iban, -4) : 'Bank') }}</dd>
            <dt>Currency</dt><dd>AED</dd>
        </dl>
    </div>

    <table>
        <thead><tr><th>Earnings</th><th class="n">AED</th></tr></thead>
        <tbody>
        @foreach ($rows as [$label, $amount])<tr><td>{{ $label }}</td><td class="n">{{ \App\Support\Money::format($amount) }}</td></tr>@endforeach
        <tr><td><b>Gross pay</b></td><td class="n"><b>{{ \App\Support\Money::format($line->gross) }}</b></td></tr>
        </tbody>
    </table>
    @if ($deductions)
        <table style="margin-top:16px">
            <thead><tr><th>Deductions</th><th class="n">AED</th></tr></thead>
            <tbody>
            @foreach ($deductions as [$label, $amount])<tr><td>{{ $label }}</td><td class="n">{{ \App\Support\Money::format($amount) }}</td></tr>@endforeach
            <tr><td><b>Total deductions</b></td><td class="n"><b>{{ \App\Support\Money::format($line->deductions) }}</b></td></tr>
            </tbody>
        </table>
    @endif
    <table class="totals"><tr class="grand"><td>Net pay</td><td class="n">AED {{ \App\Support\Money::format($line->net) }}</td></tr></table>

    <div class="foot">
        <div class="muted">This payslip was made by the company's payroll system. Questions about it go to HR.</div>
        <div class="muted" style="text-align:right">{{ $run->number }}</div>
    </div>
</div>
</body>
</html>
