<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $t) {
            $t->unsignedBigInteger('budget')->default(0); // TZS
            $t->unsignedBigInteger('hour_cost')->default(0); // TZS, what one hour of work costs the company
            $t->string('health', 20)->nullable();
            $t->boolean('is_template')->default(false);
            $t->boolean('notify_chat')->default(true);
        });
        Schema::table('project_user', fn (Blueprint $t) => $t->string('role', 10)->default('member'));
        DB::statement("UPDATE project_user pu JOIN projects p ON p.id = pu.project_id AND p.owner_id = pu.user_id SET pu.role = 'lead'");
        Schema::table('milestones', fn (Blueprint $t) => $t->string('description', 1000)->nullable());
        Schema::create('sprints', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('goal', 1000)->nullable();
            $t->date('starts_on');
            $t->date('ends_on');
            $t->string('status', 10)->default('planned');
            $t->unsignedInteger('total_count')->default(0); // tasks in it when it was closed
            $t->unsignedInteger('done_count')->default(0);
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
        });
        Schema::table('tasks', function (Blueprint $t) {
            $t->foreignId('parent_id')->nullable()->constrained('tasks')->nullOnDelete();
            $t->foreignId('sprint_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('message_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 10)->default('task');
            $t->date('starts_on')->nullable();
            $t->unsignedInteger('estimate_minutes')->default(0);
            $t->string('repeats', 10)->nullable();
        });
        Schema::create('task_dependencies', function (Blueprint $t) {
            $t->foreignId('task_id')->constrained()->cascadeOnDelete();
            $t->foreignId('blocker_id')->constrained('tasks')->cascadeOnDelete();
            $t->primary(['task_id', 'blocker_id']);
        });
        Schema::create('labels', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('name', 40);
            $t->string('color', 10)->default('blue');
            $t->timestamps();
            $t->unique(['project_id', 'name']);
        });
        Schema::create('label_task', function (Blueprint $t) {
            $t->foreignId('label_id')->constrained()->cascadeOnDelete();
            $t->foreignId('task_id')->constrained()->cascadeOnDelete();
            $t->primary(['label_id', 'task_id']);
        });
        Schema::create('task_watchers', function (Blueprint $t) {
            $t->foreignId('task_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['task_id', 'user_id']);
        });
        Schema::table('task_comments', fn (Blueprint $t) => $t->timestamp('edited_at')->nullable());
        Schema::create('task_timers', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete(); // one running timer for each person
            $t->foreignId('task_id')->constrained()->cascadeOnDelete();
            $t->timestamp('started_at')->useCurrent();
        });
        Schema::create('project_updates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('health', 20);
            $t->text('body');
            $t->timestamps();
        });
        Schema::create('project_risks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('title');
            $t->string('response', 1000)->nullable();
            $t->unsignedTinyInteger('likelihood');
            $t->unsignedTinyInteger('impact');
            $t->string('status', 10)->default('open');
            $t->timestamps();
        });
        Schema::table('purchase_requests', fn (Blueprint $t) => $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('purchase_requests', fn (Blueprint $t) => $t->dropConstrainedForeignId('project_id'));

        foreach (['project_risks', 'project_updates', 'task_timers', 'task_watchers', 'label_task', 'labels', 'task_dependencies'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('task_comments', fn (Blueprint $t) => $t->dropColumn('edited_at'));
        Schema::table('tasks', function (Blueprint $t) {
            $t->dropConstrainedForeignId('parent_id');
            $t->dropConstrainedForeignId('sprint_id');
            $t->dropConstrainedForeignId('message_id');
            $t->dropColumn(['kind', 'starts_on', 'estimate_minutes', 'repeats']);
        });
        Schema::dropIfExists('sprints');
        Schema::table('milestones', fn (Blueprint $t) => $t->dropColumn('description'));
        Schema::table('project_user', fn (Blueprint $t) => $t->dropColumn('role'));
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn(['budget', 'hour_cost', 'health', 'is_template', 'notify_chat']));
    }
};
