<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Email inside the CRM, leads that divide and score themselves, follow-ups by email, and campaigns. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', fn (Blueprint $t) => $t->integer('score')->default(0)->index());
        Schema::create('crm_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('subject');
            $t->text('body');
            $t->timestamps();
        });
        // One row for every address we wrote to automatically. It holds the word "no", so it outlives leads and clients.
        Schema::create('mail_addresses', function (Blueprint $t) {
            $t->id();
            $t->string('email')->unique();
            $t->char('token', 40)->unique();
            $t->dateTime('out_at')->nullable();
            $t->string('out_how', 20)->nullable();
            $t->timestamps();
        });
        Schema::create('sequences', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->boolean('active')->default(false);
            $t->boolean('auto')->default(false);
            $t->json('rules');
            $t->string('match', 5)->default('all');
            $t->timestamps();
        });
        Schema::create('sequence_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sequence_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('position');
            $t->string('kind', 20);
            $t->unsignedSmallInteger('wait_days')->default(0);
            $t->string('subject');
            $t->text('body')->nullable();
        });
        Schema::create('sequence_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sequence_id')->constrained()->cascadeOnDelete();
            $t->foreignId('lead_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('deal_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('email');
            $t->string('name');
            $t->unsignedSmallInteger('step')->default(0);
            $t->unsignedTinyInteger('tries')->default(0);
            $t->dateTime('next_at')->nullable();
            $t->string('status', 20)->default('active');
            $t->string('reason', 30)->nullable();
            $t->dateTime('finished_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'next_at']);
            $t->index('email');
        });
        Schema::create('campaigns', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('subject');
            $t->text('body');
            $t->string('on', 10);
            $t->json('rules');
            $t->string('match', 5)->default('all');
            $t->boolean('everybody')->default(false);
            $t->string('status', 20)->default('draft');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->json('links')->nullable();
            $t->dateTime('send_at')->nullable();
            $t->dateTime('started_at')->nullable();
            $t->dateTime('finished_at')->nullable();
            $t->timestamps();
        });
        Schema::create('campaign_recipients', function (Blueprint $t) {
            $t->id();
            $t->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $t->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $t->string('email');
            $t->string('name');
            $t->char('token', 40)->unique();
            $t->string('status', 20)->default('waiting');
            $t->string('error')->nullable();
            $t->dateTime('sent_at')->nullable()->index();
            $t->dateTime('clicked_at')->nullable();
            $t->unsignedInteger('clicks')->default(0);
            $t->dateTime('replied_at')->nullable();
            $t->dateTime('out_at')->nullable();
            $t->unique(['campaign_id', 'email']);
            $t->index(['campaign_id', 'status']);
            $t->index('email');
        });
        Schema::create('crm_emails', function (Blueprint $t) {
            $t->id();
            // The same for a whole conversation. It is in the Message-ID, so answers find their way back.
            $t->char('token', 40)->index();
            $t->foreignId('lead_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('client_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('sequence_run_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('from_client')->default(false);
            $t->string('email')->index();
            $t->string('name');
            $t->string('subject');
            $t->longText('body');
            $t->string('message_id')->nullable()->unique();
            $t->string('status', 20);
            $t->string('error')->nullable();
            $t->dateTime('read_at')->nullable();
            $t->timestamps();
            $t->index(['from_client', 'read_at']);
        });
        Schema::table('sales_activities', function (Blueprint $t) {
            $t->foreignId('crm_email_id')->nullable()->constrained()->cascadeOnDelete();
            // What a client wrote was done by nobody of us.
            $t->unsignedBigInteger('owner_id')->nullable()->change();
        });

        foreach (['assignment_rules', 'score_rules'] as $table) {
            Schema::create($table, function (Blueprint $t) use ($table) {
                $t->id();
                $t->string('name');
                $t->json('rules');
                $t->string('match', 5)->default('all');
                $t->boolean('active')->default(true);
                $t->unsignedSmallInteger('position')->default(0);

                if ($table === 'score_rules') {
                    $t->smallInteger('points');
                } else {
                    $t->json('user_ids');
                    $t->unsignedBigInteger('last_user_id')->nullable();
                }

                $t->timestamps();
            });
        }

        $now = ['created_at' => now(), 'updated_at' => now()];
        $start = config('office.crm');
        DB::table('crm_templates')->insert(array_map(fn ($x) => [...$x, ...$now], $start['templates']));
        DB::table('score_rules')->insert(array_map(fn ($x, $i) => [...$x, 'rules' => json_encode($x['rules']), 'position' => $i, ...$now], $start['scores'], array_keys($start['scores'])));

        // Ready to be read and changed, and only running after somebody turns it on.
        foreach ($start['sequences'] as $s) {
            $id = DB::table('sequences')->insertGetId(['name' => $s['name'], 'auto' => $s['auto'], 'rules' => json_encode($s['rules']), ...$now]);
            DB::table('sequence_steps')->insert(array_map(fn ($x, $i) => ['body' => null, ...$x, 'sequence_id' => $id, 'position' => $i], $s['steps'], array_keys($s['steps'])));
        }
    }

    public function down(): void
    {
        DB::table('sales_activities')->whereNull('owner_id')->delete();
        Schema::table('sales_activities', function (Blueprint $t) {
            $t->dropConstrainedForeignId('crm_email_id');
            $t->unsignedBigInteger('owner_id')->nullable(false)->change();
        });
        array_map(Schema::dropIfExists(...), ['score_rules', 'assignment_rules', 'crm_emails', 'campaign_recipients', 'campaigns', 'sequence_runs', 'sequence_steps', 'sequences', 'mail_addresses', 'crm_templates']);
        Schema::table('leads', fn (Blueprint $t) => $t->dropColumn('score'));
    }
};
