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
        Schema::table('users', function (Blueprint $t) {
            // The role that somebody's own access was made from. Null while the person simply has a role.
            $t->string('custom_role')->nullable();
            $t->boolean('must_change_password')->default(false);
        });

        Schema::create('assessments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_application_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('assessor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->date('due_on')->nullable();
            $t->text('instructions')->nullable();
            $t->unsignedTinyInteger('pass_mark')->default(50);
            $t->decimal('score', 5, 2)->nullable();
            $t->string('result', 10)->nullable()->index();
            $t->text('comment')->nullable();
            $t->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('submitted_at')->nullable();
            $t->timestamps();
        });

        // Accounts are opened by the office now, not from a link.
        Schema::dropIfExists('invitations');

        // An office that runs already keeps what its roles may do, and everybody keeps the modules they had.
        if (Role::exists()) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            foreach (config('office.permissions') as $name) {
                Permission::findOrCreate($name);
            }

            $open = array_values(array_filter(config('office.permissions'), fn ($p) => str_starts_with($p, 'open.')));
            Role::with('permissions')->get()->each->givePermissionTo($open);
            Role::with('permissions')->whereIn('name', ['Admin', 'HR', 'Manager'])->get()->each->givePermissionTo('reception.manage');
            Role::firstWhere('name', 'Receptionist') ?? Role::create(['name' => 'Receptionist'])->givePermissionTo(config('office.roles.Receptionist'));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assessments');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['custom_role', 'must_change_password']));
        Schema::create('invitations', function (Blueprint $t) {
            $t->id();
            $t->string('email')->unique();
            $t->string('role');
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('job_application_id')->nullable()->constrained()->nullOnDelete();
            $t->string('job_title')->nullable();
            $t->string('token', 64)->unique();
            $t->foreignId('invited_by')->constrained('users')->cascadeOnDelete();
            $t->dateTime('expires_at');
            $t->timestamps();
        });
        DB::table('permissions')->where('name', 'like', 'open.%')->orWhere('name', 'reception.manage')->delete();
    }
};
