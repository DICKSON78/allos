<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $t) {
            // Meetings that repeat are single meetings with the same series.
            $t->uuid('series')->nullable()->index();
            $t->dateTime('minutes_sent_at')->nullable();
        });
        Schema::table('meeting_user', function (Blueprint $t) {
            $t->string('answer', 10)->nullable();
            $t->string('note')->nullable();
            $t->boolean('attended')->nullable();
        });
        Schema::create('meeting_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // When the work is a task of a project, the task says whether it is finished.
            $t->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title');
            $t->date('due_on')->nullable();
            $t->dateTime('done_at')->nullable()->index();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_actions');
        Schema::table('meeting_user', fn (Blueprint $t) => $t->dropColumn(['answer', 'note', 'attended']));
        Schema::table('meetings', function (Blueprint $t) {
            $t->dropIndex(['series']);
            $t->dropColumn(['series', 'minutes_sent_at']);
        });
    }
};
