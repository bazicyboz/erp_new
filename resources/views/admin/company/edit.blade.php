<x-app-layout title="Company settings">
    <div class="top">
        <div><h1>Company settings</h1><div class="note">Used on invoices, VAT returns and the WPS salary file.</div></div>
    </div>
    @php $months = collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => \Carbon\Carbon::create(2000, $m, 1)->format('F')]); @endphp
    <form method="POST" action="{{ route('admin.company.update') }}" class="grid g2">
        @csrf @method('PUT')
        <section class="box grid" style="gap:14px;align-content:start">
            <h2>Company</h2>
            <x-field name="name" label="Short name (shown in the app)" :value="$company->name" :disabled="!$canEdit" required />
            <x-field name="legal_name" label="Legal name" :value="$company->legal_name" hint="Exactly as on the trade licence." :disabled="!$canEdit" />
            <label class="field"><span>Emirate</span>
                <select name="emirate" @disabled(!$canEdit)>
                    <option value="">Choose</option>
                    @foreach ($emirates as $e)<option @selected(old('emirate', $company->emirate) === $e)>{{ $e }}</option>@endforeach
                </select>
                @error('emirate')<span class="error">{{ $message }}</span>@enderror
            </label>
            <x-field name="address" label="Address" :value="$company->address" :disabled="!$canEdit" />
            <div class="grid" style="grid-template-columns:1fr 1fr;gap:14px">
                <x-field name="po_box" label="PO Box" :value="$company->po_box" :disabled="!$canEdit" />
                <x-field name="phone" label="Phone" :value="$company->phone" :disabled="!$canEdit" />
            </div>
            <div class="grid" style="grid-template-columns:1fr 1fr;gap:14px">
                <x-field name="email" label="Accounts email" type="email" :value="$company->email" :disabled="!$canEdit" />
                <x-field name="website" label="Website" type="url" :value="$company->website" placeholder="https://" :disabled="!$canEdit" />
            </div>
        </section>

        <div class="grid" style="gap:14px;align-content:start">
            <section class="panel grid" style="gap:14px">
                <h2 style="margin:0">VAT and accounting</h2>
                <label class="check"><input type="hidden" name="vat_registered" value="0"><input type="checkbox" name="vat_registered" value="1" @checked(old('vat_registered', $company->vat_registered)) @disabled(!$canEdit)> Registered for UAE VAT (5%)</label>
                <x-field name="trn" label="Tax Registration Number (TRN)" :value="$company->trn" inputmode="numeric" maxlength="15" hint="15 digits from your FTA certificate." :disabled="!$canEdit" />
                <div class="grid" style="grid-template-columns:1fr 1fr;gap:14px">
                    <label class="field"><span>VAT returns</span>
                        <select name="vat_return_period" @disabled(!$canEdit)>
                            <option value="quarterly" @selected(old('vat_return_period', $company->vat_return_period) === 'quarterly')>Quarterly</option>
                            <option value="monthly" @selected(old('vat_return_period', $company->vat_return_period) === 'monthly')>Monthly</option>
                        </select>
                    </label>
                    <label class="field"><span>Financial year starts</span>
                        <select name="fiscal_year_start_month" @disabled(!$canEdit)>
                            @foreach ($months as $n => $label)<option value="{{ $n }}" @selected(old('fiscal_year_start_month', $company->fiscal_year_start_month) == $n)>{{ $label }}</option>@endforeach
                        </select>
                    </label>
                </div>
                <div class="note">Currency: {{ $company->base_currency }} · Time zone: {{ $company->timezone }}</div>
            </section>
            <section class="box grid" style="gap:14px">
                <h2 style="margin:0">Purchases</h2>
                <x-field name="purchase_approval_limit" label="Approval limit for purchase orders (AED, before VAT)" :value="($company->purchase_approval_limit ?? 500000) === 0 ? '0' : \App\Support\Money::input($company->purchase_approval_limit ?? 500000)" inputmode="decimal" hint="Orders up to this amount are approved when sent. Larger ones need someone with approval rights. 0 means every order needs approval." :disabled="!$canEdit" />
            </section>
            <section class="box grid" style="gap:14px">
                <h2 style="margin:0">Payroll and leave</h2>
                <x-field name="mohre_employer_id" label="MOHRE employer ID" :value="$company->mohre_employer_id" inputmode="numeric" maxlength="13" hint="13 digits. Goes at the start of every salary file name." :disabled="!$canEdit" />
                <x-field name="wps_bank_routing_code" label="Bank or exchange routing code" :value="$company->wps_bank_routing_code" inputmode="numeric" maxlength="9" hint="9 digits, from the bank that runs your WPS." :disabled="!$canEdit" />
                <label class="field"><span>Count leave days as</span>
                    <select name="leave_day_basis" @disabled(!$canEdit)>
                        <option value="calendar" @selected(old('leave_day_basis', $company->leave_day_basis) === 'calendar')>Calendar days, as the Labour Law does (30 a year)</option>
                        <option value="working" @selected(old('leave_day_basis', $company->leave_day_basis) === 'working')>Working days, Monday to Friday without holidays</option>
                    </select>
                    <span class="hint">Changes how new leave requests are counted. If you pick working days, staff contracts usually give 22 or more working days a year.</span>
                </label>
            </section>
            <section class="box grid" style="gap:14px">
                <h2 style="margin:0">Printed on invoices</h2>
                <label class="field"><span>How to pay</span>
                    <textarea name="invoice_bank_details" rows="4" @disabled(!$canEdit) placeholder="Bank name&#10;Account name&#10;IBAN AE..">{{ old('invoice_bank_details', $company->invoice_bank_details) }}</textarea>
                    <span class="hint">Bank, account name and IBAN, as customers should see them</span>
                    @error('invoice_bank_details')<span class="error">{{ $message }}</span>@enderror
                </label>
                <label class="field"><span>Terms</span>
                    <textarea name="invoice_terms" rows="3" @disabled(!$canEdit)>{{ old('invoice_terms', $company->invoice_terms) }}</textarea>
                    @error('invoice_terms')<span class="error">{{ $message }}</span>@enderror
                </label>
            </section>
            @if ($canEdit)<div class="row"><button class="btn" type="submit">Save settings</button></div>@endif
        </div>
    </form>
</x-app-layout>
