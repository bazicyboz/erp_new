<x-app-layout title="Dashboard">
    @php
        $hour = (int) now($company->timezone)->format('G');
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
        $done = collect($setup)->where('done', true)->count();
    @endphp
    <div class="top">
        <div>
            <h1>{{ $greeting }}, {{ strtok(auth()->user()->name, ' ') }}</h1>
            <div class="note">{{ now($company->timezone)->format('l j F Y') }} · {{ $company->name }}</div>
        </div>
    </div>

    <div class="grid g4" style="margin-bottom:14px">
        @foreach ($kpis as $kpi)
            <div class="box kpi">
                <div class="l">{{ $kpi['label'] }}</div>
                <div class="big">{{ number_format($kpi['value']) }}</div>
                <div class="d">{{ $kpi['note'] }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid g2" style="margin-bottom:14px">
        <section class="panel">
            <div class="row" style="justify-content:space-between">
                <h2>Finish setting up</h2>
                <span class="tag {{ $done === count($setup) ? 'ok' : '' }}">{{ $done }} of {{ count($setup) }} done</span>
            </div>
            <div class="prog" style="margin-bottom:10px"><i style="width:{{ round($done / count($setup) * 100) }}%"></i></div>
            <ul class="list">
                @foreach ($setup as $item)
                    <li>
                        <span>{{ $item['label'] }}</span>
                        @if ($item['done'])
                            <span class="tag ok">Done</span>
                        @elseif (auth()->user()->can($item['can']))
                            <a class="btn small ghost" href="{{ route($item['route']) }}">Open</a>
                        @else
                            <span class="tag">Waiting</span>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($missing = $company->missingSetup())
                <p class="note" style="margin:10px 0 0">Still missing in company settings: {{ implode(', ', $missing) }}.</p>
            @endif
        </section>

        <section class="box">
            <h2>Build plan</h2>
            <ul class="list">
                <li><span><b>Phase 1</b> · Core: logins, roles, company setup</span><span class="tag ok">Ready</span></li>
                @php($next = $modules->first(fn ($m) => ! isset($m['route'])))
                @foreach ($modules as $key => $module)
                    @php($state = isset($module['route']) ? 'Ready' : ($module === $next ? 'Next' : 'Planned'))
                    <li>
                        <span><b>Phase {{ $module['phase'] }}</b> · <a href="{{ isset($module['route']) ? route($module['route']) : route('modules.show', $key) }}">{{ $module['label'] }}</a></span>
                        <span class="tag {{ ['Ready' => 'ok', 'Next' => 'red', 'Planned' => ''][$state] }}">{{ $state }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    @can('audit.view')
        <section class="box">
            <div class="row" style="justify-content:space-between">
                <h2>Recent changes</h2>
                <a class="note" href="{{ route('admin.audit.index') }}">See all</a>
            </div>
            <div class="scroll">
                <table>
                    <thead><tr><th>When</th><th>Who</th><th>What</th></tr></thead>
                    <tbody>
                    @forelse ($activity as $log)
                        <tr>
                            <td class="note">{{ $log->created_at->timezone($company->timezone)->diffForHumans() }}</td>
                            <td>{{ $log->user?->name ?? 'System' }}</td>
                            <td>{{ $log->description }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="note">Nothing yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endcan
</x-app-layout>
