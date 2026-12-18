@php($money = fn ($v) => \App\Support\Money::input((int) $v))
<x-app-layout :title="'Adjust '.$line->employee->displayName()">
    <div class="top"><div><h1>{{ $line->employee->displayName() }}, {{ $run->periodLabel() }}</h1><div class="note">Amounts that aren't in the staff record, for this month only. Each one shows on the payslip with your note.</div></div></div>
    <x-hr-tabs />

    <div class="grid g2" style="align-items:start;max-width:980px">
        <form method="POST" action="{{ route('hr.payroll.lines.update', [$run, $line]) }}" class="box grid" style="gap:12px">
            @csrf @method('PUT')
            <h2 style="margin:0">Extra pay</h2>
            <div class="grid g2" style="gap:12px">
                <x-field name="other_earnings" label="Amount (AED)" :value="$money($line->other_earnings)" inputmode="decimal" />
                <x-field name="other_earnings_note" label="What for" :value="$line->other_earnings_note" placeholder="Overtime, bonus" />
            </div>
            <h2 style="margin:6px 0 0">Deductions</h2>
            <div class="grid g2" style="gap:12px">
                <x-field name="advance_recovery" label="Salary advance paid back (AED)" :value="$money($line->advance_recovery)" inputmode="decimal" hint="Comes off what's owed in Employee advances." />
                <x-field name="other_deductions" label="Other deduction (AED)" :value="$money($line->other_deductions)" inputmode="decimal" />
            </div>
            <x-field name="deductions_note" label="What the deductions are for" :value="$line->deductions_note" hint="Deductions have limits under UAE law. Check with HR before taking off more than a small amount." />
            <div class="row"><button class="btn" type="submit">Save line</button><a class="btn ghost" href="{{ route('hr.payroll.show', $run) }}">Cancel</a></div>
        </form>
        <section class="panel">
            <h2>From the staff record</h2>
            <ul class="list">
                <li><span>Days paid</span><span>{{ $line->days_paid }} of 30</span></li>
                <li><span>Basic</span><span><x-aed :fils="$line->basic" /></span></li>
                <li><span>Allowances</span><span><x-aed :fils="$line->allowances()" /></span></li>
                @if ($line->unpaid_days)<li><span>Unpaid leave, {{ $line->unpaid_days }} days</span><span>-<x-aed :fils="$line->unpaid_deduction" /></span></li>@endif
                @if ($line->gratuity)<li><span>Gratuity</span><span><x-aed :fils="$line->gratuity" /></span></li>@endif
                @if ($line->leave_encashment)<li><span>Unused leave paid out</span><span><x-aed :fils="$line->leave_encashment" /></span></li>@endif
                <li><span><b>Net now</b></span><span><b><x-aed :fils="$line->net" /></b></span></li>
            </ul>
        </section>
    </div>
</x-app-layout>
