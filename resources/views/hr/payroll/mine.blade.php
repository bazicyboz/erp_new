<x-app-layout title="My payslips">
    <div class="top"><div><h1>My payslips</h1><div class="note">Each month's payslip appears here once payroll is approved.</div></div></div>
    <x-hr-tabs />
    <section class="box scroll">
        <table>
            <thead><tr><th>Month</th><th class="n">Gross</th><th class="n">Deductions</th><th class="n">Net (AED)</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse ($lines as $l)
                <tr>
                    <td><b>{{ $l->run->periodLabel() }}</b></td>
                    <td class="n"><x-aed :fils="$l->gross" /></td>
                    <td class="n"><x-aed :fils="$l->deductions" :blank-zero="true" /></td>
                    <td class="n"><b><x-aed :fils="$l->net" /></b></td>
                    <td>@if ($l->run->paid_on)<span class="tag dark">Paid {{ $l->run->paid_on->format('j M') }}</span>@else<span class="tag ok">Approved</span>@endif</td>
                    <td><a class="btn small ghost" href="{{ route('hr.payslips.show', [$l->run, $l]) }}">Open</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="note">{{ $employee ? 'No payslips yet.' : 'You have no staff record, so there are no payslips here.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
</x-app-layout>
