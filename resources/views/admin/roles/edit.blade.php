<x-app-layout :title="'Role: '.$role->name">
    <div class="top">
        <div><h1>{{ $role->name }}</h1><div class="note">Tick what people with this role can do.</div></div>
        <a class="btn ghost" href="{{ route('admin.roles.index') }}">Back to roles</a>
    </div>
    <form method="POST" action="{{ route('admin.roles.update', $role) }}">
        @csrf @method('PUT')
        <div class="grid g3">
            @foreach ($groups as $group => $permissions)
                <section class="box">
                    <h2>{{ $group }}</h2>
                    <div class="grid" style="gap:10px">
                        @foreach ($permissions as $name => $label)
                            <label class="check"><input type="checkbox" name="permissions[]" value="{{ $name }}" @checked($role->permissions->contains('name', $name)) @disabled($locked)> {{ $label }}</label>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
        <div class="row" style="margin-top:14px">
            @unless ($locked)<button class="btn" type="submit">Save role</button>@endunless
        </div>
    </form>
    @unless (array_key_exists($role->name, config('erp.roles')))
        <form method="POST" action="{{ route('admin.roles.destroy', $role) }}" style="margin-top:10px" onsubmit="return confirm('Remove this role?')">
            @csrf @method('DELETE')
            <button class="btn danger small" type="submit">Remove this role</button>
        </form>
    @endunless
</x-app-layout>
