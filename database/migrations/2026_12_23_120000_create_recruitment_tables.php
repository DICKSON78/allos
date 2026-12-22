<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vacancies', function (Blueprint $t) {
            $t->unsignedSmallInteger('openings')->default(1);
            $t->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $t->json('criteria')->nullable();
            $t->dateTime('closed_at')->nullable();
        });
        Schema::table('job_applications', function (Blueprint $t) {
            $t->string('source', 30)->default('website');
            $t->string('referred_by')->nullable();
            $t->unsignedTinyInteger('reached')->default(0); // furthest stage, for the report
            $t->dateTime('stage_at')->nullable();
            $t->dateTime('closed_at')->nullable();
            $t->string('closed_reason', 40)->nullable();
            $t->string('closed_note', 1000)->nullable();
            $t->foreignId('cv_id')->nullable()->constrained('attachments')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // the account after hiring
        });
        Schema::create('application_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_application_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->text('body');
            $t->timestamps();
        });
        // Date, room and interviewers are those of the meeting, so rooms and calendars stay right.
        Schema::create('interviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_application_id')->constrained()->cascadeOnDelete();
            $t->foreignId('meeting_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('kind', 20);
            $t->string('status', 20)->default('planned')->index();
            $t->timestamps();
        });
        Schema::create('scorecards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('interview_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->json('scores');
            $t->string('recommendation', 20);
            $t->text('comment')->nullable();
            $t->timestamps();
            $t->unique(['interview_id', 'user_id']);
        });
        Schema::create('job_offers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_application_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete(); // who prepared it
            $t->string('number', 30)->unique();
            $t->string('status', 20)->default('draft')->index();
            $t->string('job_title');
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->string('contract_type', 20);
            $t->unsignedBigInteger('salary'); // whole shillings a month, before deductions
            $t->date('starts_on');
            $t->date('ends_on')->nullable();
            $t->unsignedTinyInteger('probation_months')->default(0);
            $t->string('place')->nullable();
            $t->text('benefits')->nullable();
            $t->text('terms')->nullable();
            $t->date('valid_until');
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
        Schema::table('invitations', function (Blueprint $t) {
            $t->foreignId('job_application_id')->nullable()->constrained()->nullOnDelete();
            $t->dateTime('expires_at')->change(); // the first timestamp of a table is reset by MariaDB on every update
        });

        $stages = ['received' => 0, 'shortlisted' => 1, 'interview' => 2, 'hired' => 4, 'rejected' => 0];

        foreach (DB::table('job_applications')->get() as $a) {
            $closed = in_array($a->status, ['hired', 'rejected'], true);
            DB::table('job_applications')->where('id', $a->id)->update([
                'reached' => $stages[$a->status] ?? 0, 'stage_at' => $a->updated_at, 'closed_at' => $closed ? $a->updated_at : null, 'closed_reason' => $a->status === 'rejected' ? 'other' : null,
                'cv_id' => DB::table('attachments')->where('attachable_type', 'App\Models\JobApplication')->where('attachable_id', $a->id)->min('id'),
            ]);

            if ($a->notes) {
                DB::table('application_notes')->insert(['job_application_id' => $a->id, 'body' => $a->notes, 'created_at' => $a->updated_at, 'updated_at' => $a->updated_at]);
            }
        }

        Schema::table('job_applications', fn (Blueprint $t) => $t->dropColumn('notes'));
    }

    public function down(): void
    {
        Schema::table('invitations', fn (Blueprint $t) => $t->dropConstrainedForeignId('job_application_id'));

        foreach (['job_offers', 'scorecards', 'interviews', 'application_notes'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('job_applications', function (Blueprint $t) {
            $t->text('notes')->nullable();
            $t->dropConstrainedForeignId('user_id');
            $t->dropConstrainedForeignId('cv_id');
            $t->dropColumn(['source', 'referred_by', 'reached', 'stage_at', 'closed_at', 'closed_reason', 'closed_note']);
        });
        Schema::table('vacancies', function (Blueprint $t) {
            $t->dropConstrainedForeignId('owner_id');
            $t->dropColumn(['openings', 'criteria', 'closed_at']);
        });
    }
};
