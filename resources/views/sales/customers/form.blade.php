<x-app-layout :title="$customer->exists ? 'Edit '.$customer->name : 'New customer'">
    <div class="top"><h1>{{ $customer->exists ? 'Edit '.$customer->name : 'New customer' }}</h1></div>
    <x-sales-tabs />

    <form method="POST" action="{{ $customer->exists ? route('sales.customers.update', $customer) : route('sales.customers.store') }}" class="grid" style="max-width:880px">
        @csrf
        @if ($customer->exists) @method('PUT') @endif
        <section class="box grid g2">
            <x-field name="name" label="Name" :value="$customer->name" required />
            <x-field name="legal_name" label="Legal name for invoices (optional)" :value="$customer->legal_name" hint="As on their trade licence, if different" />
            <x-field name="trn" label="VAT TRN (optional)" :value="$customer->trn" inputmode="numeric" maxlength="15" hint="15 digits. Printed on tax invoices when they're VAT registered." />
            <x-field name="contact_name" label="Contact person" :value="$customer->contact_name" />
            <x-field name="email" label="Email for invoices" type="email" :value="$customer->email" />
            <x-field name="phone" label="Phone" :value="$customer->phone" />
        </section>
        <section class="box grid g2">
            <x-field name="address" label="Address" :value="$customer->address" />
            <label class="field"><span>Country</span>
                <input type="text" name="country" value="{{ old('country', $customer->country) }}" list="countries" required>
                <datalist id="countries"><option>United Arab Emirates</option><option>Saudi Arabia</option><option>Oman</option><option>Qatar</option><option>Bahrain</option><option>Kuwait</option><option>India</option><option>United Kingdom</option><option>United States</option><option>Germany</option></datalist>
                @error('country')<span class="error">{{ $message }}</span>@enderror
            </label>
            <label class="field"><span>Emirate</span>
                <select name="emirate">
                    <option value="">Outside the UAE</option>
                    @foreach (config('erp.emirates') as $em)<option @selected(old('emirate', $customer->emirate) === $em)>{{ $em }}</option>@endforeach
                </select>
                <span class="hint">Place of supply for 5% sales, used on the VAT return</span>
                @error('emirate')<span class="error">{{ $message }}</span>@enderror
            </label>
            <x-field name="payment_terms_days" label="Payment terms (days)" type="number" min="0" max="365" :value="$customer->payment_terms_days" hint="0 means due on receipt" required />
            <label class="field"><span>VAT code for new lines</span>
                <select name="default_tax_code_id">
                    <option value="">Automatic: 5% in the UAE, zero rated abroad</option>
                    @foreach ($taxCodes as $t)<option value="{{ $t->id }}" @selected((string) old('default_tax_code_id', $customer->default_tax_code_id) === (string) $t->id)>{{ $t->code }} · {{ $t->name }}</option>@endforeach
                </select>
            </label>
            <label class="check" style="align-self:end"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $customer->is_active))> Active</label>
        </section>
        <section class="box">
            <label class="field"><span>Notes (only seen inside the app)</span><textarea name="notes" rows="3">{{ old('notes', $customer->notes) }}</textarea></label>
        </section>
        <div class="row">
            <button class="btn" type="submit">Save customer</button>
            <a class="btn ghost" href="{{ $customer->exists ? route('sales.customers.show', $customer) : route('sales.customers.index') }}">Cancel</a>
        </div>
    </form>
</x-app-layout>
