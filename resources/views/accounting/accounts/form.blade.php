<x-app-layout :title="$account->exists ? 'Edit account' : 'Add account'">
    <div class="top"><div><h1>{{ $account->exists ? 'Edit '.$account->label() : 'Add account' }}</h1></div></div>
    <x-accounting-tabs />

    <form method="POST" action="{{ $account->exists ? route('accounting.accounts.update', $account) : route('accounting.accounts.store') }}" class="box" style="max-width:640px">
        @csrf
        @if ($account->exists) @method('PUT') @endif
        <div class="grid g2">
            <x-field name="code" label="Code" :value="$account->code" required hint="Numbers group the accounts: 1 assets, 2 liabilities, 3 equity, 4 income, 5 and 6 costs." />
            <x-field name="name" label="Name" :value="$account->name" required />
        </div>
        <div class="grid g2" style="margin-top:14px">
            <label class="field"><span>Type</span>
                <select name="type" @disabled($account->is_system)>
                    @foreach (\App\Models\Account::TYPES as $k => $l)<option value="{{ $k }}" @selected(old('type', $account->type) === $k)>{{ $l }}</option>@endforeach
                </select>
                @error('type')<span class="error">{{ $message }}</span>@enderror
            </label>
            <label class="field"><span>Used for (optional)</span>
                <select name="subtype" @disabled($account->is_system)>
                    <option value="">Nothing special</option>
                    @foreach (\App\Models\Account::SUBTYPES as $k => $l)<option value="{{ $k }}" @selected(old('subtype', $account->subtype) === $k)>{{ $l }}</option>@endforeach
                </select>
                <span class="hint">Tells the overview and VAT return which accounts are bank, receivables, VAT and so on.</span>
            </label>
        </div>
        @if ($account->is_system)
            @foreach (['type' => $account->type, 'subtype' => $account->subtype] as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <p class="note">The app uses this account itself, so its type stays fixed and it can't be switched off.</p>
        @endif
        <div style="margin-top:14px"><x-field name="description" label="Notes (optional)" :value="$account->description" /></div>
        <label class="check" style="margin-top:14px">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $account->is_active ?? true)) @disabled($account->is_system)>
            Active (switched-off accounts keep their history but can't be picked on new entries)
        </label>
        @if ($account->is_system)<input type="hidden" name="is_active" value="1">@endif
        <div class="row" style="margin-top:18px">
            <button class="btn" type="submit">Save account</button>
            <a class="btn ghost" href="{{ route('accounting.accounts.index') }}">Cancel</a>
        </div>
    </form>
</x-app-layout>
