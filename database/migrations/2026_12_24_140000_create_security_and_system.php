<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // empty for the ones made by themselves
            $t->string('name', 60)->unique();
            $t->string('status', 20)->default('running')->index();
            $t->unsignedBigInteger('size')->default(0);
            $t->unsignedInteger('tables')->default(0);
            $t->string('error', 1000)->nullable();
            $t->json('copies')->nullable(); // where the encrypted copy went, with its checksum
            $t->string('copy_error', 1000)->nullable();
            $t->dateTime('finished_at')->nullable();
            $t->dateTime('checked_at')->nullable();
            $t->boolean('check_passed')->nullable();
            $t->string('check_note', 1000)->nullable();
            $t->timestamps();
        });

        // Applicants and clients have accounts of their own, so there is no foreign key here.
        Schema::create('sign_ins', function (Blueprint $t) {
            $t->id();
            $t->string('guard', 20)->default('web');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('email')->nullable();
            $t->string('result', 20);
            $t->string('ip', 45)->nullable();
            $t->string('device', 80);
            $t->dateTime('created_at')->index();
            $t->index(['guard', 'user_id', 'created_at']);
        });

        Schema::create('audits', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('actor')->nullable(); // the name at that time, also after the account is gone
            $t->string('event', 20);
            $t->string('subject_type', 60);
            $t->string('subject_id', 60)->nullable();
            $t->string('label')->nullable();
            $t->json('changes')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('path')->nullable();
            $t->dateTime('created_at')->index();
            $t->index(['subject_type', 'subject_id']);
            $t->index(['user_id', 'created_at']);
        });

        Schema::create('error_reports', function (Blueprint $t) {
            $t->id();
            $t->string('fingerprint', 40)->unique();
            $t->string('source', 10); // server or browser
            $t->string('class');
            $t->text('message');
            $t->string('place', 500)->nullable();
            $t->mediumText('trace')->nullable();
            $t->string('url', 500)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // who met it last
            $t->unsignedInteger('count')->default(1);
            $t->dateTime('first_at');
            $t->dateTime('last_at')->index();
            $t->dateTime('resolved_at')->nullable()->index();
            $t->timestamps();
        });

        if (Role::exists()) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            Permission::findOrCreate('audit.view');
            Role::with('permissions')->whereIn('name', ['Admin', 'Director'])->get()->each->givePermissionTo('audit.view');
        }
    }

    public function down(): void
    {
        foreach (['error_reports', 'audits', 'sign_ins', 'backups'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::table('permissions')->where('name', 'audit.view')->delete();
    }
};
