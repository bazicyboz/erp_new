<x-app-layout title="Roles & permissions">
    <div class="top">
        <div><h1>Roles &amp; permissions</h1><div class="note">What each role can see and do. {{ $protected }} always has everything.</div></div>
    </div>

    <div class="grid g3" style="margin-bottom:14px">
        @foreach ($roles as $role)
            <div class="box">
                <div class="row" style="justify-content:space-between">
                    <h2 style="margin:0">{{ $role->name }}</h2>
                    <span class="tag {{ $role->name === $protected ? 'dark' : '' }}">{{ $role->users_count }} {{ Str::plural('person', $role->users_count) }}</span>
                </div>
                <p class="note" style="margin:6px 0 12px">{{ $role->permissions->count() }} permissions</p>
                @can('roles.manage')
                    @if ($role->name !== $protected)
                        <a class="btn small ghost" href="{{ route('admin.roles.edit', $role) }}">Change</a>
                    @endif
                @endcan
            </div>
        @endforeach
    </div>

    <section class="box scroll">
        <h2>Who can do what</h2>
        <table class="matrix">
            <thead>
                <tr><th>Permission</th>@foreach ($roles as $role)<th class="c">{{ $role->name }}</th>@endforeach</tr>
            </thead>
            <tbody>
            @foreach ($groups as $group => $permissions)
                <tr><th colspan="{{ $roles->count() + 1 }}" style="padding-top:16px;color:var(--ink);font-size:13px">{{ $group }}</th></tr>
                @foreach ($permissions as $name => $label)
                    <tr>
                        <td>{{ $label }}</td>
                        @foreach ($roles as $role)
                            <td class="c">@if ($role->permissions->contains('name', $name))<span aria-label="Yes" style="color:var(--ok);font-weight:700">✓</span>@else<span class="note" aria-label="No">·</span>@endif</td>
                        @endforeach
                    </tr>
                @endforeach
            @endforeach
            </tbody>
        </table>
    </section>

    @can('roles.manage')
        <section class="panel" style="margin-top:14px">
            <h2>Add a role</h2>
            <form method="POST" action="{{ route('admin.roles.store') }}" class="row">
                @csrf
                <input type="text" name="name" placeholder="Role name, e.g. Office Manager" aria-label="Role name" required style="flex:2 1 220px">
                <select name="copy_from" aria-label="Start from" style="flex:1 1 180px">
                    <option value="">Start empty</option>
                    @foreach ($roles as $role)<option value="{{ $role->name }}">Copy {{ $role->name }}</option>@endforeach
                </select>
                <button class="btn" type="submit">Add role</button>
            </form>
            @error('name')<p class="error">{{ $message }}</p>@enderror
        </section>
    @endcan
</x-app-layout>
