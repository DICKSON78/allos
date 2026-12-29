<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // People who look for a job here. They are no users of the office and sign in at another place.
        Schema::create('applicants', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->dateTime('email_verified_at')->nullable();
            $t->string('password');
            $t->rememberToken();
            $t->string('phone', 40);
            $t->string('city', 100)->nullable();
            $t->string('headline', 150)->nullable();
            $t->text('about')->nullable();
            foreach (['links', 'skills', 'education', 'experience', 'languages'] as $list) {
                $t->json($list)->nullable();
            }
            $t->foreignId('cv_id')->nullable()->constrained('attachments')->nullOnDelete();
            $t->boolean('job_alerts')->default(false);
            $t->dateTime('consented_at');
            $t->dateTime('blocked_at')->nullable();
            $t->timestamps();
        });
        Schema::create('applicant_password_resets', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->dateTime('created_at')->nullable();
        });
        Schema::table('job_applications', function (Blueprint $t) {
            $t->foreignId('applicant_id')->nullable()->constrained()->nullOnDelete();
            $t->json('answers')->nullable();
            $t->json('profile')->nullable(); // as it was on the day of the application
        });
        Schema::table('vacancies', function (Blueprint $t) {
            $t->json('questions')->nullable();
            $t->dateTime('alerted_at')->nullable();
        });
        DB::table('vacancies')->whereNotNull('published_at')->update(['alerted_at' => now()]);
        Schema::create('application_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_application_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('from_office');
            $t->text('body');
            $t->dateTime('read_at')->nullable();
            $t->timestamps();
        });
        Schema::table('interviews', function (Blueprint $t) {
            $t->string('candidate_answer', 20)->nullable();
            $t->string('candidate_note', 1000)->nullable();
            $t->dateTime('answered_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('interviews', fn (Blueprint $t) => $t->dropColumn(['candidate_answer', 'candidate_note', 'answered_at']));
        Schema::dropIfExists('application_messages');
        Schema::table('vacancies', fn (Blueprint $t) => $t->dropColumn(['questions', 'alerted_at']));
        Schema::table('job_applications', function (Blueprint $t) {
            $t->dropConstrainedForeignId('applicant_id');
            $t->dropColumn(['answers', 'profile']);
        });
        Schema::dropIfExists('applicant_password_resets');
        Schema::dropIfExists('applicants');
    }
};
