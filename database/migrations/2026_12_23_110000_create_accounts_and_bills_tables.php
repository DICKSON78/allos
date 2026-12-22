<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('kind', 20); // bank, cash, mobile_money
            $t->char('currency', 3);
            $t->string('bank')->nullable();
            $t->string('number', 60)->nullable();
            $t->bigInteger('opening_balance')->default(0);
            $t->date('opened_on');
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        // Money in is positive, money out is negative.
        Schema::create('account_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('account_id')->constrained()->restrictOnDelete();
            $t->date('happened_on');
            $t->bigInteger('amount');
            $t->string('category', 40)->index();
            $t->string('description');
            $t->string('reference')->nullable();
            $t->nullableMorphs('source');
            $t->uuid('transfer')->nullable()->index();
            $t->timestamp('checked_at')->nullable();
            $t->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['account_id', 'happened_on']);
        });

        Schema::table('suppliers', function (Blueprint $t) {
            $t->string('contact_person')->nullable();
            $t->text('payment_details')->nullable();
            $t->text('notes')->nullable();
        });
        Schema::create('bills', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->foreignId('purchase_request_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->string('supplier_reference')->nullable();
            $t->string('category', 40);
            $t->date('issued_on')->index();
            $t->date('due_on')->index();
            $t->char('currency', 3);
            $t->unsignedInteger('discount_basis_points')->default(0);
            $t->unsignedInteger('tax_basis_points')->default(0);
            $t->unsignedBigInteger('subtotal')->default(0);
            $t->unsignedBigInteger('discount')->default(0);
            $t->unsignedBigInteger('tax')->default(0);
            $t->unsignedBigInteger('total')->default(0);
            $t->string('status', 20)->default('pending')->index();
            $t->text('notes')->nullable();
            $t->string('repeats', 20)->nullable();
            $t->date('next_on')->nullable();
            $t->unsignedTinyInteger('repeat_day')->nullable();
            $t->timestamps();
            $t->index(['supplier_id', 'supplier_reference']);
        });
        Schema::create('bill_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bill_id')->constrained()->cascadeOnDelete();
            $t->string('description');
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('unit_price');
        });
        Schema::create('bill_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bill_id')->constrained()->restrictOnDelete();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedBigInteger('amount');
            $t->unsignedBigInteger('withheld')->default(0);
            $t->date('paid_on');
            $t->string('method', 40);
            $t->string('reference')->nullable();
            $t->timestamps();
        });

        Schema::table('payments', fn (Blueprint $t) => $t->unsignedBigInteger('withheld')->default(0)->after('amount'));
        Schema::create('credit_notes', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->date('issued_on')->index();
            $t->unsignedBigInteger('tax')->default(0);
            $t->unsignedBigInteger('total');
            $t->string('reason');
            $t->unsignedBigInteger('refund')->default(0);
            $t->date('refunded_on')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();
        });
        Schema::create('recurring_invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained()->restrictOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('title');
            $t->string('repeats', 20);
            $t->date('next_on')->index();
            $t->unsignedTinyInteger('repeat_day');
            $t->date('ends_on')->nullable();
            $t->unsignedSmallInteger('due_days')->default(30);
            $t->boolean('email')->default(false);
            $t->boolean('active')->default(true);
            $t->char('currency', 3);
            $t->unsignedInteger('discount_basis_points')->default(0);
            $t->unsignedInteger('tax_basis_points')->default(0);
            $t->unsignedBigInteger('subtotal')->default(0);
            $t->unsignedBigInteger('discount')->default(0);
            $t->unsignedBigInteger('tax')->default(0);
            $t->unsignedBigInteger('total')->default(0);
            $t->json('items');
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::table('invoices', fn (Blueprint $t) => $t->foreignId('recurring_invoice_id')->nullable()->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropConstrainedForeignId('recurring_invoice_id'));
        Schema::dropIfExists('recurring_invoices');
        Schema::dropIfExists('credit_notes');
        Schema::table('payments', fn (Blueprint $t) => $t->dropColumn('withheld'));
        Schema::dropIfExists('bill_payments');
        Schema::dropIfExists('bill_items');
        Schema::dropIfExists('bills');
        Schema::table('suppliers', fn (Blueprint $t) => $t->dropColumn(['contact_person', 'payment_details', 'notes']));
        Schema::dropIfExists('account_entries');
        Schema::dropIfExists('accounts');
    }
};
