<x-app-layout title="Holidays">
    <div class="top">
        <div><h1>Public holidays</h1><div class="note">{{ $basis === 'working' ? 'Leave skips these days and weekends.' : 'Leave counts calendar days, so these are listed for planning only. Company settings can switch to working days.' }} Islamic holiday dates depend on the moon, so check them when the government announces them.</div></div>
    </div>
    <x-hr-tabs />

    <div class="grid g2" style="align-items:start">
        <section class="box scroll">
            <table>
                <thead><tr><th>Date</th><th>Holiday</th><th></th></tr></thead>
                <tbody>
                @forelse ($holidays as $h)
                    <tr class="{{ $h->date->lt($today) ? 'muted-row' : '' }}">
                        <td class="nw">{{ $h->date->format('D j M Y') }}</td><td>{{ $h->name }}</td>
                        <td>@can('hr.manage')<form method="POST" action="{{ route('hr.holidays.destroy', $h) }}">@csrf @method('DELETE')<button class="btn small ghost" type="submit">Remove</button></form>@endcan</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="note">No holidays added for this year yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
        @can('hr.manage')
            <form method="POST" action="{{ route('hr.holidays.store') }}" class="box grid" style="gap:12px">
                @csrf
                <h2 style="margin:0">Add a holiday</h2>
                <x-field name="date" label="Date" type="date" required />
                <x-field name="name" label="Name" placeholder="Eid Al Fitr" required />
                <div><button class="btn" type="submit">Add</button></div>
            </form>
        @endcan
    </div>
</x-app-layout>
