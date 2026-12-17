<x-app-layout :title="$module['label']">
    <div class="top">
        <div>
            <h1>{{ $module['label'] }}</h1>
            <div class="note">Planned for build phase {{ $module['phase'] }}</div>
        </div>
        <span class="tag">Not built yet</span>
    </div>
    <div class="grid g2">
        <section class="box">
            <h2>What this module will do</h2>
            <p style="margin:0">{{ $module['summary'] }}</p>
        </section>
        <section class="panel">
            <h2>Already in place for it</h2>
            <ul class="list">
                <li><span>Roles and permissions for this area</span><a class="btn small ghost" href="{{ route('admin.roles.index') }}">View</a></li>
                <li><span>Departments and managers for approvals</span><a class="btn small ghost" href="{{ route('admin.departments.index') }}">View</a></li>
                <li><span>Document numbering</span><a class="btn small ghost" href="{{ route('admin.series.index') }}">View</a></li>
            </ul>
        </section>
    </div>
</x-app-layout>
