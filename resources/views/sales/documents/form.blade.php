@php
    $label = \App\Models\SalesDocument::TYPES[$type];
    $title = $doc->exists ? 'Edit '.$doc->displayNumber() : 'New '.strtolower($label);
@endphp
<x-app-layout :title="$title">
    <div class="top">
        <div><h1>{{ $title }}</h1>
        <div class="note">Prices are before VAT. VAT is worked out on each line from its VAT code.</div></div>
    </div>
    <x-sales-tabs />

    @if ($errors->any())
        <div class="flash bad" role="alert">@foreach (collect($errors->all())->unique()->take(5) as $msg)<div>{{ $msg }}</div>@endforeach</div>
    @endif
    @if ($customers->isEmpty())
        <div class="warn">Add a customer first. @can('customers.manage')<a href="{{ route('sales.customers.create') }}">New customer</a>@endcan</div>
    @endif

    <form method="POST" action="{{ $doc->exists ? route($routes.'.update', $doc) : route($routes.'.store') }}" id="doc">
        @csrf
        @if ($doc->exists) @method('PUT') @endif
        <div class="box grid g3" style="margin-bottom:14px">
            <label class="field"><span>Customer</span>
                <select name="customer_id" id="customer" required>
                    <option value=""></option>
                    @foreach ($customers as $c)<option value="{{ $c->id }}" data-emirate="{{ $c->emirate }}" data-tax="{{ $c->suggestedTaxCodeId() }}" @selected((string) old('customer_id', $doc->customer_id) === (string) $c->id)>{{ $c->name }}</option>@endforeach
                </select>
                @error('customer_id')<span class="error">{{ $message }}</span>@enderror
            </label>
            <x-field name="issue_date" :label="$type === 'quotation' ? 'Date' : 'Invoice date'" type="date" :value="optional($doc->issue_date)->toDateString()" required />
            @if ($type === 'invoice')
                <x-field name="due_date" label="Due date (optional)" type="date" :value="optional($doc->due_date)->toDateString()" hint="Left empty, it follows the customer's payment terms" />
                <x-field name="supply_date" label="Date of supply (optional)" type="date" :value="optional($doc->supply_date)->toDateString()" hint="Only if the work was delivered on another date" />
            @else
                <x-field name="valid_until" label="Valid until (optional)" type="date" :value="optional($doc->valid_until)->toDateString()" hint="Left empty, 30 days" />
            @endif
            <label class="field"><span>Place of supply</span>
                <select name="emirate" id="emirate">
                    <option value="">{{ $company->emirate ? 'Customer\'s emirate, or '.$company->emirate : 'Customer\'s emirate' }}</option>
                    @foreach (config('erp.emirates') as $em)<option @selected(old('emirate', $doc->emirate) === $em)>{{ $em }}</option>@endforeach
                </select>
                <span class="hint">Sets the emirate on the VAT return for 5% lines</span>
            </label>
            <x-field name="reference" label="Customer PO or reference (optional)" :value="$doc->reference" />
            @if ($projects->isNotEmpty())
                <label class="field"><span>Project (optional)</span>
                    <select name="project_id" id="project">
                        <option value="">No project</option>
                        @foreach ($projects as $p)<option value="{{ $p->id }}" data-customer="{{ $p->customer_id }}" @selected((string) old('project_id', $doc->project_id) === (string) $p->id)>{{ $p->code }} · {{ $p->name }}</option>@endforeach
                    </select>
                    <span class="hint">Counts this {{ $type === 'quotation' ? 'quotation' : 'invoice' }} toward the project's income</span>
                    @error('project_id')<span class="error">{{ $message }}</span>@enderror
                </label>
            @endif
        </div>

        <section class="box scroll">
            <table class="lines">
                <thead><tr><th style="min-width:240px">Description</th><th class="n" style="width:90px">Qty</th><th class="n" style="width:130px">Unit price</th><th style="min-width:190px">Income account</th><th style="min-width:130px">VAT</th><th class="n" style="width:120px">Amount</th><th></th></tr></thead>
                <tbody id="rows">
                @foreach ($lines as $i => $l)
                    <tr data-row>
                        <td><input type="text" name="lines[{{ $i }}][description]" value="{{ $l['description'] ?? '' }}" aria-label="Description, line {{ $i + 1 }}"></td>
                        <td><input type="text" inputmode="decimal" class="amt" name="lines[{{ $i }}][quantity]" value="{{ $l['quantity'] ?? '1' }}" aria-label="Quantity, line {{ $i + 1 }}" data-qty></td>
                        <td><input type="text" inputmode="decimal" class="amt" name="lines[{{ $i }}][unit_price]" value="{{ $l['unit_price'] ?? '' }}" aria-label="Unit price, line {{ $i + 1 }}" data-price></td>
                        <td><select name="lines[{{ $i }}][account_id]" aria-label="Income account, line {{ $i + 1 }}">
                            @foreach ($incomeAccounts as $a)<option value="{{ $a->id }}" @selected((string) ($l['account_id'] ?? '') === (string) $a->id)>{{ $a->label() }}</option>@endforeach
                        </select></td>
                        <td><select name="lines[{{ $i }}][tax_code_id]" aria-label="VAT, line {{ $i + 1 }}" data-tax>
                            <option value="" data-rate="0">No VAT</option>
                            @foreach ($taxCodes as $t)<option value="{{ $t->id }}" data-rate="{{ $t->rate_bp }}" @selected((string) ($l['tax_code_id'] ?? '') === (string) $t->id)>{{ $t->code }} · {{ $t->ratePercent() }}</option>@endforeach
                        </select></td>
                        <td class="n money" data-net>0.00</td>
                        <td><button type="button" class="btn small ghost" data-remove aria-label="Remove line {{ $i + 1 }}">✕</button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="row" style="justify-content:space-between;margin-top:8px">
                <button type="button" class="btn small ghost" id="add">Add line</button>
                <div class="totals" aria-live="polite">
                    <span>Before VAT <b id="tnet">0.00</b></span>
                    <span>VAT <b id="tvat">0.00</b></span>
                    <span>Total AED <b id="ttot">0.00</b></span>
                </div>
            </div>
            <p class="note" style="margin:4px 0 0">For a discount, add a line with a minus price, like -500.</p>
        </section>

        <section class="box" style="margin-top:14px">
            <label class="field"><span>Notes printed on the {{ strtolower($label) }} (optional)</span><textarea name="notes" rows="3">{{ old('notes', $doc->notes) }}</textarea></label>
        </section>

        <div class="row" style="margin-top:16px">
            @if ($type === 'invoice')
                <button class="btn ghost" type="submit" name="action" value="draft">Save as draft</button>
                @can('invoices.create')<button class="btn" type="submit" name="action" value="issue" onclick="return confirm('Issue this invoice? It gets the next number and is posted to the books. After that it can only be voided or credited.')">Save and issue</button>@endcan
            @else
                <button class="btn" type="submit">Save quotation</button>
            @endif
            <a class="btn ghost" href="{{ $doc->exists ? route($routes.'.show', $doc) : route($routes.'.index') }}">Cancel</a>
        </div>
    </form>

    <script>
    (() => {
        const rows = document.getElementById('rows');
        const fils = v => { v = (v || '').replace(/[ ,]/g, ''); const m = v.match(/^(-)?(\d+)(?:\.(\d{0,2}))?$/); if (!m) return 0; const f = +m[2] * 100 + +((m[3] || '') + '00').slice(0, 2); return m[1] ? -f : f; };
        const milli = v => { v = (v || '').replace(/[ ,]/g, ''); const m = v.match(/^(\d+)(?:\.(\d{0,3}))?$/); return m ? +m[1] * 1000 + +((m[2] || '') + '000').slice(0, 3) : 0; };
        const round = (x, d) => (x < 0 ? -1 : 1) * Math.floor((Math.abs(x) + d / 2) / d);
        const fmt = f => (f < 0 ? '-' : '') + (Math.abs(f) / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        function recalc() {
            let net = 0, vat = 0;
            rows.querySelectorAll('[data-row]').forEach(tr => {
                const n = round(milli(tr.querySelector('[data-qty]').value || '1') * fils(tr.querySelector('[data-price]').value), 1000);
                const bp = +(tr.querySelector('[data-tax]').selectedOptions[0]?.dataset.rate || 0);
                const v = round(n * bp, 10000);
                tr.querySelector('[data-net]').textContent = fmt(n);
                net += n; vat += v;
            });
            document.getElementById('tnet').textContent = fmt(net);
            document.getElementById('tvat').textContent = fmt(vat);
            document.getElementById('ttot').textContent = fmt(net + vat);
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
            if (rows.querySelectorAll('[data-row]').length > 1) { e.target.closest('tr').remove(); renumber(); recalc(); }
        });
        document.getElementById('add').addEventListener('click', () => {
            const src = rows.querySelector('[data-row]:last-child');
            const tr = src.cloneNode(true);
            tr.querySelectorAll('input').forEach(i => i.value = i.matches('[data-qty]') ? '1' : '');
            tr.querySelectorAll('select').forEach((s, k) => s.value = src.querySelectorAll('select')[k].value);
            rows.appendChild(tr); renumber(); recalc();
        });
        // A new customer brings their usual VAT code to lines that are still empty.
        document.getElementById('customer').addEventListener('change', e => {
            const tax = e.target.selectedOptions[0]?.dataset.tax;
            if (!tax) return;
            rows.querySelectorAll('[data-row]').forEach(tr => {
                if (!tr.querySelector('[data-price]').value) tr.querySelector('[data-tax]').value = tax;
            });
            recalc();
        });
        recalc();
    })();
    </script>
    <script>
        (() => {
            const customer = document.getElementById('customer'), project = document.getElementById('project');
            if (!customer || !project) return;
            const sync = () => {
                for (const o of project.options) {
                    if (!o.value) continue;
                    o.hidden = o.dataset.customer !== customer.value;
                    if (o.hidden && o.selected) project.value = '';
                }
            };
            customer.addEventListener('change', sync);
            sync();
        })();
    </script>
</x-app-layout>
