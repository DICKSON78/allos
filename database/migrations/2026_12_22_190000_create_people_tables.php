<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->foreignId('lead_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->string('job_title')->nullable();
            $t->string('phone', 40)->nullable();
            $t->date('started_on')->nullable();
            $t->timestamp('deactivated_at')->nullable();
        });
        Schema::create('invitations', function (Blueprint $t) {
            $t->id();
            $t->string('email')->unique();
            $t->string('role');
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->string('job_title')->nullable();
            $t->string('token', 64)->unique();
            $t->foreignId('invited_by')->constrained('users')->cascadeOnDelete();
            $t->timestamp('expires_at');
            $t->timestamps();
        });
        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->dateTime('checked_in_at');
            $t->dateTime('checked_out_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'date']);
        });
        Schema::create('leave_types', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->unsignedSmallInteger('days_per_year');
            $t->timestamps();
        });
        Schema::create('leave_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $t->date('starts_on');
            $t->date('ends_on');
            $t->unsignedSmallInteger('days');
            $t->text('reason')->nullable();
            $t->string('status', 20)->default('pending')->index();
            $t->timestamps();
        });
        Schema::create('approvals', function (Blueprint $t) {
            $t->id();
            $t->morphs('approvable');
            $t->string('decision', 20);
            $t->foreignId('decided_by')->constrained('users')->cascadeOnDelete();
            $t->text('comment')->nullable();
            $t->timestamps();
        });
        Schema::create('attachments', function (Blueprint $t) {
            $t->id();
            $t->morphs('attachable');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('path');
            $t->string('mime')->nullable();
            $t->unsignedBigInteger('size');
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
        });
        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->morphs('subject');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('description');
            $t->timestamps();
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_types');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('invitations');
        Schema::dropIfExists('approvals');
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('activities');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('departments');
    }
};
