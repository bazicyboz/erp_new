<x-app-layout title="Pay a supplier">
    <div class="top">
        <div><h1>Pay a supplier</h1><div class="note">Record money you paid, then set it against their bills. Left empty, it pays the bills due first.</div></div>
    </div>
    <x-purchases-tabs />

    @if ($errors->any())
        <div class="flash bad" role="alert">@foreach (collect($errors->all())->unique()->take(5) as $msg)<div>{{ $msg }}</div>@endforeach</div>
    @endif

    <form method="GET" class="panel row" style="margin-bottom:14px">
        <label class="field" style="flex:2 1 260px"><span>Supplier</span>
            <select name="supplier" onchange="this.form.submit()">
                <option value="">Pick a supplier</option>
                @foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected($supplier?->id === $s->id)>{{ $s->name }}</option>@endforeach
            </select>
        </label>
        <noscript><button class="btn ghost" type="submit">Show bills</button></noscript>
    </form>

    @if ($supplier)
        @if ($open->isEmpty())
            <div class="warn">Nothing is owed to {{ $supplier->name }}. Post their bill first, then pay it here. For an advance, use a journal entry in Accounting.</div>
        @else
            @if ($supplier->bank_details)<p class="note">Their bank details on file: {{ $supplier->bank_details }}</p>@endif
            <form method="POST" action="{{ route('purchases.payments.store') }}" id="pay">
                @csrf
                <input type="hidden" name="supplier_id" value="{{ $supplier->id }}">
                <div class="box grid g3" style="margin-bottom:14px">
                    <x-field name="payment_date" label="Date paid" type="date" :value="$today" required />
                    <label class="field"><span>Paid from</span>
                        <select name="account_id" required>
                            @foreach ($banks as $b)<option value="{{ $b->id }}" @selected((string) old('account_id', $banks->firstWhere('subtype', 'bank')?->id) === (string) $b->id)>{{ $b->label() }}</option>@endforeach
                        </select>
                        @error('account_id')<span class="error">{{ $message }}</span>@enderror
                    </label>
                    <x-field name="amount" label="Amount paid (AED)" inputmode="decimal" :value="$bill ? \App\Support\Money::input($bill->balance()) : null" required />
                    <label class="field"><span>How</span>
                        <select name="method">
                            @foreach (\App\Models\CustomerPayment::METHODS as $k => $l)<option value="{{ $k }}" @selected(old('method', 'bank_transfer') === $k)>{{ $l }}</option>@endforeach
                        </select>
                    </label>
                    <x-field name="reference" label="Bank or cheque reference (optional)" />
                    <x-field name="notes" label="Notes (optional)" />
                </div>

                <section class="box scroll" style="margin-bottom:14px">
                    <table class="lines">
                        <thead><tr><th>Bill</th><th>Their invoice</th><th>Due</th><th class="n">Still to pay</th><th class="n" style="width:160px">Pay now</th></tr></thead>
                        <tbody>
                        @foreach ($open as $d)
                            <tr>
                                <td><a href="{{ route('purchases.bills.show', $d) }}">{{ $d->number }}</a></td>
                                <td class="note">{{ $d->supplier_reference }}</td>
                                <td class="note">{{ $d->due_date?->format('j M Y') }}@if ($d->isOverdue()) <span class="tag red">Overdue</span>@endif</td>
                                <td class="n"><x-aed :fils="$d->balance()" /></td>
                                <td><input type="text" inputmode="decimal" class="amt" name="alloc[{{ $d->id }}]" value="{{ old('alloc.'.$d->id, $bill?->id === $d->id ? \App\Support\Money::input($d->balance()) : '') }}" aria-label="Amount for {{ $d->number }}" data-alloc data-max="{{ $d->balance() }}"></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <div class="row" style="justify-content:space-between;margin-top:8px">
                        <button type="button" class="btn small ghost" id="fill">Pay the bills due first</button>
                        <div class="totals" aria-live="polite"><span>Set against bills <b id="tset">0.00</b></span><span id="left"></span></div>
                    </div>
                </section>
                <div class="row">
                    <button class="btn" type="submit">Record payment</button>
                    <a class="btn ghost" href="{{ route('purchases.payments.index') }}">Cancel</a>
                </div>
                <p class="note">This records a payment you made from the bank. It doesn't send any money.</p>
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
