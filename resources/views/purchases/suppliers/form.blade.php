<x-app-layout :title="$supplier->exists ? 'Edit '.$supplier->name : 'New supplier'">
    <div class="top"><h1>{{ $supplier->exists ? 'Edit '.$supplier->name : 'New supplier' }}</h1></div>
    <x-purchases-tabs />

    <form method="POST" action="{{ $supplier->exists ? route('purchases.suppliers.update', $supplier) : route('purchases.suppliers.store') }}" class="grid" style="max-width:880px">
        @csrf
        @if ($supplier->exists) @method('PUT') @endif
        <section class="box grid g2">
            <x-field name="name" label="Name" :value="$supplier->name" required />
            <x-field name="legal_name" label="Legal name (optional)" :value="$supplier->legal_name" />
            <x-field name="trn" label="VAT TRN (optional)" :value="$supplier->trn" inputmode="numeric" maxlength="15" hint="15 digits, from their tax invoice. Only UAE suppliers have one." />
            <x-field name="contact_name" label="Contact person" :value="$supplier->contact_name" />
            <x-field name="email" label="Email" type="email" :value="$supplier->email" />
            <x-field name="phone" label="Phone" :value="$supplier->phone" />
        </section>
        <section class="box grid g2">
            <x-field name="address" label="Address" :value="$supplier->address" />
            <label class="field"><span>Country</span>
                <input type="text" name="country" value="{{ old('country', $supplier->country) }}" list="countries" required>
                <datalist id="countries"><option>United Arab Emirates</option><option>Saudi Arabia</option><option>Oman</option><option>India</option><option>United Kingdom</option><option>United States</option><option>Ireland</option><option>Germany</option><option>Singapore</option></datalist>
                @error('country')<span class="error">{{ $message }}</span>@enderror
            </label>
            <x-field name="payment_terms_days" label="Their payment terms (days)" type="number" min="0" max="365" :value="$supplier->payment_terms_days" hint="Sets the due date on new bills. 0 means due on receipt" required />
            <label class="field"><span>Usual account for their bills</span>
                <select name="default_account_id">
                    <option value="">None</option>
                    @foreach ($accounts as $a)<option value="{{ $a->id }}" @selected((string) old('default_account_id', $supplier->default_account_id) === (string) $a->id)>{{ $a->label() }}</option>@endforeach
                </select>
                @error('default_account_id')<span class="error">{{ $message }}</span>@enderror
            </label>
            <label class="field"><span>Usual VAT code</span>
                <select name="default_tax_code_id">
                    <option value="">Automatic: 5% with a TRN, reverse charge from abroad</option>
                    @foreach ($taxCodes as $t)<option value="{{ $t->id }}" @selected((string) old('default_tax_code_id', $supplier->default_tax_code_id) === (string) $t->id)>{{ $t->code }} · {{ $t->name }}</option>@endforeach
                </select>
            </label>
            <label class="check" style="align-self:end"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $supplier->is_active))> Active</label>
        </section>
        <section class="box grid">
            <label class="field"><span>Bank details for paying them (optional)</span><textarea name="bank_details" rows="2">{{ old('bank_details', $supplier->bank_details) }}</textarea>
                <span class="hint">Check any change of bank details by phone with someone you know there before you pay. Changed bank details are a common fraud.</span></label>
            <label class="field"><span>Notes (only seen inside the app)</span><textarea name="notes" rows="3">{{ old('notes', $supplier->notes) }}</textarea></label>
        </section>
        <div class="row">
            <button class="btn" type="submit">Save supplier</button>
            <a class="btn ghost" href="{{ $supplier->exists ? route('purchases.suppliers.show', $supplier) : route('purchases.suppliers.index') }}">Cancel</a>
        </div>
    </form>
</x-app-layout>
