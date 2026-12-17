<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('erp:make-admin {email} {name}')]
#[Description('Create (or reset) a Director login. Prints a one-time password to change after first sign-in.')]
class MakeAdmin extends Command
{
    public function handle(): int
    {
        $this->callSilent('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]);

        $password = Str::password(16, symbols: false);
        $user = User::updateOrCreate(
            ['email' => strtolower($this->argument('email'))],
            ['name' => $this->argument('name'), 'password' => $password, 'is_active' => true],
        );
        $user->syncRoles(['Director']);

        $this->info("Director login ready for {$user->email}");
        $this->line("Temporary password: {$password}");
        $this->line('Sign in and change it under My account.');

        return self::SUCCESS;
    }
}
