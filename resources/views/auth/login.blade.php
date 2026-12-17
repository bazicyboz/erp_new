<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · {{ \App\Models\Company::current()->name }}</title>
    @vite(['resources/css/app.css'])
</head>
<body>
<div class="auth">
    <div class="brand">
        <div class="logo"><i></i>{{ \App\Models\Company::current()->name }}</div>
        <div>
            <h1 style="font-size:40px;max-width:12ch">Projects, money and people in one place.</h1>
            <p class="note" style="color:#9aa4ad;margin-top:14px;max-width:44ch">Timesheets, invoices with UAE VAT, purchases, expenses, leave and payroll with WPS.</p>
        </div>
        <div class="note" style="color:#7d8790">Company ERP</div>
    </div>
    <div class="form">
        <div>
            <h1>Sign in</h1>
            <p class="note" style="margin:6px 0 22px">Use your work email. Ask HR if you don't have a login yet.</p>
            <form method="POST" action="{{ route('login') }}" class="grid" style="gap:14px">
                @csrf
                <x-field name="email" label="Work email" type="email" autocomplete="username" required autofocus />
                <x-field name="password" label="Password" type="password" autocomplete="current-password" required />
                <label class="check"><input type="checkbox" name="remember" value="1"> Keep me signed in on this device</label>
                <button class="btn" type="submit" style="justify-content:center">Sign in</button>
            </form>
        </div>
    </div>
</div>
</body>
</html>
