<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $t) {
            $t->unsignedSmallInteger('payment_days')->nullable()->after('payment_details');
            $t->dateTime('blocked_at')->nullable()->after('notes');
            $t->string('blocked_reason')->nullable()->after('blocked_at');
        });
        Schema::table('purchase_requests', function (Blueprint $t) {
            $t->string('number', 30)->nullable()->unique()->after('id');
            $t->date('needed_by')->nullable()->after('justification');
            // What the company is bound to pay for it beyond its orders. Orders carry their own amount.
            $t->unsignedBigInteger('committed')->default(0)->after('total');
            $t->foreignId('received_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $t->dateTime('received_at')->nullable()->after('received_by');
        });

        $count = [];

        foreach (DB::table('purchase_requests')->orderBy('id')->get(['id', 'created_at']) as $row) {
            $year = substr((string) $row->created_at, 0, 4) ?: now()->year;
            $count[$year] = ($count[$year] ?? 0) + 1;
            DB::table('purchase_requests')->where('id', $row->id)->update(['number' => "PR-{$year}-".str_pad((string) $count[$year], 4, '0', STR_PAD_LEFT), 'committed' => DB::raw('total')]);
        }

        Schema::create('supplier_quotes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->dateTime('asked_at')->nullable();
            $t->date('answer_by')->nullable();
            $t->date('quoted_on')->nullable();
            $t->date('valid_until')->nullable();
            $t->string('reference')->nullable();
            $t->unsignedSmallInteger('delivery_days')->nullable();
            $t->string('notes', 1000)->nullable();
            $t->timestamps();
            $t->unique(['purchase_request_id', 'supplier_id']);
        });
        Schema::create('supplier_quote_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('supplier_quote_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_item_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('unit_price');
            $t->unique(['supplier_quote_id', 'purchase_item_id']);
        });

        Schema::create('purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->unsignedSmallInteger('revision')->default(0);
            $t->foreignId('purchase_request_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->char('currency', 3);
            $t->unsignedInteger('discount_basis_points')->default(0);
            $t->unsignedInteger('tax_basis_points')->default(0);
            $t->unsignedBigInteger('subtotal')->default(0);
            $t->unsignedBigInteger('discount')->default(0);
            $t->unsignedBigInteger('tax')->default(0);
            $t->unsignedBigInteger('total')->default(0);
            $t->unsignedBigInteger('committed')->default(0);
            $t->string('status', 20)->default('draft')->index();
            $t->date('expected_on')->nullable()->index();
            $t->string('deliver_to')->nullable();
            $t->text('terms')->nullable();
            $t->text('notes')->nullable();
            $t->string('reason', 500)->nullable();
            $t->dateTime('sent_at')->nullable();
            $t->date('completed_on')->nullable();
            $t->string('ended_reason', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('purchase_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('stock_item_id')->nullable()->constrained()->nullOnDelete();
            $t->string('description');
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('unit_price');
        });
        Schema::create('goods_receipts', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->date('received_on')->index();
            $t->string('delivery_note')->nullable();
            $t->string('notes', 1000)->nullable();
            $t->dateTime('cancelled_at')->nullable();
            $t->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('goods_receipt_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('goods_receipt_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_order_item_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('accepted')->default(0);
            $t->unsignedInteger('rejected')->default(0);
            $t->string('reason')->nullable();
        });

        Schema::table('bills', fn (Blueprint $t) => $t->foreignId('purchase_order_id')->nullable()->after('purchase_request_id')->constrained()->restrictOnDelete());
        Schema::table('bill_items', fn (Blueprint $t) => $t->foreignId('purchase_order_item_id')->nullable()->after('bill_id')->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('bill_items', fn (Blueprint $t) => $t->dropConstrainedForeignId('purchase_order_item_id'));
        Schema::table('bills', fn (Blueprint $t) => $t->dropConstrainedForeignId('purchase_order_id'));
        array_map(Schema::dropIfExists(...), ['goods_receipt_items', 'goods_receipts', 'purchase_order_items', 'purchase_orders', 'supplier_quote_items', 'supplier_quotes']);
        Schema::table('purchase_requests', function (Blueprint $t) {
            $t->dropConstrainedForeignId('received_by');
            $t->dropUnique(['number']);
            $t->dropColumn(['number', 'needed_by', 'committed', 'received_at']);
        });
        Schema::table('suppliers', fn (Blueprint $t) => $t->dropColumn(['payment_days', 'blocked_at', 'blocked_reason']));
    }
};
