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
        Schema::create('sla_policies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->boolean('is_default')->default(false);
            $t->json('times'); // priority => [minutes to the first answer, minutes to the solution]
            $t->timestamps();
        });

        Schema::table('contracts', fn (Blueprint $t) => $t->foreignId('sla_policy_id')->nullable()->after('extra_rate')->constrained()->nullOnDelete());

        Schema::create('tickets', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->string('token', 64)->unique();
            $t->string('subject');
            $t->foreignId('client_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('contract_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('email')->nullable()->index();
            $t->string('phone', 40)->nullable();
            $t->string('organization')->nullable(); // what the sender wrote, not a checked client
            $t->string('kind', 20)->default('question');
            $t->string('priority', 20)->default('medium');
            $t->string('channel', 20);
            $t->string('status', 20)->default('new')->index();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // who entered it for the client
            $t->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('merged_into_id')->nullable()->constrained('tickets')->nullOnDelete();
            // Working minutes that were promised. The clock stands still while the client has to answer.
            $t->unsignedInteger('respond_minutes');
            $t->unsignedInteger('resolve_minutes');
            $t->unsignedInteger('paused_minutes')->default(0);
            $t->dateTime('paused_at')->nullable();
            $t->dateTime('respond_by')->nullable();
            $t->dateTime('resolve_by')->nullable()->index();
            $t->unsignedTinyInteger('respond_alert')->default(0); // 1 warned, 2 told that it is late
            $t->unsignedTinyInteger('resolve_alert')->default(0);
            $t->dateTime('first_response_at')->nullable();
            $t->dateTime('last_message_at')->nullable();
            $t->dateTime('resolved_at')->nullable();
            $t->dateTime('closed_at')->nullable();
            $t->unsignedTinyInteger('rating')->nullable();
            $t->string('rating_note', 1000)->nullable();
            $t->dateTime('rated_at')->nullable();
            $t->timestamps();
        });

        Schema::create('ticket_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('from_client')->default(false);
            $t->boolean('internal')->default(false);
            $t->string('name')->nullable(); // of the client who wrote
            $t->string('email')->nullable();
            $t->mediumText('body');
            $t->string('message_id')->nullable()->unique(); // of an email that came in, so it is never taken twice
            $t->dateTime('emailed_at')->nullable();
            $t->dateTime('read_at')->nullable();
            $t->timestamps();
        });

        Schema::create('ticket_watchers', function (Blueprint $t) {
            $t->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['ticket_id', 'user_id']);
        });

        Schema::create('ticket_times', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            // The contract on that day, so moving the ticket later does not change an old month.
            $t->foreignId('contract_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('minutes');
            $t->date('worked_on');
            $t->string('note', 500)->nullable();
            $t->boolean('covered')->default(true); // counts against the hours of the contract
            $t->timestamps();
            $t->index(['contract_id', 'worked_on']);
        });

        Schema::create('ticket_replies', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->text('body');
            $t->timestamps();
        });

        $now = now();
        DB::table('sla_policies')->insert(['name' => 'Standard', 'is_default' => true, 'times' => json_encode(config('office.support.times')), 'created_at' => $now, 'updated_at' => $now]);
        DB::table('ticket_replies')->insert(array_map(fn ($r) => [...$r, 'created_at' => $now, 'updated_at' => $now], config('office.support.replies')));

        if (Role::exists()) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            Permission::findOrCreate('open.support');
            Permission::findOrCreate('support.manage');

            foreach (Role::with('permissions')->get() as $role) {
                $role->givePermissionTo(in_array($role->name, ['Admin', 'Manager'], true) ? ['open.support', 'support.manage'] : ['open.support']);
            }
        }
    }

    public function down(): void
    {
        Schema::table('contracts', fn (Blueprint $t) => $t->dropConstrainedForeignId('sla_policy_id'));

        foreach (['ticket_replies', 'ticket_times', 'ticket_watchers', 'ticket_messages', 'tickets', 'sla_policies'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::table('permissions')->whereIn('name', ['open.support', 'support.manage'])->delete();
    }
};
