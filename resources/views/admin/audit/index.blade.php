<x-app-layout title="Audit log">
    <div class="top">
        <div><h1>Audit log</h1><div class="note">Every change to users, roles, departments and settings. Entries can't be edited.</div></div>
    </div>
    <form method="GET" class="panel row" style="margin-bottom:14px">
        <select name="user" aria-label="Person" style="flex:1 1 180px">
            <option value="">Everyone</option>
            @foreach ($users as $u)<option value="{{ $u->id }}" @selected(request('user') == $u->id)>{{ $u->name }}</option>@endforeach
        </select>
        <select name="type" aria-label="Kind" style="flex:1 1 160px">
            <option value="">All kinds</option>
            @foreach ($types as $t)<option @selected(request('type') === $t)>{{ $t }}</option>@endforeach
        </select>
        <button class="btn ghost" type="submit">Filter</button>
    </form>
    <section class="box scroll">
        <table>
            <thead><tr><th>When</th><th>Who</th><th>What</th><th>Changes</th></tr></thead>
            <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td class="note" style="white-space:nowrap">{{ $log->created_at->timezone('Asia/Dubai')->format('j M Y, H:i') }}</td>
                    <td>{{ $log->user?->name ?? 'System' }}</td>
                    <td>{{ $log->description }}</td>
                    <td class="note" style="font-size:13px">
                        @foreach (($log->new_values ?? []) as $field => $value)
                            @continue(in_array($field, ['id', 'updated_at']))
                            <div><b>{{ Str::headline($field) }}</b>:
                                @if (isset($log->old_values[$field])){{ is_array($log->old_values[$field]) ? implode(', ', $log->old_values[$field]) : $log->old_values[$field] }} → @endif
                                {{ is_array($value) ? implode(', ', $value) : (is_bool($value) ? ($value ? 'yes' : 'no') : $value) }}</div>
                        @endforeach
                        @if (! $log->new_values && $log->old_values)
                            @foreach ($log->old_values as $field => $value)
                                <div><b>{{ Str::headline($field) }}</b>: {{ is_array($value) ? implode(', ', $value) : $value }}</div>
                            @endforeach
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="note">No changes logged yet.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div style="margin-top:12px">{{ $logs->links() }}</div>
    </section>
</x-app-layout>
