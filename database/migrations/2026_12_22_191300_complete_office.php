<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_profiles', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $t->string('staff_number', 40)->nullable()->unique();
            $t->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $t->date('born_on')->nullable();
            $t->string('gender', 10)->nullable();
            $t->text('details')->nullable(); // encrypted: address and emergency contact
            $t->timestamps();
        });
        Schema::create('employee_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('kind', 20);
            $t->string('name');
            $t->date('expires_on')->nullable();
            $t->boolean('visible')->default(true);
            $t->boolean('needs_signature')->default(false);
            $t->timestamps();
        });
        Schema::create('performance_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('period', 60);
            $t->unsignedTinyInteger('rating');
            $t->text('achievements');
            $t->text('improvements')->nullable();
            $t->text('goals')->nullable();
            $t->text('employee_comment')->nullable();
            $t->string('status', 10)->default('draft'); // draft, shared, signed
            $t->timestamps();
        });
        Schema::create('employee_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 10); // joining, leaving
            $t->string('title');
            $t->timestamp('done_at')->nullable();
            $t->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('document_signers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('document_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedInteger('version');
            $t->timestamp('signed_at')->nullable();
            $t->timestamps();
            $t->unique(['document_id', 'user_id', 'version']);
        });
        Schema::create('leave_adjustments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('leave_type_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('year');
            $t->smallInteger('days');
            $t->string('reason');
            $t->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('budgets', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('year');
            $t->foreignId('department_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('amount'); // TZS
            $t->timestamps();
            $t->unique(['year', 'department_id']);
        });
        Schema::table('expenses', fn (Blueprint $t) => $t->string('payment_reference')->nullable());
        Schema::table('leads', function (Blueprint $t) {
            $t->unsignedBigInteger('value')->default(0); // TZS
            $t->date('follow_up_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leads', fn (Blueprint $t) => $t->dropColumn(['value', 'follow_up_on']));
        Schema::table('expenses', fn (Blueprint $t) => $t->dropColumn('payment_reference'));

        foreach (['budgets', 'leave_adjustments', 'document_signers', 'employee_steps', 'performance_reviews', 'employee_files', 'employee_profiles'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
