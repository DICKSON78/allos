<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('client_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('type', 20);
            $t->string('subject');
            $t->text('notes')->nullable();
            $t->dateTime('due_at')->nullable();
            $t->dateTime('done_at')->nullable();
            $t->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $t->timestamps();
            $t->index(['owner_id', 'done_at', 'due_at']);
        });

        Schema::table('leads', function (Blueprint $t) {
            $t->date('expected_on')->nullable();
            $t->string('lost_reason', 30)->nullable();
            $t->string('lost_note')->nullable();
            $t->dateTime('closed_at')->nullable()->index();
        });
        DB::table('leads')->whereIn('status', ['won', 'lost'])->update(['closed_at' => DB::raw('updated_at')]);

        // The single "next contact" date of a lead becomes a planned activity.
        foreach (DB::table('leads')->whereNotNull('follow_up_on')->get() as $lead) {
            DB::table('sales_activities')->insert(['lead_id' => $lead->id, 'type' => 'call', 'subject' => 'Next contact', 'due_at' => $lead->follow_up_on.' 09:00:00', 'owner_id' => $lead->owner_id ?? DB::table('users')->min('id'), 'created_at' => now(), 'updated_at' => now()]);
        }
        Schema::table('leads', fn (Blueprint $t) => $t->dropColumn('follow_up_on'));

        Schema::table('clients', function (Blueprint $t) {
            $t->string('status', 20)->default('active');
            $t->string('industry')->nullable();
            $t->string('website')->nullable();
            $t->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('price_items', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('description')->nullable();
            $t->string('unit', 40)->nullable();
            $t->unsignedBigInteger('unit_price');
            $t->char('currency', 3);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('quotations', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->unsignedSmallInteger('revision')->default(1);
            $t->foreignId('revised_from_id')->nullable()->constrained('quotations')->nullOnDelete();
            $t->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('client_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // Who it is addressed to, kept as it was when it was written.
            $t->string('to_name');
            $t->string('to_email')->nullable();
            $t->string('title');
            $t->date('issued_on');
            $t->date('valid_until');
            $t->char('currency', 3);
            $t->unsignedInteger('discount_basis_points')->default(0);
            $t->unsignedInteger('tax_basis_points')->default(0);
            $t->unsignedBigInteger('subtotal')->default(0);
            $t->unsignedBigInteger('discount')->default(0);
            $t->unsignedBigInteger('tax')->default(0);
            $t->unsignedBigInteger('total')->default(0);
            $t->text('intro')->nullable();
            $t->text('terms')->nullable();
            $t->string('status', 20)->default('draft')->index();
            // The secret part of the address where the client reads and accepts it.
            $t->string('token', 64)->unique();
            $t->dateTime('sent_at')->nullable();
            $t->dateTime('viewed_at')->nullable();
            $t->dateTime('decided_at')->nullable();
            $t->string('decided_name')->nullable();
            $t->string('decision_note', 1000)->nullable();
            $t->json('strokes')->nullable();
            $t->string('decided_ip', 45)->nullable();
            $t->timestamps();
        });
        Schema::create('quotation_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $t->string('description');
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('unit_price');
        });

        Schema::table('invoices', function (Blueprint $t) {
            $t->foreignId('quotation_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('discount_basis_points')->default(0);
            $t->unsignedBigInteger('discount')->default(0);
        });

        Schema::create('sales_targets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->date('month');
            $t->unsignedBigInteger('amount');
            $t->timestamps();
            $t->unique(['user_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_targets');
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropConstrainedForeignId('quotation_id');
            $t->dropColumn(['discount_basis_points', 'discount']);
        });
        Schema::dropIfExists('quotation_items');
        Schema::dropIfExists('quotations');
        Schema::dropIfExists('price_items');
        Schema::table('clients', function (Blueprint $t) {
            $t->dropConstrainedForeignId('owner_id');
            $t->dropColumn(['status', 'industry', 'website']);
        });
        Schema::table('leads', function (Blueprint $t) {
            $t->dropColumn(['expected_on', 'lost_reason', 'lost_note', 'closed_at']);
            $t->date('follow_up_on')->nullable();
        });
        Schema::dropIfExists('sales_activities');
    }
};
