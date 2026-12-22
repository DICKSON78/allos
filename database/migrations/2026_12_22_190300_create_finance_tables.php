<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Money is stored as integers in the currency's smallest unit (see App\Support\Money).
        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->string('category', 40);
            $t->string('description');
            $t->unsignedBigInteger('amount');
            $t->char('currency', 3);
            $t->date('spent_on');
            $t->string('status', 20)->default('pending')->index();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });
        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone', 40)->nullable();
            $t->string('address')->nullable();
            $t->string('tax_id', 60)->nullable();
            $t->timestamps();
        });
        Schema::create('purchase_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title');
            $t->text('justification')->nullable();
            $t->unsignedBigInteger('total')->default(0);
            $t->char('currency', 3);
            $t->string('status', 20)->default('pending')->index();
            $t->timestamps();
        });
        Schema::create('purchase_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $t->string('description');
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('unit_price');
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->foreignId('client_id')->constrained()->restrictOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->date('issued_on');
            $t->date('due_on');
            $t->char('currency', 3);
            $t->unsignedInteger('tax_basis_points')->default(0);
            $t->unsignedBigInteger('subtotal')->default(0);
            $t->unsignedBigInteger('tax')->default(0);
            $t->unsignedBigInteger('total')->default(0);
            $t->string('status', 20)->default('draft')->index();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('invoice_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->string('description');
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('unit_price');
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedBigInteger('amount');
            $t->date('paid_on');
            $t->string('method', 40);
            $t->string('reference')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchase_requests');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('expenses');
    }
};
