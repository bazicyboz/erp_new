<x-app-layout :title="$entry->exists ? 'Edit '.$entry->displayNumber() : 'New journal entry'">
    <div class="top">
        <div><h1>{{ $entry->exists ? 'Edit '.$entry->displayNumber() : 'New journal entry' }}</h1>
        <div class="note">Type amounts without VAT. Pick a VAT code and the VAT lines are added for you.</div></div>
    </div>
    <x-accounting-tabs />

    @if ($errors->any())
        <div class="flash bad" role="alert">
            @foreach (collect($errors->all())->unique()->take(5) as $msg)<div>{{ $msg }}</div>@endforeach
        </div>
    @endif

    <form method="POST" action="{{ $entry->exists ? route('accounting.journals.update', $entry) : route('accounting.journals.store') }}" id="je">
        @csrf
        @if ($entry->exists) @method('PUT') @endif
        <div class="box grid g3" style="margin-bottom:14px">
            <x-field name="entry_date" label="Date" type="date" :value="optional($entry->entry_date)->toDateString()" required />
            <x-field name="reference" label="Reference (optional)" :value="$entry->reference" hint="Invoice or receipt number" />
            <x-field name="memo" label="Memo" :value="$entry->memo" />
        </div>

        <section class="box scroll">
            <table class="lines">
                <thead><tr><th style="min-width:220px">Account</th><th style="min-width:160px">Details</th><th class="n" style="width:130px">Debit</th><th class="n" style="width:130px">Credit</th><th style="min-width:150px">VAT code</th><th style="min-width:130px">Emirate</th><th></th></tr></thead>
                <tbody id="rows">
                @foreach ($lines as $i => $l)
                    <tr data-row>
                        <td><select name="lines[{{ $i }}][account_id]" aria-label="Account, line {{ $i + 1 }}">
                            <option value=""></option>
                            @foreach ($accounts->groupBy('type') as $type => $group)
                                <optgroup label="{{ \App\Models\Account::TYPES[$type] }}">
                                    @foreach ($group as $a)<option value="{{ $a->id }}" @selected((string) ($l['account_id'] ?? '') === (string) $a->id)>{{ $a->label() }}</option>@endforeach
                                </optgroup>
                            @endforeach
                        </select></td>
                        <td><input type="text" name="lines[{{ $i }}][description]" value="{{ $l['description'] ?? '' }}" aria-label="Details, line {{ $i + 1 }}"></td>
                        <td><input type="text" inputmode="decimal" class="amt" name="lines[{{ $i }}][debit]" value="{{ $l['debit'] ?? '' }}" aria-label="Debit, line {{ $i + 1 }}" data-dr></td>
                        <td><input type="text" inputmode="decimal" class="amt" name="lines[{{ $i }}][credit]" value="{{ $l['credit'] ?? '' }}" aria-label="Credit, line {{ $i + 1 }}" data-cr></td>
                        <td><select name="lines[{{ $i }}][tax_code_id]" aria-label="VAT code, line {{ $i + 1 }}" data-tax>
                            <option value="" data-rate="0">No VAT</option>
                            @foreach ($taxCodes as $t)<option value="{{ $t->id }}" data-rate="{{ $t->rate_bp }}" data-kind="{{ $t->kind }}" data-dir="{{ $t->direction }}" @selected((string) ($l['tax_code_id'] ?? '') === (string) $t->id)>{{ $t->code }} · {{ $t->ratePercent() }}</option>@endforeach
                        </select></td>
                        <td><select name="lines[{{ $i }}][emirate]" aria-label="Emirate, line {{ $i + 1 }}">
                            <option value="">{{ $company->emirate ? 'Default: '.$company->emirate : 'Pick for 5% sales' }}</option>
                            @foreach (config('erp.emirates') as $em)<option @selected(($l['emirate'] ?? '') === $em)>{{ $em }}</option>@endforeach
                        </select></td>
                        <td><button type="button" class="btn small ghost" data-remove aria-label="Remove line {{ $i + 1 }}">✕</button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="row" style="justify-content:space-between;margin-top:8px">
                <button type="button" class="btn small ghost" id="add">Add line</button>
                <div class="totals" aria-live="polite">
                    <span>Debits <b id="tdr">0.00</b></span>
                    <span>Credits <b id="tcr">0.00</b></span>
                    <span>VAT added <b id="tvat">0.00</b></span>
                    <span id="diff"></span>
                </div>
            </div>
        </section>

        <div class="row" style="margin-top:16px">
            <button class="btn ghost" type="submit" name="action" value="draft">Save as draft</button>
            <button class="btn" type="submit" name="action" value="post">Save and post</button>
            <a class="btn ghost" href="{{ $entry->exists ? route('accounting.journals.show', $entry) : route('accounting.journals.index') }}">Cancel</a>
        </div>
    </form>

    <script>
    (() => {
        const rows = document.getElementById('rows');
        const fils = v => { v = (v || '').replace(/[ ,]/g, ''); if (!/^\d+(\.\d{0,2})?$/.test(v)) return 0; const [a, b = ''] = v.split('.'); return +a * 100 + +(b + '00').slice(0, 2); };
        const fmt = f => (f < 0 ? '-' : '') + (Math.abs(f) / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const vatOf = (f, bp) => Math.floor((f * bp + 5000) / 10000);
        function recalc() {
            let dr = 0, cr = 0, vat = 0;
            rows.querySelectorAll('[data-row]').forEach(tr => {
                const d = fils(tr.querySelector('[data-dr]').value), c = fils(tr.querySelector('[data-cr]').value);
                const opt = tr.querySelector('[data-tax]').selectedOptions[0];
                const bp = +(opt?.dataset.rate || 0), kind = opt?.dataset.kind;
                const v = vatOf(d + c, bp);
                dr += d; cr += c;
                if (v) {
                    vat += v;
                    if (kind === 'reverse_charge') { dr += v; cr += v; }
                    else if (d) dr += v; else cr += v;
                }
            });
            document.getElementById('tdr').textContent = fmt(dr);
            document.getElementById('tcr').textContent = fmt(cr);
            document.getElementById('tvat').textContent = fmt(vat);
            const diff = document.getElementById('diff');
            diff.textContent = dr === cr ? (dr ? 'Balanced' : '') : 'Off by ' + fmt(Math.abs(dr - cr));
            diff.className = dr === cr ? 'up' : 'dn';
        }
        function renumber() {
            rows.querySelectorAll('[data-row]').forEach((tr, i) => tr.querySelectorAll('[name]').forEach(el => {
                el.name = el.name.replace(/lines\[\d+\]/, `lines[${i}]`);
                el.setAttribute('aria-label', el.getAttribute('aria-label').replace(/line \d+/, `line ${i + 1}`));
            }));
        }
        rows.addEventListener('input', recalc);
        rows.addEventListener('change', recalc);
        rows.addEventListener('click', e => {
            if (!e.target.matches('[data-remove]')) return;
            if (rows.querySelectorAll('[data-row]').length > 2) { e.target.closest('tr').remove(); renumber(); recalc(); }
        });
        document.getElementById('add').addEventListener('click', () => {
            const tr = rows.querySelector('[data-row]').cloneNode(true);
            tr.querySelectorAll('input').forEach(i => i.value = '');
            tr.querySelectorAll('select').forEach(s => s.selectedIndex = 0);
            rows.appendChild(tr); renumber(); recalc();
        });
        recalc();
    })();
    </script>
</x-app-layout>
