<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Production-safe: roles, permissions, company record, numbering, chart of accounts and VAT codes. No users. */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            CompanySeeder::class,
            ChartOfAccountsSeeder::class,
        ]);
    }
}
