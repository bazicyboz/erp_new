<x-app-layout title="Departments">
    <div class="top">
        <div><h1>Departments</h1><div class="note">The manager approves leave, timesheets and expenses for their team.</div></div>
    </div>
    <section class="box scroll" style="margin-bottom:14px">
        <table>
            <thead><tr><th>Department</th><th>Code</th><th>Manager</th><th class="n">People</th><th></th></tr></thead>
            <tbody>
            @forelse ($departments as $d)
                @can('users.manage')
                    <tr>
                        <td colspan="5" style="padding:6px 0">
                            <form method="POST" action="{{ route('admin.departments.update', $d) }}" class="row" style="flex-wrap:nowrap">
                                @csrf @method('PUT')
                                <input type="text" name="name" value="{{ $d->name }}" aria-label="Name" style="flex:2">
                                <input type="text" name="code" value="{{ $d->code }}" aria-label="Code" style="flex:0 0 90px">
                                <select name="manager_id" aria-label="Manager" style="flex:2">
                                    <option value="">No manager</option>
                                    @foreach ($managers as $m)<option value="{{ $m->id }}" @selected($d->manager_id == $m->id)>{{ $m->name }}</option>@endforeach
                                </select>
                                <span class="tag" style="flex:none">{{ $d->users_count }}</span>
                                <button class="btn small ghost" type="submit">Save</button>
                                <button class="btn small danger" type="submit" form="del-{{ $d->id }}">Remove</button>
                            </form>
                            <form id="del-{{ $d->id }}" method="POST" action="{{ route('admin.departments.destroy', $d) }}" onsubmit="return confirm('Remove this department?')">@csrf @method('DELETE')</form>
                        </td>
                    </tr>
                @else
                    <tr><td>{{ $d->name }}</td><td>{{ $d->code }}</td><td>{{ $d->manager?->name ?? '—' }}</td><td class="n">{{ $d->users_count }}</td><td></td></tr>
                @endcan
            @empty
                <tr><td colspan="5" class="note">No departments yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
    @can('users.manage')
        <section class="panel">
            <h2>Add a department</h2>
            <form method="POST" action="{{ route('admin.departments.store') }}" class="row">
                @csrf
                <input type="text" name="name" placeholder="Name, e.g. Delivery" aria-label="Name" required style="flex:2 1 200px">
                <input type="text" name="code" placeholder="Code" aria-label="Code" style="flex:0 1 110px">
                <select name="manager_id" aria-label="Manager" style="flex:1 1 180px">
                    <option value="">No manager</option>
                    @foreach ($managers as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach
                </select>
                <button class="btn" type="submit">Add</button>
            </form>
            @if ($errors->any() && ! $errors->has('department'))<p class="error">{{ $errors->first() }}</p>@endif
        </section>
    @endcan
</x-app-layout>
