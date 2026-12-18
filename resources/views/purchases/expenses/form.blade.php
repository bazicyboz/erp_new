@php
    $title = $claim->exists ? 'Edit '.$claim->displayNumber() : 'New expense claim';
@endphp
<x-app-layout :title="$title">
    <div class="top">
        <div><h1>{{ $title }}</h1>
        <div class="note">One line per receipt, with the total you paid including VAT. A receipt is needed for any line with VAT.</div></div>
    </div>
    <x-purchases-tabs />

    @if ($errors->any())
        <div class="flash bad" role="alert">@foreach (collect($errors->all())->unique()->take(5) as $msg)<div>{{ $msg }}</div>@endforeach</div>
    @endif
    @if ($claim->status === 'rejected' && $claim->review_note)
        <div class="warn">Sent back: {{ $claim->review_note }}</div>
    @endif

    <form method="POST" action="{{ $claim->exists ? route('purchases.expenses.update', $claim) : route('purchases.expenses.store') }}" enctype="multipart/form-data" id="claim">
        @csrf
        @if ($claim->exists) @method('PUT') @endif
        <div class="box grid g2" style="margin-bottom:14px">
            <x-field name="title" label="What it's for" :value="$claim->title" placeholder="Client visit to Abu Dhabi" required />
            @if ($projects->isNotEmpty())
                <label class="field"><span>Project (optional)</span>
                    <select name="project_id">
                        <option value="">No project</option>
                        @foreach ($projects as $p)<option value="{{ $p->id }}" @selected((string) old('project_id', $claim->project_id) === (string) $p->id)>{{ $p->code }} · {{ $p->name }}</option>@endforeach
                    </select>
                    <span class="hint">Counts the cost against that project</span>
                </label>
            @endif
        </div>

        <section class="box scroll">
            <table class="lines">
                <thead><tr><th style="min-width:140px">Date</th><th style="min-width:110px">Where</th><th style="min-width:160px">What</th><th style="min-width:150px">Type</th><th style="min-width:120px">VAT</th><th class="n" style="min-width:110px">Total paid</th><th style="min-width:180px;width:200px">Receipt</th><th></th></tr></thead>
                <tbody id="rows">
                @foreach ($lines as $i => $l)
                    <tr data-row>
                        <td><input type="date" name="lines[{{ $i }}][expense_date]" value="{{ $l['expense_date'] ?? '' }}" max="{{ $today }}" aria-label="Date, line {{ $i + 1 }}"></td>
                        <td><input type="text" name="lines[{{ $i }}][merchant]" value="{{ $l['merchant'] ?? '' }}" aria-label="Where, line {{ $i + 1 }}"></td>
                        <td><input type="text" name="lines[{{ $i }}][description]" value="{{ $l['description'] ?? '' }}" aria-label="What, line {{ $i + 1 }}"></td>
                        <td><select name="lines[{{ $i }}][account_id]" aria-label="Type, line {{ $i + 1 }}">
                            @foreach ($accounts as $a)<option value="{{ $a->id }}" @selected((string) ($l['account_id'] ?? '') === (string) $a->id)>{{ $a->name }}</option>@endforeach
                        </select></td>
                        <td><select name="lines[{{ $i }}][tax_code_id]" aria-label="VAT, line {{ $i + 1 }}">
                            <option value="">No VAT</option>
                            @foreach ($taxCodes as $t)<option value="{{ $t->id }}" @selected((string) ($l['tax_code_id'] ?? '') === (string) $t->id)>{{ $t->code }} · {{ $t->ratePercent() }}</option>@endforeach
                        </select></td>
                        <td><input type="text" inputmode="decimal" class="amt" name="lines[{{ $i }}][amount]" value="{{ $l['amount'] ?? '' }}" aria-label="Total paid, line {{ $i + 1 }}" data-amt></td>
                        <td>
                            <input type="hidden" name="lines[{{ $i }}][receipt_path]" value="{{ $l['receipt_path'] ?? '' }}">
                            <input type="hidden" name="lines[{{ $i }}][receipt_name]" value="{{ $l['receipt_name'] ?? '' }}">
                            @if (! empty($l['receipt_name']))<div class="note" data-kept>Kept: {{ $l['receipt_name'] }}</div>@endif
                            <input type="file" style="max-width:200px" name="lines[{{ $i }}][receipt]" accept="image/*,application/pdf" aria-label="Receipt, line {{ $i + 1 }}">
                        </td>
                        <td><button type="button" class="btn small ghost" data-remove aria-label="Remove line {{ $i + 1 }}">✕</button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="row" style="justify-content:space-between;margin-top:8px">
                <button type="button" class="btn small ghost" id="add">Add line</button>
                <div class="totals" aria-live="polite"><span>Total AED <b id="ttot">0.00</b></span></div>
            </div>
            <p class="note" style="margin:4px 0 0">Photos or PDFs, up to 5 MB each. Pick the VAT as shown on the receipt: 5% from a UAE shop with a TRN, No VAT otherwise.</p>
        </section>

        <div class="row" style="margin-top:16px">
            <button class="btn ghost" type="submit" name="action" value="draft">Save</button>
            <button class="btn" type="submit" name="action" value="submit">Save and send for approval</button>
            <a class="btn ghost" href="{{ $claim->exists ? route('purchases.expenses.show', $claim) : route('purchases.expenses.mine') }}">Cancel</a>
        </div>
    </form>

    <script>
    (() => {
        const rows = document.getElementById('rows');
        const fils = v => { v = (v || '').replace(/[ ,]/g, ''); const m = v.match(/^(-)?(\d+)(?:\.(\d{0,2}))?$/); if (!m) return 0; const f = +m[2] * 100 + +((m[3] || '') + '00').slice(0, 2); return m[1] ? -f : f; };
        const fmt = f => (f < 0 ? '-' : '') + (Math.abs(f) / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const recalc = () => document.getElementById('ttot').textContent = fmt([...rows.querySelectorAll('[data-amt]')].reduce((s, i) => s + fils(i.value), 0));
        function renumber() {
            rows.querySelectorAll('[data-row]').forEach((tr, i) => tr.querySelectorAll('[name]').forEach(el => {
                el.name = el.name.replace(/lines\[\d+\]/, `lines[${i}]`);
                if (el.hasAttribute('aria-label')) el.setAttribute('aria-label', el.getAttribute('aria-label').replace(/line \d+/, `line ${i + 1}`));
            }));
        }
        rows.addEventListener('input', recalc);
        rows.addEventListener('click', e => {
            if (!e.target.matches('[data-remove]')) return;
            if (rows.querySelectorAll('[data-row]').length > 1) { e.target.closest('tr').remove(); renumber(); recalc(); }
        });
        document.getElementById('add').addEventListener('click', () => {
            const src = rows.querySelector('[data-row]:last-child');
            const tr = src.cloneNode(true);
            tr.querySelectorAll('input').forEach(i => { if (i.type !== 'date') i.value = ''; });
            tr.querySelector('[data-kept]')?.remove();
            tr.querySelectorAll('select').forEach((s, k) => s.value = src.querySelectorAll('select')[k].value);
            rows.appendChild(tr); renumber(); recalc();
        });
        recalc();
    })();
    </script>
</x-app-layout>
