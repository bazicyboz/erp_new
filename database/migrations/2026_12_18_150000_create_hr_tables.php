<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The HR side of a person. Name, email, job title, department and manager stay on the user.
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained();
            $table->string('nationality', 60)->nullable();
            $table->date('joining_date');
            $table->date('probation_end_date')->nullable();
            $table->date('contract_end_date')->nullable();
            $table->date('visa_expiry')->nullable();
            $table->date('emirates_id_expiry')->nullable();
            $table->date('passport_expiry')->nullable();
            $table->string('payment_method', 10)->default('wps')->comment('wps, bank, cash');
            $table->string('person_code', 14)->nullable()->comment('MOHRE personal number, 14 digits, for the WPS file');
            $table->string('bank_routing_code', 9)->nullable()->comment('Routing code of the employee\'s bank or exchange');
            $table->string('iban', 23)->nullable();
            $table->bigInteger('basic_salary')->default(0)->comment('Fils a month');
            $table->bigInteger('housing_allowance')->default(0);
            $table->bigInteger('transport_allowance')->default(0);
            $table->bigInteger('other_allowance')->default(0);
            $table->unsignedTinyInteger('annual_leave_days')->default(30);
            $table->date('leave_balance_as_of')->nullable()->comment('When the opening balance was counted');
            $table->decimal('leave_opening_balance', 5, 1)->default(0);
            $table->string('status', 10)->default('active')->comment('active, left');
            $table->date('leaving_date')->nullable();
            $table->string('leaving_reason', 20)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20)->comment('annual, sick, unpaid, parental, bereavement, other');
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('days', 5, 1);
            $table->string('reason', 255)->nullable();
            $table->string('status', 12)->default('pending')->comment('pending, approved, rejected, cancelled');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'status']);
            $table->index(['start_date', 'end_date']);
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->nullable()->unique()->comment('Given on approval');
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->date('pay_date');
            $table->string('status', 10)->default('draft')->comment('draft, approved, paid');
            $table->bigInteger('gross_total')->default(0);
            $table->bigInteger('deductions_total')->default(0);
            $table->bigInteger('net_total')->default(0);
            $table->bigInteger('gratuity_accrual')->default(0);
            $table->string('notes', 255)->nullable();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained();
            $table->date('paid_on')->nullable();
            $table->foreignId('payment_account_id')->nullable()->constrained('accounts');
            $table->foreignId('payment_entry_id')->nullable()->constrained('journal_entries');
            $table->timestamps();
            $table->unique(['year', 'month']);
        });

        Schema::create('payroll_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained();
            $table->unsignedTinyInteger('days_paid')->comment('Out of 30; less for joiners and leavers');
            $table->bigInteger('basic')->default(0);
            $table->bigInteger('housing')->default(0);
            $table->bigInteger('transport')->default(0);
            $table->bigInteger('other_allowance')->default(0);
            $table->bigInteger('other_earnings')->default(0);
            $table->string('other_earnings_note', 150)->nullable();
            $table->bigInteger('gratuity')->default(0);
            $table->decimal('leave_encashment_days', 5, 1)->default(0);
            $table->bigInteger('leave_encashment')->default(0);
            $table->unsignedTinyInteger('unpaid_days')->default(0);
            $table->bigInteger('unpaid_deduction')->default(0);
            $table->bigInteger('advance_recovery')->default(0);
            $table->bigInteger('other_deductions')->default(0);
            $table->string('deductions_note', 150)->nullable();
            $table->bigInteger('gross')->default(0);
            $table->bigInteger('deductions')->default(0);
            $table->bigInteger('net')->default(0);
            $table->string('payment_method', 10)->default('wps');
            $table->string('person_code', 14)->nullable();
            $table->string('bank_routing_code', 9)->nullable();
            $table->string('iban', 23)->nullable();
            $table->timestamps();
            $table->unique(['payroll_run_id', 'employee_id']);
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->string('leave_day_basis', 10)->default('calendar')->comment('calendar or working: how annual leave days are counted');
        });

        // Existing books: mark the payroll accounts so the app can find them, and add any that are missing.
        if (DB::table('accounts')->exists()) {
            foreach ([
                ['1150', 'Employee advances', 'asset', 'employee_advances'],
                ['2110', 'Salaries payable', 'liability', 'salaries_payable'],
                ['2300', 'End-of-service gratuity provision', 'liability', 'gratuity_provision'],
                ['6010', 'Salaries', 'expense', 'salary_expense'],
                ['6020', 'Housing and transport allowances', 'expense', 'allowance_expense'],
                ['6030', 'Gratuity expense', 'expense', 'gratuity_expense'],
            ] as [$code, $name, $type, $subtype]) {
                if (DB::table('accounts')->where('subtype', $subtype)->exists()) {
                    continue;
                }
                $existing = DB::table('accounts')->where('code', $code)->first();
                if ($existing && $existing->type === $type && $existing->subtype === null) {
                    DB::table('accounts')->where('id', $existing->id)->update(['subtype' => $subtype, 'updated_at' => now()]);

                    continue;
                }
                $newCode = $existing ? $code.'9' : $code;
                DB::table('accounts')->insert([
                    'code' => $newCode, 'name' => $name, 'type' => $type, 'subtype' => $subtype,
                    'is_system' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('leave_day_basis'));
        Schema::dropIfExists('payroll_lines');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('employees');
    }
};
