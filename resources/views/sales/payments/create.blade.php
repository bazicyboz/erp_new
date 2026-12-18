<x-app-layout title="Record a payment">
    <div class="top">
        <div><h1>Record a payment</h1><div class="note">Pick who paid, then set the money against their invoices. Left empty, it pays the oldest first.</div></div>
    </div>
    <x-sales-tabs />

    @if ($errors->any())
        <div class="flash bad" role="alert">@foreach (collect($errors->all())->unique()->take(5) as $msg)<div>{{ $msg }}</div>@endforeach</div>
    @endif

    <form method="GET" class="panel row" style="margin-bottom:14px">
        <label class="field" style="flex:2 1 260px"><span>Customer</span>
            <select name="customer" onchange="this.form.submit()">
                <option value="">Pick a customer</option>
                @foreach ($customers as $c)<option value="{{ $c->id }}" @selected($customer?->id === $c->id)>{{ $c->name }}</option>@endforeach
            </select>
        </label>
        <noscript><button class="btn ghost" type="submit">Show invoices</button></noscript>
    </form>

    @if ($customer)
        @if ($open->isEmpty())
            <div class="warn">{{ $customer->name }} has no unpaid invoices. To record an advance before invoicing, use a journal entry to Customer advances in Accounting.</div>
        @else
            <form method="POST" action="{{ route('sales.payments.store') }}" id="pay">
                @csrf
                <input type="hidden" name="customer_id" value="{{ $customer->id }}">
                <div class="box grid g3" style="margin-bottom:14px">
                    <x-field name="payment_date" label="Date received" type="date" :value="$today" required />
                    <label class="field"><span>Paid into</span>
                        <select name="account_id" required>
                            @foreach ($banks as $b)<option value="{{ $b->id }}" @selected((string) old('account_id') === (string) $b->id)>{{ $b->label() }}</option>@endforeach
                        </select>
                        @error('account_id')<span class="error">{{ $message }}</span>@enderror
                    </label>
                    <x-field name="amount" label="Amount received (AED)" inputmode="decimal" :value="$invoice ? \App\Support\Money::input($invoice->balance()) : null" required />
                    <label class="field"><span>How</span>
                        <select name="method">
                            @foreach (\App\Models\CustomerPayment::METHODS as $k => $l)<option value="{{ $k }}" @selected(old('method') === $k)>{{ $l }}</option>@endforeach
                        </select>
                    </label>
                    <x-field name="reference" label="Bank or cheque reference (optional)" />
                    <x-field name="notes" label="Notes (optional)" />
                </div>

                <section class="box scroll" style="margin-bottom:14px">
                    <table class="lines">
                        <thead><tr><th>Invoice</th><th>Date</th><th>Due</th><th class="n">Still owed</th><th class="n" style="width:160px">Pay now</th></tr></thead>
                        <tbody>
                        @foreach ($open as $d)
                            <tr>
                                <td><a href="{{ route('sales.invoices.show', $d) }}">{{ $d->number }}</a></td>
                                <td class="note">{{ $d->issue_date->format('j M Y') }}</td>
                                <td class="note">{{ $d->due_date->format('j M Y') }}@if ($d->isOverdue()) <span class="tag red">Late</span>@endif</td>
                                <td class="n"><x-aed :fils="$d->balance()" /></td>
                                <td><input type="text" inputmode="decimal" class="amt" name="alloc[{{ $d->id }}]" value="{{ old('alloc.'.$d->id, $invoice?->id === $d->id ? \App\Support\Money::input($d->balance()) : '') }}" aria-label="Amount for {{ $d->number }}" data-alloc data-max="{{ $d->balance() }}"></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <div class="row" style="justify-content:space-between;margin-top:8px">
                        <button type="button" class="btn small ghost" id="fill">Pay oldest first</button>
                        <div class="totals" aria-live="polite"><span>Set against invoices <b id="tset">0.00</b></span><span id="left"></span></div>
                    </div>
                </section>
                <div class="row">
                    <button class="btn" type="submit">Record payment</button>
                    <a class="btn ghost" href="{{ route('sales.payments.index') }}">Cancel</a>
                </div>
            </form>
            <script>
            (() => {
                const form = document.getElementById('pay');
                const fils = v => { v = (v || '').replace(/[ ,]/g, ''); const m = v.match(/^(\d+)(?:\.(\d{0,2}))?$/); return m ? +m[1] * 100 + +((m[2] || '') + '00').slice(0, 2) : 0; };
                const fmt = f => (f / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                const inputs = [...form.querySelectorAll('[data-alloc]')];
                function recalc() {
                    const amount = fils(form.amount.value), set = inputs.reduce((s, i) => s + fils(i.value), 0);
                    document.getElementById('tset').textContent = fmt(set);
                    const left = document.getElementById('left');
                    left.textContent = set && amount !== set ? 'Off by ' + fmt(Math.abs(amount - set)) : '';
                    left.className = 'dn';
                }
                document.getElementById('fill').addEventListener('click', () => {
                    let left = fils(form.amount.value);
                    inputs.forEach(i => { const take = Math.min(left, +i.dataset.max); i.value = take ? (take / 100).toFixed(2) : ''; left -= take; });
                    recalc();
                });
                form.addEventListener('input', recalc);
                recalc();
            })();
            </script>
        @endif
    @endif
</x-app-layout>
