<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->unsignedSmallInteger('life_months')->nullable(); // null: keeps its value
            $t->timestamps();
        });
        Schema::create('locations', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('note')->nullable();
            $t->timestamps();
        });
        Schema::table('assets', function (Blueprint $t) {
            $t->foreignId('asset_category_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->string('model')->nullable();
            $t->unsignedBigInteger('cost')->default(0); // TZS
            $t->unsignedBigInteger('residual_value')->default(0);
            $t->date('warranty_until')->nullable();
            $t->string('condition', 20)->default('good');
            $t->text('notes')->nullable();
            $t->date('disposed_on')->nullable();
            $t->string('disposal_method', 20)->nullable();
            $t->unsignedBigInteger('disposal_amount')->default(0);
            $t->string('disposal_note')->nullable();
        });

        foreach (DB::table('assets')->distinct()->pluck('category') as $name) {
            $id = DB::table('asset_categories')->insertGetId(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('assets')->where('category', $name)->update(['asset_category_id' => $id]);
        }

        DB::table('assets')->where('status', 'retired')->update(['status' => 'disposed', 'disposed_on' => DB::raw('date(updated_at)'), 'disposal_method' => 'scrapped']);
        Schema::table('assets', fn (Blueprint $t) => $t->dropColumn('category'));
        Schema::table('asset_assignments', function (Blueprint $t) {
            $t->date('due_back_on')->nullable();
            $t->string('condition_out', 20)->nullable();
            $t->string('condition_in', 20)->nullable();
            $t->dateTime('accepted_at')->nullable();
            $t->string('return_note')->nullable();
        });
        Schema::create('asset_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('asset_category_id')->constrained()->restrictOnDelete();
            $t->foreignId('asset_id')->nullable()->constrained()->nullOnDelete(); // what was given
            $t->string('reason');
            $t->date('needed_on')->nullable();
            $t->string('status', 20)->default('pending')->index();
            $t->timestamps();
        });
        Schema::create('asset_maintenances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $t->foreignId('reported_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 20); // repair, service, inspection
            $t->string('description');
            $t->string('status', 20)->default('reported')->index(); // reported, planned, in_progress, done, cancelled
            $t->date('planned_on')->nullable();
            $t->date('completed_on')->nullable();
            $t->unsignedBigInteger('cost')->default(0);
            $t->string('result')->nullable();
            $t->timestamps();
        });
        Schema::create('stock_items', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('unit', 30);
            $t->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('quantity')->default(0);
            $t->unsignedInteger('minimum')->default(0);
            $t->unsignedBigInteger('unit_cost')->default(0);
            $t->timestamps();
        });
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_item_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20); // received, given, counted
            $t->integer('change');
            $t->unsignedInteger('balance');
            $t->foreignId('user_id')->nullable()->constrained()->restrictOnDelete(); // who got it
            $t->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $t->string('note')->nullable();
            $t->timestamps();
        });
        Schema::create('asset_audits', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('started_by')->constrained('users')->restrictOnDelete();
            $t->dateTime('closed_at')->nullable();
            $t->timestamps();
        });
        Schema::create('asset_audit_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('asset_audit_id')->constrained()->cascadeOnDelete();
            $t->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $t->string('result', 20)->nullable(); // found, damaged, missing
            $t->string('note')->nullable();
            $t->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('checked_at')->nullable();
            $t->unique(['asset_audit_id', 'asset_id']);
        });
    }

    public function down(): void
    {
        foreach (['asset_audit_items', 'asset_audits', 'stock_movements', 'stock_items', 'asset_maintenances', 'asset_requests'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('asset_assignments', fn (Blueprint $t) => $t->dropColumn(['due_back_on', 'condition_out', 'condition_in', 'accepted_at', 'return_note']));
        Schema::table('assets', fn (Blueprint $t) => $t->string('category', 60)->default(''));
        DB::table('assets')->update(['category' => DB::raw('coalesce((select name from asset_categories where id = asset_category_id), "")')]);
        Schema::table('assets', function (Blueprint $t) {
            foreach (['asset_category_id', 'location_id', 'supplier_id'] as $key) {
                $t->dropConstrainedForeignId($key);
            }
            $t->dropColumn(['model', 'cost', 'residual_value', 'warranty_until', 'condition', 'notes', 'disposed_on', 'disposal_method', 'disposal_amount', 'disposal_note']);
        });
        Schema::dropIfExists('locations');
        Schema::dropIfExists('asset_categories');
    }
};
