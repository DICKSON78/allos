<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The rules: who decides about each kind of request, one after the other.
        Schema::create('approval_levels', function (Blueprint $t) {
            $t->id();
            $t->string('type', 20)->index();
            $t->unsignedTinyInteger('position');
            $t->string('name', 80);
            $t->string('kind', 20);
            $t->string('role')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('min_size')->nullable();
            $t->boolean('signature')->default(false);
            $t->timestamps();
        });
        // The levels of one request, copied from the rules when it was sent, so new rules do not change it.
        Schema::create('approval_steps', function (Blueprint $t) {
            $t->id();
            $t->morphs('approvable');
            $t->foreignId('requester_id')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedTinyInteger('position');
            $t->string('name', 80);
            $t->string('kind', 20);
            $t->string('role')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('signature')->default(false);
            $t->string('status', 20)->default('waiting')->index();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approval_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('approval_delegations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('delegate_id')->constrained('users')->cascadeOnDelete();
            $t->date('starts_on');
            $t->date('ends_on');
            $t->timestamps();
        });
        Schema::table('approvals', function (Blueprint $t) {
            $t->string('level', 80)->nullable();
            $t->foreignId('on_behalf_of')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::create('saved_signatures', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $t->json('strokes');
            $t->timestamps();
        });
        Schema::table('signatures', function (Blueprint $t) {
            $t->string('code', 32)->nullable()->unique();
            $t->string('seal', 64)->nullable();
            $t->string('label')->nullable();
            $t->string('method', 10)->nullable();
        });

        // Requests that are waiting right now go on with one level, as they were sent.
        $waiting = ['leave_requests' => 'LeaveRequest', 'expenses' => 'Expense', 'purchase_requests' => 'PurchaseRequest', 'bills' => 'Bill', 'loans' => 'Loan', 'overtimes' => 'Overtime', 'attendance_corrections' => 'AttendanceCorrection', 'asset_requests' => 'AssetRequest', 'job_offers' => 'JobOffer', 'payroll_runs' => 'PayrollRun'];

        foreach ($waiting as $table => $class) {
            $payroll = $table === 'payroll_runs';

            foreach (DB::table($table)->where('status', $payroll ? 'submitted' : 'pending')->get() as $row) {
                DB::table('approval_steps')->insert(['approvable_type' => "App\\Models\\{$class}", 'approvable_id' => $row->id, 'requester_id' => $payroll ? $row->prepared_by : $row->user_id, 'position' => 1, 'name' => 'Approval', 'kind' => 'permission', 'status' => 'current', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('signatures', fn (Blueprint $t) => $t->dropColumn(['code', 'seal', 'label', 'method']));
        Schema::dropIfExists('saved_signatures');
        Schema::table('approvals', function (Blueprint $t) {
            $t->dropConstrainedForeignId('on_behalf_of');
            $t->dropColumn('level');
        });
        Schema::dropIfExists('approval_delegations');
        Schema::dropIfExists('approval_steps');
        Schema::dropIfExists('approval_levels');
    }
};
