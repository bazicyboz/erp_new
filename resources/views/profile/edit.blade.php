<x-app-layout title="My account">
    <div class="top"><div><h1>My account</h1><div class="note">{{ $user->email }} · {{ $user->roleLabel() }}</div></div></div>
    <div class="grid g2">
        <section class="box">
            <h2>Change password</h2>
            <form method="POST" action="{{ route('profile.password') }}" class="grid" style="gap:14px">
                @csrf @method('PUT')
                <x-field name="current_password" label="Current password" type="password" autocomplete="current-password" required />
                <x-field name="password" label="New password" type="password" autocomplete="new-password" hint="At least 10 characters, with upper and lower case letters and a number." required />
                <x-field name="password_confirmation" label="New password again" type="password" autocomplete="new-password" required />
                <div><button class="btn" type="submit">Change password</button></div>
            </form>
        </section>
        <section class="panel">
            <h2>Your details</h2>
            <ul class="list">
                <li><span>Name</span><span>{{ $user->name }}</span></li>
                <li><span>Job title</span><span>{{ $user->job_title ?? '—' }}</span></li>
                <li><span>Department</span><span>{{ $user->department?->name ?? '—' }}</span></li>
                <li><span>Employee code</span><span>{{ $user->employee_code ?? '—' }}</span></li>
            </ul>
            <p class="note" style="margin:10px 0 0">HR can change these for you.</p>
        </section>
    </div>
</x-app-layout>
