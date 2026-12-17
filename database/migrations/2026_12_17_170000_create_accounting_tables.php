<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('type', 20)->comment('asset, liability, equity, income, expense');
            $table->string('subtype', 30)->nullable()->comment('bank, cash, receivable, payable, vat_input, vat_output, cost_of_sales, retained_earnings ...');
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false)->comment('Used by the app itself; cannot be switched off');
            $table->timestamps();
            $table->index(['type', 'code']);
        });

        Schema::create('tax_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();
            $table->string('name', 80);
            $table->string('direction', 10)->comment('sales or purchase');
            $table->string('kind', 20)->comment('standard, zero, exempt, out_of_scope, reverse_charge');
            $table->unsignedSmallInteger('rate_bp')->default(0)->comment('Rate in basis points, 500 = 5%');
            $table->foreignId('output_account_id')->nullable()->constrained('accounts');
            $table->foreignId('input_account_id')->nullable()->constrained('accounts');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->nullable()->unique()->comment('Given when posted');
            $table->date('entry_date');
            $table->string('reference', 60)->nullable();
            $table->string('memo')->nullable();
            $table->string('status', 12)->default('draft')->comment('draft, posted, reversed');
            $table->nullableMorphs('source');
            $table->foreignId('reversal_of_id')->nullable()->constrained('journal_entries');
            $table->foreignId('reversed_by_id')->nullable()->constrained('journal_entries');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'entry_date']);
        });

        // Amounts are whole fils (1 AED = 100 fils), never floats.
        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->foreignId('account_id')->constrained();
            $table->string('description')->nullable();
            $table->unsignedBigInteger('debit')->default(0);
            $table->unsignedBigInteger('credit')->default(0);
            $table->foreignId('tax_code_id')->nullable()->constrained();
            $table->unsignedBigInteger('tax_amount')->default(0)->comment('VAT on this line, same side as the line');
            $table->string('emirate', 30)->nullable()->comment('Place of supply, for VAT return box 1');
            $table->foreignId('tax_for_line_id')->nullable()->constrained('journal_lines')->cascadeOnDelete()->comment('Set on VAT lines the app adds');
            $table->timestamps();
            $table->index(['account_id', 'journal_entry_id']);
        });

        Schema::create('vat_returns', function (Blueprint $table) {
            $table->id();
            $table->date('period_start');
            $table->date('period_end');
            $table->json('figures');
            $table->bigInteger('net_vat_due')->comment('Fils; negative means a refund is due');
            $table->foreignId('filed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('filed_at');
            $table->timestamps();
            $table->unique(['period_start', 'period_end']);
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->date('books_locked_until')->nullable()->after('timezone')->comment('No posting on or before this date');
        });
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('books_locked_until'));
        Schema::dropIfExists('vat_returns');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('tax_codes');
        Schema::dropIfExists('accounts');
    }
};
