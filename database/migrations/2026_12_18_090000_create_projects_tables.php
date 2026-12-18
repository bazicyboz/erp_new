<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What an hour of someone's time costs the company, for project profit. Fils per hour.
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('hourly_cost')->nullable()->after('job_title');
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('active');
            $table->string('billing_type', 20)->default('time')->comment('time, fixed or internal');
            $table->unsignedBigInteger('hourly_rate')->default(0)->comment('Fils per hour billed for time projects');
            $table->unsignedBigInteger('contract_value')->default(0)->comment('Fils, for fixed price projects');
            $table->decimal('budget_hours', 10, 2)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->foreignId('income_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('project_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('hourly_rate')->nullable()->comment('Fils per hour, overrides the project rate');
            $table->timestamps();
            $table->unique(['project_id', 'user_id']);
        });

        Schema::create('project_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->boolean('is_billable')->default(true);
            $table->decimal('estimate_hours', 10, 2)->nullable();
            $table->boolean('is_open')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('timesheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('week_start')->comment('Monday of the week');
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('total_minutes')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'week_start']);
            $table->index('status');
        });

        Schema::create('timesheet_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('timesheet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_task_id')->nullable()->constrained()->nullOnDelete();
            $table->date('work_date');
            $table->unsignedSmallInteger('minutes');
            $table->boolean('is_billable')->default(true);
            $table->string('note', 255)->nullable();
            $table->foreignId('sales_document_id')->nullable()->constrained()->nullOnDelete()->comment('Invoice these hours were billed on');
            $table->timestamps();
            $table->index(['project_id', 'work_date']);
        });

        Schema::table('sales_documents', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales_documents', fn (Blueprint $table) => $table->dropConstrainedForeignId('project_id'));
        Schema::dropIfExists('timesheet_entries');
        Schema::dropIfExists('timesheets');
        Schema::dropIfExists('project_tasks');
        Schema::dropIfExists('project_members');
        Schema::dropIfExists('projects');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('hourly_cost'));
    }
};
