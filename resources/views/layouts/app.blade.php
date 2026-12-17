<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Dashboard' }} · {{ $companyName }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<div class="app">
    <nav class="side" aria-label="Main">
        <a class="logo" href="{{ route('dashboard') }}"><i></i>{{ $companyName }}</a>

        <a class="nav {{ request()->routeIs('dashboard') ? 'on' : '' }}" href="{{ route('dashboard') }}">Dashboard</a>
        @foreach (config('erp.modules') as $key => $module)
            @if (isset($module['route']))
                <a class="nav {{ request()->is($key, $key.'/*') ? 'on' : '' }}" href="{{ route($module['route']) }}">
                    <span>{{ $module['label'] }}</span>
                </a>
            @else
                <a class="nav {{ request()->is('modules/'.$key) ? 'on' : '' }}" href="{{ route('modules.show', $key) }}">
                    <span>{{ $module['label'] }}</span><span class="soon">Phase {{ $module['phase'] }}</span>
                </a>
            @endif
        @endforeach

        @canany(['users.view', 'roles.view', 'company.view', 'audit.view'])
            <div class="group">Admin</div>
            @can('users.view')
                <a class="nav {{ request()->routeIs('admin.users.*') ? 'on' : '' }}" href="{{ route('admin.users.index') }}">Users</a>
                <a class="nav {{ request()->routeIs('admin.departments.*') ? 'on' : '' }}" href="{{ route('admin.departments.index') }}">Departments</a>
            @endcan
            @can('roles.view')
                <a class="nav {{ request()->routeIs('admin.roles.*') ? 'on' : '' }}" href="{{ route('admin.roles.index') }}">Roles &amp; permissions</a>
            @endcan
            @can('company.view')
                <a class="nav {{ request()->routeIs('admin.company.*') ? 'on' : '' }}" href="{{ route('admin.company.edit') }}">Company settings</a>
                <a class="nav {{ request()->routeIs('admin.series.*') ? 'on' : '' }}" href="{{ route('admin.series.index') }}">Document numbering</a>
            @endcan
            @can('audit.view')
                <a class="nav {{ request()->routeIs('admin.audit.*') ? 'on' : '' }}" href="{{ route('admin.audit.index') }}">Audit log</a>
            @endcan
        @endcanany

        <div class="user">
            <div>Signed in as <b>{{ auth()->user()->name }}</b></div>
            <div>Role: {{ auth()->user()->roleLabel() }}</div>
            <div class="row">
                <a href="{{ route('profile.edit') }}">My account</a>
                <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Sign out</button></form>
            </div>
        </div>
    </nav>

    <main class="content">
        @if (session('status'))
            <div class="flash" role="status">{{ session('status') }}</div>
        @endif
        @foreach (['role', 'department', 'entry'] as $key)
            @error($key)<div class="flash bad" role="alert">{{ $message }}</div>@enderror
        @endforeach
        {{ $slot }}
    </main>
</div>
</body>
</html>
