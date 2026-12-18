<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('legal_name', 150)->nullable();
            $table->string('trn', 15)->nullable()->comment('Supplier VAT TRN, if registered');
            $table->string('contact_name', 100)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address')->nullable();
            $table->string('country', 60)->default('United Arab Emirates');
            $table->unsignedSmallInteger('payment_terms_days')->default(30);
            $table->foreignId('default_account_id')->nullable()->constrained('accounts')->comment('Usual expense account for new lines');
            $table->foreignId('default_tax_code_id')->nullable()->constrained('tax_codes');
            $table->text('bank_details')->nullable()->comment('Bank, account name and IBAN to pay into');
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index('name');
        });

        // Purchase orders and supplier bills share one table. Amounts are whole fils.
        Schema::create('purchase_documents', function (Blueprint $table) {
            $table->id();
            $table->string('type', 8)->comment('order, bill');
            $table->string('number', 30)->nullable()->unique()->comment('Orders get one when saved, bills when posted');
            $table->foreignId('supplier_id')->constrained();
            $table->string('status', 12)->default('draft')->comment('order: draft, pending, approved, billed, cancelled; bill: draft, posted, void');
            $table->date('issue_date')->comment('Order date, or the date on the supplier\'s invoice');
            $table->date('due_date')->nullable();
            $table->date('expected_date')->nullable()->comment('Orders: when the goods or work should arrive');
            $table->string('supplier_reference', 60)->nullable()->comment('Bills: the supplier\'s invoice number');
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->bigInteger('subtotal')->default(0);
            $table->bigInteger('vat_total')->default(0)->comment('VAT charged by the supplier');
            $table->bigInteger('reverse_charge_vat')->default(0)->comment('VAT we account for ourselves on imports; not paid to the supplier');
            $table->bigInteger('total')->default(0)->comment('What we pay the supplier');
            $table->bigInteger('amount_paid')->default(0);
            $table->foreignId('related_id')->nullable()->constrained('purchase_documents')->comment('Bill: the order it came from');
            $table->foreignId('journal_entry_id')->nullable()->constrained();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('review_note', 255)->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 150)->nullable();
            $table->timestamps();
            $table->index(['type', 'status', 'issue_date']);
            $table->index(['supplier_id', 'type']);
        });

        Schema::create('purchase_document_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->string('description');
            $table->decimal('quantity', 12, 3)->default(1);
            $table->bigInteger('unit_price')->comment('Fils, before VAT');
            $table->foreignId('account_id')->constrained()->comment('Expense, cost or asset account');
            $table->foreignId('tax_code_id')->nullable()->constrained();
            $table->bigInteger('net');
            $table->bigInteger('vat')->default(0);
            $table->timestamps();
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('supplier_id')->constrained();
            $table->date('payment_date');
            $table->foreignId('account_id')->constrained()->comment('Bank or cash account the money left');
            $table->bigInteger('amount');
            $table->string('method', 20)->default('bank_transfer');
            $table->string('reference', 60)->nullable();
            $table->string('notes')->nullable();
            $table->string('status', 12)->default('posted')->comment('posted, reversed');
            $table->foreignId('journal_entry_id')->nullable()->constrained();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['supplier_id', 'payment_date']);
        });

        Schema::create('supplier_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_document_id')->constrained();
            $table->bigInteger('amount');
            $table->timestamps();
        });

        Schema::create('expense_claims', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->nullable()->unique()->comment('Given when first sent for approval');
            $table->foreignId('user_id')->constrained();
            $table->string('title', 150);
            $table->string('status', 12)->default('draft')->comment('draft, submitted, approved, rejected, paid');
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->bigInteger('total')->default(0)->comment('Receipt amounts, VAT included');
            $table->bigInteger('vat_total')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 255)->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained();
            $table->date('paid_on')->nullable();
            $table->foreignId('payment_account_id')->nullable()->constrained('accounts');
            $table->foreignId('payment_entry_id')->nullable()->constrained('journal_entries');
            $table->string('payment_reference', 60)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index('status');
        });

        Schema::create('expense_claim_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_claim_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->date('expense_date');
            $table->string('merchant', 100)->nullable();
            $table->string('description');
            $table->foreignId('account_id')->constrained();
            $table->foreignId('tax_code_id')->nullable()->constrained();
            $table->bigInteger('amount')->comment('As on the receipt, VAT included');
            $table->bigInteger('net');
            $table->bigInteger('vat')->default(0);
            $table->string('receipt_path')->nullable();
            $table->string('receipt_name', 150)->nullable();
            $table->timestamps();
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->bigInteger('purchase_approval_limit')->default(500000)->comment('Fils. Orders above this need someone with purchases.approve');
        });

        // Existing books get the account that holds what we owe staff for expenses.
        if (DB::table('accounts')->exists() && ! DB::table('accounts')->where('subtype', 'claims_payable')->exists()) {
            $code = DB::table('accounts')->where('code', '2120')->exists() ? '2125' : '2120';
            DB::table('accounts')->insert([
                'code' => $code, 'name' => 'Staff expense claims payable', 'type' => 'liability', 'subtype' => 'claims_payable',
                'is_system' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('purchase_approval_limit'));
        Schema::dropIfExists('expense_claim_lines');
        Schema::dropIfExists('expense_claims');
        Schema::dropIfExists('supplier_payment_allocations');
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('purchase_document_lines');
        Schema::dropIfExists('purchase_documents');
        Schema::dropIfExists('suppliers');
    }
};
