<x-app-layout title="Accounting settings">
    <div class="top"><div><h1>Accounting settings</h1></div></div>
    <x-accounting-tabs />

    <div class="grid g2" style="align-items:start">
        <form method="POST" action="{{ route('accounting.settings.lock') }}" class="box">
            @csrf @method('PUT')
            <h2>Lock the books</h2>
            <p class="note" style="margin-top:0">Nothing can be posted, edited or reversed on or before this date. Recording a VAT return as filed sets it for you.</p>
            <x-field name="books_locked_until" label="Locked up to" type="date" :value="optional($company->books_locked_until)->toDateString()" :disabled="! auth()->user()->can('vat.file')" hint="Leave empty to allow any date." />
            @can('vat.file')<button class="btn" type="submit" style="margin-top:12px">Save lock date</button>@endcan
        </form>
        <section class="panel">
            <h2>Financial year</h2>
            <p style="margin:0">Starts in <b>{{ \Illuminate\Support\Carbon::create(null, $company->fiscal_year_start_month, 1)->format('F') }}</b>. Change it in <a href="{{ route('admin.company.edit') }}">company settings</a>.</p>
            <p class="note">VAT registration: {{ $company->vat_registered ? 'registered, TRN '.($company->trn ?: 'not entered yet') : 'not registered' }}.</p>
        </section>
    </div>

    <section class="box scroll" style="margin-top:14px">
        <h2>VAT codes</h2>
        <table>
            <thead><tr><th>Code</th><th>Name</th><th>Rate</th><th>Goes to VAT return box</th><th>VAT accounts</th></tr></thead>
            <tbody>
            @foreach ($taxCodes as $t)
                @php
                    $box = match ([$t->direction, $t->kind]) {
                        ['sales', 'standard'] => '1 (by emirate)', ['sales', 'zero'] => '4', ['sales', 'exempt'] => '5',
                        ['purchase', 'standard'] => '9', ['purchase', 'reverse_charge'] => '3 and 10', default => 'Not reported',
                    };
                @endphp
                <tr>
                    <td><b>{{ $t->code }}</b></td><td>{{ $t->name }}</td><td>{{ $t->ratePercent() }}</td><td>{{ $box }}</td>
                    <td class="note">@if ($t->rate_bp){{ $t->kind === 'reverse_charge' ? $t->inputAccount?->code.' and '.$t->outputAccount?->code : ($t->direction === 'sales' ? $t->outputAccount?->code : $t->inputAccount?->code) }}@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>
</x-app-layout>
