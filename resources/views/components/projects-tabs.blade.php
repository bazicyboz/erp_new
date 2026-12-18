@php
    $tabs = [
        ['projects.index', 'Projects', ['projects.index', 'projects.show', 'projects.create', 'projects.edit', 'projects.bill'], 'projects.view'],
        ['projects.timesheet', 'My timesheet', ['projects.timesheet'], 'timesheets.submit'],
        ['projects.approvals', 'Approvals', ['projects.approvals', 'projects.timesheets.show'], 'timesheets.approve'],
        ['projects.hours', 'Hours report', ['projects.hours'], 'projects.view'],
    ];
    $waiting = auth()->user()->can('timesheets.approve') ? \App\Models\Timesheet::where('status', 'submitted')->where('user_id', '!=', auth()->id())->count() : 0;
@endphp
<nav class="tabs" aria-label="Projects">
    @foreach ($tabs as [$route, $label, $patterns, $permission])
        @can($permission)
            @php($on = request()->routeIs(...$patterns))
            <a href="{{ route($route) }}" class="{{ $on ? 'on' : '' }}" @if ($on) aria-current="page" @endif>{{ $label }}@if ($route === 'projects.approvals' && $waiting) <span class="tag dark">{{ $waiting }}</span>@endif</a>
        @endcan
    @endforeach
</nav>
