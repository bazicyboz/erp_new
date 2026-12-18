<x-app-layout title="Claims to pay">
    <div class="top">
        <div><h1>Claims to pay</h1><div class="note">Approved claims we owe staff. Pay them from the bank, then tick them here and record the payment in one go.</div></div>
    </div>
    <x-purchases-tabs />

    @if ($errors->any())
        <div class="flash bad" role="alert">@foreach (collect($errors->all())->unique()->take(5) as $msg)<div>{{ $msg }}</div>@endforeach</div>
    @endif

    <form method="POST" action="{{ route('purchases.expenses.pay') }}" id="batch">
        @csrf
        <section class="box scroll" style="margin-bottom:14px">
            <table>
                <thead><tr><th style="width:36px"><input type="checkbox" id="all" aria-label="Tick all"></th><th>Claim</th><th>Who</th><th>What for</th><th>Approved</th><th class="n">Amount (AED)</th></tr></thead>
                <tbody>
                @forelse ($claims as $c)
                    <tr>
                        <td><input type="checkbox" name="claims[]" value="{{ $c->id }}" data-amt="{{ $c->total }}" aria-label="Pay {{ $c->number }}" @checked(in_array($c->id, old('claims', [])))></td>
                        <td class="nw"><a href="{{ route('purchases.expenses.show', $c) }}">{{ $c->number }}</a></td>
                        <td>{{ $c->user->name }}</td>
                        <td>{{ $c->title }}</td>
                        <td class="note nw">{{ $c->reviewer?->name }}, {{ $c->reviewed_at?->format('j M') }}</td>
                        <td class="n"><x-aed :fils="$c->total" /></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="note">Nothing to pay. Approved claims show here.</td></tr>
                @endforelse
                </tbody>
            </table>
            @if ($claims->isNotEmpty())
                <div class="totals" style="margin-top:8px;justify-content:flex-end" aria-live="polite"><span>Ticked <b id="tsel">0.00</b></span><span>All approved <b><x-aed :fils="(int) $claims->sum('total')" /></b></span></div>
            @endif
        </section>

        @if ($claims->isNotEmpty())
            <div class="box grid g3" style="margin-bottom:14px">
                <x-field name="payment_date" label="Date paid" type="date" :value="$today" required />
                <label class="field"><span>Paid from</span>
                    <select name="account_id" required>
                        @foreach ($banks as $b)<option value="{{ $b->id }}" @selected((string) old('account_id', $banks->firstWhere('subtype', 'bank')?->id) === (string) $b->id)>{{ $b->label() }}</option>@endforeach
                    </select>
                </label>
                <x-field name="reference" label="Bank reference (optional)" />
            </div>
            <button class="btn" type="submit">Record payment of ticked claims</button>
            <p class="note">This records payments you made from the bank. It doesn't send any money.</p>
        @endif
    </form>

    @if ($paid->isNotEmpty())
        <section class="box scroll" style="margin-top:18px">
            <h2>Recently paid</h2>
            <table>
                <thead><tr><th>Claim</th><th>Who</th><th>Paid</th><th class="n">Amount</th></tr></thead>
                <tbody>
                @foreach ($paid as $c)
                    <tr><td><a href="{{ route('purchases.expenses.show', $c) }}">{{ $c->number }}</a></td><td>{{ $c->user->name }}</td><td class="note">{{ $c->paid_on->format('j M Y') }} · {{ $c->paymentAccount?->name }}</td><td class="n"><x-aed :fils="$c->total" /></td></tr>
                @endforeach
                </tbody>
            </table>
        </section>
    @endif

    <script>
    (() => {
        const boxes = [...document.querySelectorAll('[name="claims[]"]')], out = document.getElementById('tsel');
        if (!out) return;
        const fmt = f => (f / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const recalc = () => out.textContent = fmt(boxes.filter(b => b.checked).reduce((s, b) => s + +b.dataset.amt, 0));
        document.getElementById('all').addEventListener('change', e => { boxes.forEach(b => b.checked = e.target.checked); recalc(); });
        boxes.forEach(b => b.addEventListener('change', recalc));
        recalc();
    })();
    </script>
</x-app-layout>
