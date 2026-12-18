<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('legal_name', 150)->nullable()->comment('Name to print on tax invoices, if different');
            $table->string('trn', 15)->nullable()->comment('Customer VAT TRN, if registered');
            $table->string('contact_name', 100)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address')->nullable();
            $table->string('emirate', 30)->nullable()->comment('Place of supply for UAE customers');
            $table->string('country', 60)->default('United Arab Emirates');
            $table->unsignedSmallInteger('payment_terms_days')->default(30);
            $table->foreignId('default_tax_code_id')->nullable()->constrained('tax_codes');
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index('name');
        });

        // Quotations, invoices and credit notes share one table. Amounts are whole fils.
        Schema::create('sales_documents', function (Blueprint $table) {
            $table->id();
            $table->string('type', 12)->comment('quotation, invoice, credit_note');
            $table->string('number', 30)->nullable()->unique()->comment('Invoices and credit notes get one when issued');
            $table->foreignId('customer_id')->constrained();
            $table->string('status', 12)->default('draft')->comment('draft, issued, void; quotations: draft, sent, accepted, declined, invoiced');
            $table->date('issue_date');
            $table->date('supply_date')->nullable()->comment('Date of supply, when different from the issue date');
            $table->date('due_date')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('emirate', 30)->nullable()->comment('Place of supply for 5% sales');
            $table->string('reference', 60)->nullable()->comment('Customer PO or contract number');
            $table->text('notes')->nullable();
            $table->bigInteger('subtotal')->default(0);
            $table->bigInteger('vat_total')->default(0);
            $table->bigInteger('total')->default(0);
            $table->bigInteger('amount_paid')->default(0);
            $table->bigInteger('amount_credited')->default(0);
            $table->foreignId('related_id')->nullable()->constrained('sales_documents')->comment('Credit note: its invoice. Invoice: the quotation it came from');
            $table->foreignId('journal_entry_id')->nullable()->constrained();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 150)->nullable();
            $table->timestamps();
            $table->index(['type', 'status', 'issue_date']);
            $table->index(['customer_id', 'type']);
        });

        Schema::create('sales_document_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->string('description');
            $table->decimal('quantity', 12, 3)->default(1);
            $table->bigInteger('unit_price')->comment('Fils, before VAT. Negative for a discount line');
            $table->foreignId('account_id')->constrained()->comment('Income account');
            $table->foreignId('tax_code_id')->nullable()->constrained();
            $table->bigInteger('net');
            $table->bigInteger('vat')->default(0);
            $table->timestamps();
        });

        Schema::create('customer_payments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('customer_id')->constrained();
            $table->date('payment_date');
            $table->foreignId('account_id')->constrained()->comment('Bank or cash account the money went into');
            $table->bigInteger('amount');
            $table->string('method', 20)->default('bank_transfer');
            $table->string('reference', 60)->nullable();
            $table->string('notes')->nullable();
            $table->string('status', 12)->default('posted')->comment('posted, reversed');
            $table->foreignId('journal_entry_id')->nullable()->constrained();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['customer_id', 'payment_date']);
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_document_id')->constrained();
            $table->bigInteger('amount');
            $table->timestamps();
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->text('invoice_bank_details')->nullable()->comment('Printed on invoices: bank, account name, IBAN');
            $table->text('invoice_terms')->nullable()->comment('Printed at the foot of invoices');
        });
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['invoice_bank_details', 'invoice_terms']));
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('customer_payments');
        Schema::dropIfExists('sales_document_lines');
        Schema::dropIfExists('sales_documents');
        Schema::dropIfExists('customers');
    }
};
