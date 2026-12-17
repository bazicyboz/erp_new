<x-app-layout title="Users">
    <div class="top">
        <div><h1>Users</h1><div class="note">{{ $users->total() }} {{ Str::plural('person', $users->total()) }} with a login</div></div>
        @can('users.manage')<a class="btn" href="{{ route('admin.users.create') }}">Add user</a>@endcan
    </div>

    <form method="GET" class="panel row" style="margin-bottom:14px">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name, email or code" aria-label="Search" style="flex:2 1 220px">
        <select name="department" aria-label="Department" style="flex:1 1 150px">
            <option value="">All departments</option>
            @foreach ($departments as $d)<option value="{{ $d->id }}" @selected(request('department') == $d->id)>{{ $d->name }}</option>@endforeach
        </select>
        <select name="role" aria-label="Role" style="flex:1 1 150px">
            <option value="">All roles</option>
            @foreach ($roles as $r)<option @selected(request('role') === $r)>{{ $r }}</option>@endforeach
        </select>
        <select name="status" aria-label="Status" style="flex:1 1 130px">
            <option value="">Active and off</option>
            <option value="active" @selected(request('status') === 'active')>Active</option>
            <option value="off" @selected(request('status') === 'off')>Switched off</option>
        </select>
        <button class="btn ghost" type="submit">Filter</button>
    </form>

    <section class="box scroll">
        <table>
            <thead><tr><th>Name</th><th>Code</th><th>Department</th><th>Role</th><th>Last sign-in</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse ($users as $u)
                <tr class="{{ $u->is_active ? '' : 'muted-row' }}">
                    <td>
                        <div class="row" style="flex-wrap:nowrap">
                            <span class="avatar">{{ $u->initials() }}</span>
                            <span><b>{{ $u->name }}</b><br><span class="note">{{ $u->job_title ?? $u->email }}</span></span>
                        </div>
                    </td>
                    <td>{{ $u->employee_code ?? '—' }}</td>
                    <td>{{ $u->department?->name ?? '—' }}</td>
                    <td>@foreach ($u->roles as $r)<span class="tag {{ $r->name === 'Director' ? 'dark' : '' }}">{{ $r->name }}</span> @endforeach</td>
                    <td class="note">{{ $u->last_login_at?->diffForHumans() ?? 'Never' }}</td>
                    <td><span class="tag {{ $u->is_active ? 'ok' : '' }}">{{ $u->is_active ? 'Active' : 'Off' }}</span></td>
                    <td class="n">@can('users.manage')<a class="btn small ghost" href="{{ route('admin.users.edit', $u) }}">Edit</a>@endcan</td>
                </tr>
            @empty
                <tr><td colspan="7" class="note">No one matches that search.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:12px">{{ $users->links() }}</div>
    </section>
</x-app-layout>
