<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row: the company this ERP runs for.
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('trn', 15)->nullable()->comment('UAE VAT Tax Registration Number, 15 digits');
            $table->string('emirate', 30)->nullable();
            $table->string('address')->nullable();
            $table->string('po_box', 20)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->string('base_currency', 3)->default('AED');
            $table->unsignedTinyInteger('fiscal_year_start_month')->default(1);
            $table->boolean('vat_registered')->default(true);
            $table->string('vat_return_period', 10)->default('quarterly');
            $table->string('mohre_employer_id', 13)->nullable()->comment('MOHRE establishment ID used in WPS files');
            $table->string('wps_bank_routing_code', 9)->nullable()->comment('Routing code of the bank or exchange that runs WPS');
            $table->string('timezone', 40)->default('Asia/Dubai');
            $table->timestamps();
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('code', 20)->nullable()->unique();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('employee_code', 20)->nullable()->unique()->after('id');
            $table->string('job_title', 100)->nullable()->after('email');
            $table->string('phone', 30)->nullable()->after('job_title');
            $table->foreignId('department_id')->nullable()->after('phone')->constrained()->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->after('department_id')->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true)->after('manager_id');
            $table->timestamp('last_login_at')->nullable()->after('is_active');
        });

        // Document numbering, e.g. INV-2027-00001.
        Schema::create('number_series', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 40)->unique();
            $table->string('label', 60);
            $table->string('prefix', 20);
            $table->boolean('include_year')->default(true);
            $table->unsignedInteger('next_number')->default(1);
            $table->unsignedTinyInteger('padding')->default(5);
            $table->timestamps();
        });

        // Who changed what, and when.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 40);
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->string('description')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['auditable_type', 'auditable_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('number_series');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('manager_id');
            $table->dropConstrainedForeignId('department_id');
            $table->dropColumn(['employee_code', 'job_title', 'phone', 'is_active', 'last_login_at']);
        });
        Schema::dropIfExists('departments');
        Schema::dropIfExists('companies');
    }
};
