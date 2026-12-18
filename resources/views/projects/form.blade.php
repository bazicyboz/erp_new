<x-app-layout :title="$project->exists ? 'Edit '.$project->name : 'New project'">
    <div class="top"><h1>{{ $project->exists ? 'Edit '.$project->code : 'New project' }}</h1></div>
    <x-projects-tabs />

    <form method="POST" action="{{ $project->exists ? route('projects.update', $project) : route('projects.store') }}" class="grid" style="max-width:960px">
        @csrf
        @if ($project->exists) @method('PUT') @endif
        <section class="box grid g2">
            <x-field name="name" label="Project name" :value="$project->name" required />
            <label class="field"><span>Customer</span>
                <select name="customer_id">
                    <option value="">None, internal project</option>
                    @foreach ($customers as $c)<option value="{{ $c->id }}" @selected((string) old('customer_id', $project->customer_id) === (string) $c->id)>{{ $c->name }}</option>@endforeach
                </select>
                @error('customer_id')<span class="error">{{ $message }}</span>@enderror
            </label>
            <label class="field"><span>Project lead</span>
                <select name="manager_id">
                    <option value="">Nobody yet</option>
                    @foreach ($users as $u)<option value="{{ $u->id }}" @selected((string) old('manager_id', $project->manager_id) === (string) $u->id)>{{ $u->name }}</option>@endforeach
                </select>
            </label>
            <label class="field"><span>Status</span>
                <select name="status">
                    @foreach (\App\Models\Project::STATUSES as $key => $label)<option value="{{ $key }}" @selected(old('status', $project->status) === $key)>{{ $label }}</option>@endforeach
                </select>
                <span class="hint">People book time only to planned and active projects</span>
            </label>
            <x-field name="start_date" label="Start date" type="date" :value="$project->start_date?->toDateString()" />
            <x-field name="end_date" label="End date" type="date" :value="$project->end_date?->toDateString()" />
        </section>

        <section class="box grid g2">
            <label class="field"><span>How it's billed</span>
                <select name="billing_type" id="billing">
                    @foreach (\App\Models\Project::BILLING as $key => $label)<option value="{{ $key }}" @selected(old('billing_type', $project->billing_type) === $key)>{{ $label }}</option>@endforeach
                </select>
                <span class="hint">Time projects bill approved hours. Fixed price projects are invoiced by hand.</span>
            </label>
            <x-field name="hourly_rate" label="Hourly rate (AED)" inputmode="decimal" :value="$project->hourly_rate ? \App\Support\Money::input($project->hourly_rate) : null" hint="Used for everyone without their own rate below" data-for="time" />
            <x-field name="contract_value" label="Fixed price (AED, before VAT)" inputmode="decimal" :value="$project->contract_value ? \App\Support\Money::input($project->contract_value) : null" data-for="fixed" />
            <x-field name="budget_hours" label="Budget (hours)" inputmode="decimal" :value="$project->budget_hours" hint="Shows a warning bar as time is logged" />
            <label class="field"><span>Income account</span>
                <select name="income_account_id">
                    <option value="">4010 Software development income</option>
                    @foreach ($incomeAccounts as $a)<option value="{{ $a->id }}" @selected((string) old('income_account_id', $project->income_account_id) === (string) $a->id)>{{ $a->code }} {{ $a->name }}</option>@endforeach
                </select>
                <span class="hint">Used on invoices made from hours</span>
            </label>
        </section>

        <section class="box scroll">
            <h2>Who can book time</h2>
            <p class="note">Tick the people on this project. Leave everyone unticked to let the whole company book time to it. A rate here replaces the project rate for that person.</p>
            <table>
                <thead><tr><th>On the project</th><th>Job title</th><th class="n" style="width:160px">Own rate (AED/h)</th></tr></thead>
                <tbody>
                @foreach ($users as $u)
                    @php($on = old("members.{$u->id}.on", array_key_exists($u->id, $memberRates)))
                    <tr>
                        <td><label class="check"><input type="hidden" name="members[{{ $u->id }}][on]" value="0"><input type="checkbox" name="members[{{ $u->id }}][on]" value="1" @checked($on)> {{ $u->name }}</label></td>
                        <td class="note">{{ $u->job_title }}</td>
                        <td class="n"><input name="members[{{ $u->id }}][rate]" inputmode="decimal" aria-label="Rate for {{ $u->name }}" style="text-align:right;max-width:140px"
                            value="{{ old("members.{$u->id}.rate", isset($memberRates[$u->id]) ? \App\Support\Money::input((int) $memberRates[$u->id]) : '') }}">
                            @error("members.{$u->id}.rate")<span class="error">{{ $message }}</span>@enderror</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @error('members')<span class="error">{{ $message }}</span>@enderror
        </section>

        <section class="box">
            <label class="field"><span>Description (only seen inside the app)</span><textarea name="description" rows="3">{{ old('description', $project->description) }}</textarea></label>
        </section>
        <div class="row">
            <button class="btn" type="submit">Save project</button>
            <a class="btn ghost" href="{{ $project->exists ? route('projects.show', $project) : route('projects.index') }}">Cancel</a>
        </div>
    </form>
    <script>
        (() => {
            const billing = document.getElementById('billing');
            const sync = () => document.querySelectorAll('[data-for]').forEach(el => {
                el.closest('label').style.display = el.dataset.for === billing.value ? '' : 'none';
            });
            billing.addEventListener('change', sync);
            sync();
        })();
    </script>
</x-app-layout>
