@php
    $money = fn ($v) => \App\Support\Money::input((int) $v);
    $title = $e->exists ? 'Edit '.$e->displayName() : 'New staff record';
@endphp
<x-app-layout :title="$title">
    <div class="top"><div><h1>{{ $title }}</h1><div class="note">Name, email, job title, department and manager are on the user account. Change those on the Users screen.</div></div></div>
    <x-hr-tabs />

    <form method="POST" action="{{ $e->exists ? route('hr.staff.update', $e) : route('hr.staff.store') }}" class="grid" style="max-width:920px">
        @csrf
        @if ($e->exists) @method('PUT') @endif
        <section class="box grid g2">
            @if ($e->exists)
                <label class="field"><span>Person</span><input type="text" value="{{ $e->user->name }}" disabled></label>
            @else
                <label class="field"><span>Person</span>
                    <select name="user_id" required>
                        <option value="">Pick a user</option>
                        @foreach ($people as $p)<option value="{{ $p->id }}" @selected((string) old('user_id', $e->user_id) === (string) $p->id)>{{ $p->name }} · {{ $p->email }}</option>@endforeach
                    </select>
                    <span class="hint">Only active users without a staff record are listed.</span>
                    @error('user_id')<span class="error">{{ $message }}</span>@enderror
                </label>
            @endif
            <x-field name="nationality" label="Nationality" :value="$e->nationality" />
            <x-field name="joining_date" label="Joining date" type="date" :value="$e->joining_date?->toDateString()" required hint="Leave and gratuity count from this day." />
            <x-field name="probation_end_date" label="Probation ends (optional)" type="date" :value="$e->probation_end_date?->toDateString()" hint="Up to 6 months under UAE law." />
            <x-field name="contract_end_date" label="Contract ends (optional)" type="date" :value="$e->contract_end_date?->toDateString()" />
            <x-field name="visa_expiry" label="Visa expiry" type="date" :value="$e->visa_expiry?->toDateString()" />
            <x-field name="emirates_id_expiry" label="Emirates ID expiry" type="date" :value="$e->emirates_id_expiry?->toDateString()" />
            <x-field name="passport_expiry" label="Passport expiry" type="date" :value="$e->passport_expiry?->toDateString()" hint="Only dates are kept here, not document numbers." />
        </section>

        <section class="box">
            <h2 style="margin:0 0 12px">Monthly pay (AED)</h2>
            <div class="grid g2">
            <x-field name="basic_salary" label="Basic salary" :value="$money($e->basic_salary)" inputmode="decimal" required hint="Gratuity and leave paid out are worked out on basic." />
            <x-field name="housing_allowance" label="Housing allowance" :value="$money($e->housing_allowance)" inputmode="decimal" />
            <x-field name="transport_allowance" label="Transport allowance" :value="$money($e->transport_allowance)" inputmode="decimal" />
            <x-field name="other_allowance" label="Other fixed allowance" :value="$money($e->other_allowance)" inputmode="decimal" />
            <label class="field"><span>Paid by</span>
                <select name="payment_method">@foreach (\App\Models\Employee::PAYMENT_METHODS as $key => $label)<option value="{{ $key }}" @selected(old('payment_method', $e->payment_method) === $key)>{{ $label }}</option>@endforeach</select>
            </label>
            <x-field name="person_code" label="MOHRE personal number" :value="$e->person_code" inputmode="numeric" maxlength="14" hint="14 digits, on the work permit. Needed for WPS." />
            <x-field name="bank_routing_code" label="Their bank's routing code" :value="$e->bank_routing_code" inputmode="numeric" maxlength="9" hint="9 digits. Their bank can tell them." />
            <x-field name="iban" label="IBAN" :value="$e->iban" maxlength="34" placeholder="AE07 0331 2345 6789 0123 456" />
            </div>
        </section>

        <section class="box">
            <h2 style="margin:0 0 12px">Leave</h2>
            <div class="grid g2">
            <x-field name="annual_leave_days" label="Annual leave a year (days)" type="number" min="30" max="60" :value="$e->annual_leave_days" required hint="30 under the law. More if the contract gives more." />
            <div></div>
            <x-field name="leave_balance_as_of" label="Opening balance counted on (optional)" type="date" :value="$e->leave_balance_as_of?->toDateString()" hint="For people who joined before this app. Leave earned after this date is added." />
            <x-field name="leave_opening_balance" label="Days free on that date" :value="$e->leave_balance_as_of ? $e->leave_opening_balance : ''" inputmode="decimal" />
            </div>
        </section>

        <section class="box">
            <h2 style="margin:0 0 12px">Status</h2>
            <div class="grid g2">
            <label class="field"><span>Status</span>
                <select name="status"><option value="active" @selected(old('status', $e->status) === 'active')>On staff</option><option value="left" @selected(old('status', $e->status) === 'left')>Left, or leaving</option></select>
                <span class="hint">For someone leaving, add the last day. Their final payroll pays gratuity and unused leave.</span>
            </label>
            <x-field name="leaving_date" label="Last working day" type="date" :value="$e->leaving_date?->toDateString()" />
            <label class="field"><span>Why they left</span>
                <select name="leaving_reason"><option value="">Not leaving</option>@foreach (\App\Models\Employee::LEAVING_REASONS as $key => $label)<option value="{{ $key }}" @selected(old('leaving_reason', $e->leaving_reason) === $key)>{{ $label }}</option>@endforeach</select>
                @error('leaving_reason')<span class="error">{{ $message }}</span>@enderror
            </label>
            </div>
            <label class="field" style="margin-top:12px"><span>Notes (only HR and payroll see these)</span><textarea name="notes" rows="3">{{ old('notes', $e->notes) }}</textarea></label>
        </section>
        <div class="row">
            <button class="btn" type="submit">Save staff record</button>
            <a class="btn ghost" href="{{ $e->exists ? route('hr.staff.show', $e) : route('hr.staff.index') }}">Cancel</a>
        </div>
    </form>
</x-app-layout>
