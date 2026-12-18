<x-app-layout :title="$user->exists ? 'Edit '.$user->name : 'Add user'">
    <div class="top">
        <div>
            <h1>{{ $user->exists ? $user->name : 'Add user' }}</h1>
            <div class="note">{{ $user->exists ? 'Last signed in '.($user->last_login_at?->diffForHumans() ?? 'never') : 'They sign in with their work email.' }}</div>
        </div>
        <a class="btn ghost" href="{{ route('admin.users.index') }}">Back to users</a>
    </div>

    <form method="POST" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}" class="grid g2">
        @csrf
        @if ($user->exists) @method('PUT') @endif
        <section class="box grid" style="gap:14px;align-content:start">
            <h2>Details</h2>
            <x-field name="name" label="Full name" :value="$user->name" required />
            <x-field name="email" label="Work email" type="email" :value="$user->email" required />
            <div class="grid" style="grid-template-columns:1fr 1fr;gap:14px">
                <x-field name="employee_code" label="Employee code" :value="$user->employee_code" placeholder="EMP-0001" />
                <x-field name="phone" label="Phone" :value="$user->phone" />
            </div>
            <div class="grid" style="grid-template-columns:1fr 1fr;gap:14px">
                <x-field name="job_title" label="Job title" :value="$user->job_title" />
                <x-field name="hourly_cost" label="Cost per hour (AED)" inputmode="decimal" :value="$user->hourly_cost ? \App\Support\Money::input($user->hourly_cost) : null" hint="Salary and costs per working hour, for project profit" />
            </div>
            <div class="grid" style="grid-template-columns:1fr 1fr;gap:14px">
                <label class="field"><span>Department</span>
                    <select name="department_id">
                        <option value="">None</option>
                        @foreach ($departments as $d)<option value="{{ $d->id }}" @selected(old('department_id', $user->department_id) == $d->id)>{{ $d->name }}</option>@endforeach
                    </select>
                </label>
                <label class="field"><span>Reports to</span>
                    <select name="manager_id">
                        <option value="">No one</option>
                        @foreach ($managers as $m)<option value="{{ $m->id }}" @selected(old('manager_id', $user->manager_id) == $m->id)>{{ $m->name }}</option>@endforeach
                    </select>
                    @error('manager_id')<span class="error">{{ $message }}</span>@enderror
                </label>
            </div>
        </section>

        <div class="grid" style="gap:14px;align-content:start">
            <section class="panel">
                <h2>Roles</h2>
                <p class="note" style="margin-top:0">Roles decide what they can see and approve. Most people need one.</p>
                <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:8px">
                    @php $current = old('roles', $user->exists ? $user->getRoleNames()->all() : ['Staff']); @endphp
                    @foreach ($roles as $role)
                        <label class="check"><input type="checkbox" name="roles[]" value="{{ $role }}" @checked(in_array($role, $current, true))> {{ $role }}</label>
                    @endforeach
                </div>
                @error('roles')<p class="error">{{ $message }}</p>@enderror
            </section>
            <section class="box grid" style="gap:14px">
                <h2>Sign-in</h2>
                <x-field name="password" label="{{ $user->exists ? 'Set a new password' : 'Password' }}" type="password" autocomplete="new-password"
                    hint="{{ $user->exists ? 'Leave empty to keep their current password.' : 'Leave empty and I\'ll make a temporary one for you to pass on.' }}" />
                <label class="check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active))> Can sign in</label>
                @error('is_active')<span class="error">{{ $message }}</span>@enderror
            </section>
            <div class="row"><button class="btn" type="submit">{{ $user->exists ? 'Save changes' : 'Add user' }}</button></div>
        </div>
    </form>
</x-app-layout>
