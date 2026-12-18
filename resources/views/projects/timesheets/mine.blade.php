@php
    [$label, $tone] = $sheet->statusLabel();
    $editable = $sheet->isEditable();
    $taskMap = $projects->mapWithKeys(fn ($p) => [$p->id => ['billable' => $p->isBillable(), 'tasks' => $p->tasks->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'billable' => $t->is_billable])->values()]]);
@endphp
<x-app-layout title="My timesheet">
    <div class="top">
        <div><h1>My timesheet</h1><div class="note">Week of {{ $week->format('j M') }} to {{ $week->copy()->addDays(6)->format('j M Y') }} · <span class="tag {{ $tone }}">{{ $label }}</span></div></div>
        <div class="row">
            <a class="btn ghost" href="{{ route('projects.timesheet', ['week' => $week->copy()->subWeek()->toDateString()]) }}">Previous week</a>
            @unless ($week->isSameDay(\App\Models\Timesheet::weekOf($today)))<a class="btn ghost" href="{{ route('projects.timesheet') }}">This week</a>@endunless
            <a class="btn ghost" href="{{ route('projects.timesheet', ['week' => $week->copy()->addWeek()->toDateString()]) }}">Next week</a>
        </div>
    </div>
    <x-projects-tabs />

    @if ($sheet->status === 'rejected' && $sheet->review_note)
        <div class="warn"><b>Sent back by {{ $sheet->reviewer?->name ?? 'your approver' }}:</b> {{ $sheet->review_note }}</div>
    @endif
    @if ($errors->any())
        <div class="flash bad">{{ $errors->first() }}</div>
    @endif

    @if ($editable)
        <form method="POST" action="{{ route('projects.timesheet.save') }}">
            @csrf @method('PUT')
            <input type="hidden" name="week" value="{{ $week->toDateString() }}">
            <section class="box scroll">
                <table class="lines matrix" id="sheet">
                    <thead><tr><th>Project</th><th>Task</th><th>Note</th>
                        @foreach ($days as $d)<th class="c n {{ $d->isSameDay($today) ? 'up' : '' }}">{{ $d->format('D') }}<div class="note">{{ $d->format('j M') }}</div></th>@endforeach
                        <th class="n">Total</th><th>Billed</th></tr></thead>
                    <tbody>
                    @foreach ($rows as $i => $row)
                        <tr>
                            <td><select style="width:200px" name="rows[{{ $i }}][project_id]" class="proj" aria-label="Project, row {{ $i + 1 }}">
                                <option value="">Pick a project</option>
                                @foreach ($projects as $p)<option value="{{ $p->id }}" @selected((string) $row['project_id'] === (string) $p->id)>{{ $p->code }} · {{ Str::limit($p->name, 28) }}</option>@endforeach
                            </select></td>
                            <td><select style="width:150px" name="rows[{{ $i }}][project_task_id]" class="task" data-value="{{ $row['project_task_id'] }}" aria-label="Task, row {{ $i + 1 }}"><option value="">General work</option>
                                @foreach ($projects->firstWhere('id', $row['project_id'])?->tasks ?? [] as $t)<option value="{{ $t->id }}" @selected((string) $row['project_task_id'] === (string) $t->id)>{{ $t->name }}</option>@endforeach
                            </select></td>
                            <td><input style="width:130px" name="rows[{{ $i }}][note]" value="{{ $row['note'] }}" maxlength="255" aria-label="Note, row {{ $i + 1 }}"></td>
                            @foreach ($days as $d => $day)
                                <td class="c"><input class="amt hrs" name="rows[{{ $i }}][days][{{ $d }}]" value="{{ $row['days'][$d] ?? '' }}" inputmode="decimal" maxlength="6" aria-label="{{ $day->format('l') }}, row {{ $i + 1 }}"></td>
                            @endforeach
                            <td class="n tot">{{ \App\Support\Hours::format(collect($row['days'])->sum(fn ($v) => \App\Support\Hours::parse($v) ?? 0), true) }}</td>
                            <td><label class="check"><input type="hidden" name="rows[{{ $i }}][is_billable]" value="0"><input type="checkbox" class="bill" name="rows[{{ $i }}][is_billable]" value="1" @checked($row['is_billable'])><span class="note">Yes</span></label></td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr class="sum"><td colspan="3">Total hours</td>@foreach ($days as $d => $day)<td class="n" data-day="{{ $d }}">{{ \App\Support\Hours::format(collect($rows)->sum(fn ($r) => \App\Support\Hours::parse($r['days'][$d] ?? null) ?? 0), true) }}</td>@endforeach<td class="n" id="grand">{{ \App\Support\Hours::format($sheet->total_minutes) ?: '0' }}</td><td></td></tr></tfoot>
                </table>
                <p class="note" style="margin-top:10px">Type hours like 7.5 or 7:30. A row with no hours is ignored. Save as often as you like, then send the week once it's complete.</p>
            </section>
            <div class="row" style="margin-top:14px">
                <button class="btn" type="submit" name="action" value="submit">Send for approval</button>
                <button class="btn ghost" type="submit" name="action" value="save">Save</button>
            </div>
        </form>
    @else
        <section class="box scroll">
            <table class="matrix">
                <thead><tr><th>Project</th><th>Task</th>@foreach ($days as $d)<th class="c n">{{ $d->format('D j') }}</th>@endforeach<th class="n">Total</th></tr></thead>
                <tbody>
                @foreach (array_slice($rows, 0, -1) as $row)
                    @continue(collect($row['days'])->filter()->isEmpty())
                    @php($p = $projects->firstWhere('id', $row['project_id']))
                    <tr><td>{{ $p?->name }}</td><td>{{ $p?->tasks->firstWhere('id', $row['project_task_id'])?->name ?? 'General work' }}</td>
                        @foreach ($row['days'] as $v)<td class="c n">{{ $v }}</td>@endforeach
                        <td class="n"><b>{{ \App\Support\Hours::format(collect($row['days'])->sum(fn ($v) => \App\Support\Hours::parse($v) ?? 0)) }}</b></td></tr>
                @endforeach
                <tr class="sum"><td colspan="9">Total hours</td><td class="n">{{ \App\Support\Hours::format($sheet->total_minutes) }}</td></tr>
                </tbody>
            </table>
            <div class="row" style="margin-top:14px">
                @if ($sheet->status === 'submitted')
                    <span class="note">Sent {{ $sheet->submitted_at?->format('j M, H:i') }}. Waiting for approval.</span>
                    <form method="POST" action="{{ route('projects.timesheets.recall', $sheet) }}">@csrf<button class="btn ghost" type="submit">Take it back to change it</button></form>
                @else
                    <span class="note">Approved by {{ $sheet->reviewer?->name }} on {{ $sheet->reviewed_at?->format('j M Y') }}.</span>
                @endif
            </div>
        </section>
    @endif

    @if ($history->isNotEmpty())
        <section class="panel" style="margin-top:14px;max-width:640px">
            <h2>Recent weeks</h2>
            <ul class="list">
                @foreach ($history as $h)
                    @php([$hl, $ht] = $h->statusLabel())
                    <li><a href="{{ route('projects.timesheet', ['week' => $h->week_start->toDateString()]) }}">{{ $h->weekLabel() }}</a><span>{{ \App\Support\Hours::format($h->total_minutes) ?: '0' }} h <span class="tag {{ $ht }}">{{ $hl }}</span></span></li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($editable)
    <script>
        (() => {
            const map = @json($taskMap);
            const table = document.getElementById('sheet');
            const parse = v => {
                v = (v || '').trim().replace(',', '.');
                if (!v) return 0;
                const m = v.match(/^(\d{1,2}):([0-5]\d)$/);
                if (m) return +m[1] * 60 + +m[2];
                return /^\d{0,2}(\.\d{1,2})?$/.test(v) ? Math.round(parseFloat(v) * 60) : NaN;
            };
            const fmt = m => isNaN(m) ? '?' : (m ? (Math.round(m / 60 * 100) / 100).toString() : '');
            const fillTasks = row => {
                const proj = row.querySelector('.proj'), task = row.querySelector('.task'), bill = row.querySelector('.bill');
                const want = task.value || task.dataset.value;
                task.length = 1;
                const info = map[proj.value];
                (info ? info.tasks : []).forEach(t => task.add(new Option(t.name, t.id, false, String(t.id) === String(want))));
                bill.disabled = info ? !info.billable : false;
                if (info && !info.billable) bill.checked = false;
            };
            const total = () => {
                const days = [0, 0, 0, 0, 0, 0, 0];
                let grand = 0;
                table.querySelectorAll('tbody tr').forEach(row => {
                    let sum = 0;
                    row.querySelectorAll('.hrs').forEach((inp, d) => {
                        const m = parse(inp.value);
                        inp.style.outline = isNaN(m) ? '2px solid var(--red)' : '';
                        if (!isNaN(m)) { sum += m; days[d] += m; }
                    });
                    row.querySelector('.tot').textContent = fmt(sum);
                    grand += sum;
                });
                days.forEach((m, d) => table.querySelector(`[data-day="${d}"]`).textContent = fmt(m));
                document.getElementById('grand').textContent = fmt(grand) || '0';
            };
            table.querySelectorAll('tbody tr').forEach(row => {
                fillTasks(row);
                row.querySelector('.proj').addEventListener('change', () => fillTasks(row));
                row.querySelector('.task').addEventListener('change', e => {
                    const info = map[row.querySelector('.proj').value];
                    const t = info && info.tasks.find(t => String(t.id) === e.target.value);
                    if (t && !t.billable) row.querySelector('.bill').checked = false;
                });
            });
            table.addEventListener('input', total);
            total();
        })();
    </script>
    @endif
</x-app-layout>
