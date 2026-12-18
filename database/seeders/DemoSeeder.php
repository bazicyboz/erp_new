<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Sample data for local testing and screenshots only. Never run on the live server. */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DatabaseSeeder::class);

        Company::current()->update([
            'name' => 'Example Tech',
            'legal_name' => 'Example Technology LLC',
            'emirate' => 'Dubai',
            'address' => 'Office 1204, Business Bay',
            'po_box' => '12345',
            'email' => 'accounts@example.com',
        ]);

        $people = [
            ['Admin User', 'admin@example.com', 'Director', 'Management', 'Managing Director'],
            ['Sara Haddad', 'sara@example.com', 'Finance', 'Finance', 'Finance Manager'],
            ['Omar Khalil', 'omar@example.com', 'HR', 'People', 'HR Officer'],
            ['Priya Nair', 'priya@example.com', 'Project Lead', 'Delivery', 'Delivery Lead'],
            ['James Carter', 'james@example.com', 'Sales', 'Sales', 'Account Manager'],
            ['Lina Mansour', 'lina@example.com', 'Staff', 'Delivery', 'Software Engineer'],
            ['Arjun Menon', 'arjun@example.com', 'Staff', 'Delivery', 'Software Engineer'],
            ['Fatima Saeed', 'fatima@example.com', 'Staff', 'Delivery', 'QA Engineer'],
        ];

        $n = 1;
        foreach ($people as [$name, $email, $role, $dept, $title]) {
            $department = Department::firstOrCreate(['name' => $dept], ['code' => strtoupper(substr($dept, 0, 3))]);
            $user = User::updateOrCreate(['email' => $email], [
                'name' => $name,
                'password' => 'password',
                'employee_code' => sprintf('EMP-%04d', $n++),
                'job_title' => $title,
                'department_id' => $department->id,
                'is_active' => true,
            ]);
            $user->syncRoles([$role]);
        }

        Department::where('name', 'Delivery')->update(['manager_id' => User::where('email', 'priya@example.com')->value('id')]);
        Department::where('name', 'Finance')->update(['manager_id' => User::where('email', 'sara@example.com')->value('id')]);
        User::where('email', 'arjun@example.com')->update(['is_active' => false]);

        Company::current()->update([
            'vat_registered' => true, 'trn' => '100123456700003', 'phone' => '+971 4 000 0000',
            'invoice_bank_details' => "Example Bank PJSC, Business Bay branch\nAccount name: Example Technology LLC\nIBAN: AE00 0000 0000 0000 0000 000 (sample)",
            'invoice_terms' => 'Please quote the invoice number with your payment. Late payments may pause ongoing work.',
        ]);
        $this->call(DemoAccountingSeeder::class);
        $this->call(DemoProjectsSeeder::class);
        $this->call(DemoPurchasesSeeder::class);
        $this->call(DemoHrSeeder::class);
    }
}
